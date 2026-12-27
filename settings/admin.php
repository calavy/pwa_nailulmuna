<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/user_profil.php';
require_once __DIR__ . '/../helpers/user_permissions.php';
require_once __DIR__ . '/../helpers/cashless_koperasi.php';
require_once __DIR__ . '/../helpers/user_kerabat_santri.php';
require_once __DIR__ . '/../helpers/pengurus.php';

require_roles(['admin']);
require_super_admin();

if (!table_exists($pdo, 'users')) {
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nama VARCHAR(100) NOT NULL,
            username VARCHAR(50) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            role ENUM("admin","pengurus") NOT NULL DEFAULT "pengurus",
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ');
}
cashless_koperasi_users_ensure_schema($pdo);
$pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS is_super_admin TINYINT(1) NOT NULL DEFAULT 0");
user_profil_ensure_schema($pdo);
cashless_koperasi_ensure_schema($pdo);
user_kerabat_ensure_schema($pdo);
pengurus_ensure_schema($pdo);
$koperasiOptions = cashless_koperasi_list($pdo);
$adminAllowedRoles = ['admin', 'pengurus', 'petugas_absensi', 'kiai', 'petugas_koperasi'];

$normalizeAdminRoleKoperasi = static function (string $role, int $koperasiId) use ($adminAllowedRoles): array {
    if (!in_array($role, $adminAllowedRoles, true)) {
        $role = 'pengurus';
    }
    if ($role === 'petugas_koperasi') {
        if ($koperasiId < 1 || $koperasiId > 3) {
            return ['ok' => false, 'role' => $role, 'koperasi_id' => null, 'is_super_admin' => 0, 'error' => 'Petugas koperasi wajib memilih koperasi 1–3.'];
        }

        return ['ok' => true, 'role' => $role, 'koperasi_id' => $koperasiId, 'is_super_admin' => 0, 'error' => ''];
    }

    return ['ok' => true, 'role' => $role, 'koperasi_id' => null, 'is_super_admin' => null, 'error' => ''];
};
$pdo->exec('
    CREATE TABLE IF NOT EXISTS user_access_permissions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        permission_key VARCHAR(80) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_user_permission (user_id, permission_key),
        CONSTRAINT fk_user_access_permissions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )
');

migrate_keuangan_permissions_split($pdo);
migrate_pkpps_permissions_split($pdo);
$permissionGroups = user_permission_groups();
$permissionOptions = user_permission_flat_options();

$currentUserId = (int) ($_SESSION['user']['id'] ?? 0);

/**
 * Cek apakah target user adalah akun pembimbing. Kalau ya, halaman ini
 * tidak boleh menyentuh datanya — admin diarahkan ke halaman data pembimbing.
 */
$settings_admin_is_pembimbing_account = static function (PDO $pdo, int $targetUserId): bool {
    if ($targetUserId <= 0) {
        return false;
    }
    $st = $pdo->prepare('SELECT role FROM users WHERE id = :id LIMIT 1');
    $st->execute(['id' => $targetUserId]);
    $role = (string) ($st->fetchColumn() ?: '');
    return strtolower($role) === 'pembimbing';
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? 'create_user'));
    $targetUserIdForGuard = (int) ($_POST['target_user_id'] ?? 0);

    if ($action === 'save_ui_theme') {
        $mode = strtolower(trim((string) ($_POST['mode'] ?? ''))) === 'dark' ? 'dark' : 'light';
        save_setting($pdo, 'ui_theme_mode', $mode);
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $wantsJson = str_contains($accept, 'application/json') || trim((string) ($_POST['ajax'] ?? '')) === '1';
        if ($wantsJson) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'mode' => $mode], JSON_UNESCAPED_UNICODE);
            exit;
        }
        set_flash('success', 'Mode tampilan pondok disimpan. Seluruh pengguna memakai tema ini.');
        header('Location: ' . app_href('/settings/admin.php'));
        exit;
    }

    if (
        $targetUserIdForGuard > 0
        && in_array($action, ['save_access', 'update_user', 'delete_user', 'kerabat_tambah', 'kerabat_hapus'], true)
        && $settings_admin_is_pembimbing_account($pdo, $targetUserIdForGuard)
    ) {
        set_flash('error', 'Akun pembimbing dikelola di halaman Data Pembimbing, bukan di sini.');
        header('Location: ' . app_href('/pembimbing/index.php'));
        exit;
    }

    if ($action === 'save_access') {
        $targetUserId = (int) ($_POST['target_user_id'] ?? 0);
        $targetRoleStmt = $pdo->prepare('SELECT role, is_super_admin FROM users WHERE id = :id LIMIT 1');
        $targetRoleStmt->execute(['id' => $targetUserId]);
        $targetUser = $targetRoleStmt->fetch();
        if ($targetUser && (int) $targetUser['is_super_admin'] !== 1) {
            $pdo->prepare('DELETE FROM user_access_permissions WHERE user_id = :user_id')->execute(['user_id' => $targetUserId]);
            $selected = $_POST['permissions'] ?? [];
            if (is_array($selected)) {
                $insertPerm = $pdo->prepare('INSERT IGNORE INTO user_access_permissions (user_id, permission_key) VALUES (:user_id, :permission_key)');
                foreach ($selected as $key) {
                    $permissionKey = trim((string) $key);
                    if (isset($permissionOptions[$permissionKey])) {
                        $insertPerm->execute([
                            'user_id' => $targetUserId,
                            'permission_key' => $permissionKey,
                        ]);
                    }
                }
            }
            app_acl_session_cache_clear($targetUserId);
            user_acl_mark_configured($pdo, $targetUserId);
            set_flash('success', 'Hak akses user berhasil diperbarui. Minta user tersebut refresh halaman atau login ulang.');
        } else {
            set_flash('error', 'Hak akses hanya bisa diatur untuk user non super admin.');
        }
        header('Location: ' . app_rewrite_internal_url('/settings/admin.php?akses=' . $targetUserId));
        exit;
    }

    if ($action === 'kerabat_tambah' || $action === 'kerabat_hapus') {
        $targetUserId = (int) ($_POST['target_user_id'] ?? 0);
        $santriIdKerabat = (int) ($_POST['santri_id'] ?? 0);
        $hasilKerabat = $action === 'kerabat_tambah'
            ? user_kerabat_tambah($pdo, $targetUserId, $santriIdKerabat)
            : user_kerabat_hapus($pdo, $targetUserId, $santriIdKerabat);
        set_flash($hasilKerabat['ok'] ? 'success' : 'error', (string) $hasilKerabat['message']);
        header('Location: ' . app_href('/settings/admin.php?kerabat=' . $targetUserId));
        exit;
    }

    if ($action === 'update_user') {
        $targetUserId = (int) ($_POST['target_user_id'] ?? 0);
        $nama = trim((string) ($_POST['nama'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $role = (string) ($_POST['role'] ?? 'pengurus');
        $isSuperAdmin = isset($_POST['is_super_admin']) ? 1 : 0;
        $koperasiIdPost = (int) ($_POST['koperasi_id'] ?? 0);
        $santriIdPost = (int) ($_POST['santri_id'] ?? 0);
        $isAktifPost = isset($_POST['is_aktif']) ? 1 : 0;
        if ($targetUserId === $currentUserId) {
            $isAktifPost = 1;
        }
        $norm = $normalizeAdminRoleKoperasi($role, $koperasiIdPost);
        if (!$norm['ok']) {
            set_flash('error', (string) $norm['error']);
            header('Location: ' . app_href('/settings/admin.php'));
            exit;
        }
        $role = (string) $norm['role'];
        $koperasiIdSave = $norm['koperasi_id'];
        if ($norm['is_super_admin'] !== null) {
            $isSuperAdmin = (int) $norm['is_super_admin'];
        }

        $stmt = $pdo->prepare('SELECT id, role, is_super_admin FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $targetUserId]);
        $existing = $stmt->fetch();

        if (!$existing) {
            set_flash('error', 'User tidak ditemukan.');
            header('Location: ' . app_href('/settings/admin.php'));
            exit;
        }
        if ($nama === '' || $username === '') {
            set_flash('error', 'Nama dan username tidak boleh kosong.');
            header('Location: ' . app_href('/settings/admin.php'));
            exit;
        }

        $superCount = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_super_admin = 1')->fetchColumn();
        if ((int) $existing['is_super_admin'] === 1 && $isSuperAdmin === 0 && $superCount <= 1) {
            set_flash('error', 'Tidak bisa menonaktifkan super admin terakhir.');
            header('Location: ' . app_href('/settings/admin.php'));
            exit;
        }

        $checkUname = $pdo->prepare('SELECT id FROM users WHERE username = :u AND id <> :id LIMIT 1');
        $checkUname->execute(['u' => $username, 'id' => $targetUserId]);
        if ($checkUname->fetch()) {
            set_flash('error', 'Username sudah dipakai user lain.');
            header('Location: ' . app_href('/settings/admin.php'));
            exit;
        }

        $fotoStmt = $pdo->prepare('SELECT foto_profil FROM users WHERE id = :id LIMIT 1');
        $fotoStmt->execute(['id' => $targetUserId]);
        $fotoOld = trim((string) ($fotoStmt->fetchColumn() ?: ''));

        if (isset($_FILES['foto_profil']) && is_array($_FILES['foto_profil'])) {
            $uploadResult = user_profil_handle_upload($_FILES['foto_profil'], $fotoOld !== '' ? $fotoOld : null);
            if (!$uploadResult['ok']) {
                set_flash('error', (string) ($uploadResult['error'] ?? 'Upload foto gagal.'));
                header('Location: ' . app_href('/settings/admin.php'));
                exit;
            }
            if (isset($uploadResult['path'])) {
                $pdo->prepare('UPDATE users SET foto_profil = :f WHERE id = :id')->execute([
                    'f' => $uploadResult['path'],
                    'id' => $targetUserId,
                ]);
                user_profil_sync_session($pdo, $targetUserId);
            }
        }

        $santriIdSave = $santriIdPost > 0 ? $santriIdPost : null;
        if ($santriIdSave !== null) {
            $cekSantriUser = $pdo->prepare('SELECT id FROM santri WHERE id = :id LIMIT 1');
            $cekSantriUser->execute(['id' => $santriIdSave]);
            if (!$cekSantriUser->fetchColumn()) {
                $santriIdSave = null;
            }
        }
        if ($password !== '') {
            $upd = $pdo->prepare('UPDATE users SET nama = :nama, username = :username, password = :password, role = :role, is_super_admin = :is_super_admin, koperasi_id = :koperasi_id, is_aktif = :is_aktif, santri_id = :santri_id WHERE id = :id');
            $upd->execute([
                'nama' => $nama,
                'username' => $username,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'role' => $role,
                'is_super_admin' => $isSuperAdmin,
                'koperasi_id' => $koperasiIdSave,
                'is_aktif' => $isAktifPost,
                'santri_id' => $santriIdSave,
                'id' => $targetUserId,
            ]);
        } else {
            $upd = $pdo->prepare('UPDATE users SET nama = :nama, username = :username, role = :role, is_super_admin = :is_super_admin, koperasi_id = :koperasi_id, is_aktif = :is_aktif, santri_id = :santri_id WHERE id = :id');
            $upd->execute([
                'nama' => $nama,
                'username' => $username,
                'role' => $role,
                'is_super_admin' => $isSuperAdmin,
                'koperasi_id' => $koperasiIdSave,
                'is_aktif' => $isAktifPost,
                'santri_id' => $santriIdSave,
                'id' => $targetUserId,
            ]);
        }

        if ($isSuperAdmin === 1 || $role === 'petugas_koperasi') {
            $pdo->prepare('DELETE FROM user_access_permissions WHERE user_id = :id')->execute(['id' => $targetUserId]);
        }

        set_flash('success', 'Data user berhasil diperbarui.');
        header('Location: ' . app_href('/settings/admin.php'));
        exit;
    }

    if ($action === 'delete_user') {
        $targetUserId = (int) ($_POST['target_user_id'] ?? 0);
        if ($targetUserId === $currentUserId) {
            set_flash('error', 'Anda tidak bisa menghapus akun sendiri.');
            header('Location: ' . app_href('/settings/admin.php'));
            exit;
        }
        $stmt = $pdo->prepare('SELECT id, is_super_admin FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $targetUserId]);
        $existing = $stmt->fetch();
        if (!$existing) {
            set_flash('error', 'User tidak ditemukan.');
            header('Location: ' . app_href('/settings/admin.php'));
            exit;
        }
        if ((int) $existing['is_super_admin'] === 1) {
            $superCount = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_super_admin = 1')->fetchColumn();
            if ($superCount <= 1) {
                set_flash('error', 'Tidak bisa menghapus super admin terakhir.');
                header('Location: ' . app_href('/settings/admin.php'));
                exit;
            }
        }
        $fotoStmt = $pdo->prepare('SELECT foto_profil FROM users WHERE id = :id LIMIT 1');
        $fotoStmt->execute(['id' => $targetUserId]);
        $fotoOld = trim((string) ($fotoStmt->fetchColumn() ?: ''));
        user_profil_delete_file($fotoOld !== '' ? $fotoOld : null);
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $targetUserId]);
        set_flash('success', 'User berhasil dihapus.');
        header('Location: ' . app_href('/settings/admin.php'));
        exit;
    }

    $nama = trim($_POST['nama'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'pengurus';
    $isSuperAdmin = isset($_POST['is_super_admin']) ? 1 : 0;
    $koperasiIdPost = (int) ($_POST['koperasi_id'] ?? 0);
    $norm = $normalizeAdminRoleKoperasi((string) $role, $koperasiIdPost);
    if (!$norm['ok']) {
        set_flash('error', (string) $norm['error']);
        header('Location: ' . app_href('/settings/admin.php'));
        exit;
    }
    $role = (string) $norm['role'];
    $koperasiIdSave = $norm['koperasi_id'];
    if ($norm['is_super_admin'] !== null) {
        $isSuperAdmin = (int) $norm['is_super_admin'];
    }
    if ($nama !== '' && $username !== '' && $password !== '') {
        $checkUname = $pdo->prepare('SELECT id FROM users WHERE username = :u LIMIT 1');
        $checkUname->execute(['u' => $username]);
        if ($checkUname->fetch()) {
            set_flash('error', 'Username sudah dipakai. Pilih username lain.');
        } else {
            $insert = $pdo->prepare('
                INSERT INTO users (nama, username, password, role, is_super_admin, koperasi_id)
                VALUES (:nama, :username, :password, :role, :is_super_admin, :koperasi_id)
            ');
            $insert->execute([
                'nama' => $nama,
                'username' => $username,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'role' => $role,
                'is_super_admin' => $isSuperAdmin,
                'koperasi_id' => $koperasiIdSave,
            ]);
            $newUserId = (int) $pdo->lastInsertId();
            if ($newUserId > 0 && isset($_FILES['foto_profil']) && is_array($_FILES['foto_profil'])) {
                $uploadResult = user_profil_handle_upload($_FILES['foto_profil']);
                if (!$uploadResult['ok']) {
                    set_flash('error', 'User dibuat, tetapi foto gagal: ' . (string) ($uploadResult['error'] ?? ''));
                } elseif (isset($uploadResult['path'])) {
                    $pdo->prepare('UPDATE users SET foto_profil = :f WHERE id = :id')->execute([
                        'f' => $uploadResult['path'],
                        'id' => $newUserId,
                    ]);
                }
            }
            set_flash('success', $role === 'petugas_koperasi'
                ? 'Petugas koperasi ditambahkan. Login lewat halaman utama → langsung ke scan.'
                : 'User baru berhasil ditambahkan.');
        }
    } else {
        set_flash('error', 'Nama, username, dan password wajib diisi.');
    }
    header('Location: ' . app_href('/settings/admin.php'));
    exit;
}

// Akun pembimbing tidak ditampilkan/diolah dari halaman ini — pengelolaannya
// dipusatkan di /pembimbing/index.php & /pembimbing/edit.php agar admin
// tidak perlu pindah-pindah halaman ketika membuat akun pembimbing.
$kolomPengurusId = column_exists($pdo, 'users', 'pengurus_id') ? ', pengurus_id' : '';
$users = $pdo->query("SELECT id, nama, username, role, is_super_admin, foto_profil, koperasi_id, created_at, COALESCE(is_aktif, 1) AS is_aktif, santri_id{$kolomPengurusId} FROM users WHERE COALESCE(role, '') <> 'pembimbing' ORDER BY id DESC")->fetchAll();
$pengurusNipMap = pengurus_nip_map($pdo);
$kerabatMap = user_kerabat_map_semua($pdo);
$santriOpsi = user_kerabat_santri_opsi($pdo);
$santriNisById = [];
foreach ($santriOpsi as $santriOpt) {
    $santriNisById[(int) $santriOpt['id']] = (string) $santriOpt['nis'];
}
$cariUser = trim((string) ($_GET['q'] ?? ''));
$filterRole = trim((string) ($_GET['role'] ?? ''));
$filterBidang = trim((string) ($_GET['bidang'] ?? ''));
$openKerabatUserId = (int) ($_GET['kerabat'] ?? 0);
$pembimbingUserCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE COALESCE(role, '') = 'pembimbing'")->fetchColumn();
$koperasiNamaById = [];
foreach ($koperasiOptions as $kopOpt) {
    $koperasiNamaById[(int) ($kopOpt['id'] ?? 0)] = (string) ($kopOpt['nama'] ?? '');
}
$accessRows = $pdo->query('SELECT user_id, permission_key FROM user_access_permissions')->fetchAll();
$accessMap = [];
foreach ($accessRows as $row) {
    $uid = (int) $row['user_id'];
    if (!isset($accessMap[$uid])) {
        $accessMap[$uid] = [];
    }
    $accessMap[$uid][] = (string) $row['permission_key'];
}
$totalUsers = count($users);
$totalSuperAdmin = count(array_filter($users, static fn(array $u): bool => (int) ($u['is_super_admin'] ?? 0) === 1));
$totalPengurus = count(array_filter($users, static fn(array $u): bool => (string) ($u['role'] ?? '') === 'pengurus'));
$totalNonSuper = count(array_filter($users, static fn(array $u): bool => (int) ($u['is_super_admin'] ?? 0) !== 1));
$openAksesUserId = (int) ($_GET['akses'] ?? 0);
$usersTampil = [];
foreach ($users as $uFilter) {
    $uidF = (int) ($uFilter['id'] ?? 0);
    $roleF = (string) ($uFilter['role'] ?? 'pengurus');
    $kopIdF = (int) ($uFilter['koperasi_id'] ?? 0);
    $kopNamaF = $kopIdF > 0 ? ($koperasiNamaById[$kopIdF] ?? ('Koperasi ' . $kopIdF)) : '';
    $bidangF = user_kerabat_bidang_labels($accessMap[$uidF] ?? [], $roleF, $kopNamaF);
    $nisF = '';
    $sidF = (int) ($uFilter['santri_id'] ?? 0);
    if ($sidF > 0) {
        $nisF = (string) ($santriNisById[$sidF] ?? '');
    }
    $nipF = '';
    $pidF = (int) ($uFilter['pengurus_id'] ?? 0);
    if ($pidF > 0) {
        $nipF = (string) ($pengurusNipMap[$pidF] ?? '');
    }
    if ($filterRole !== '' && $roleF !== $filterRole) {
        continue;
    }
    if ($filterBidang !== '' && !in_array($filterBidang, $bidangF, true)) {
        continue;
    }
    if ($cariUser !== '') {
        $hay = strtolower(($uFilter['nama'] ?? '') . ' ' . ($uFilter['username'] ?? '') . ' ' . $nisF . ' ' . $nipF);
        foreach ($kerabatMap[$uidF] ?? [] as $kerabatCari) {
            $hay .= ' ' . strtolower(($kerabatCari['nama_santri'] ?? '') . ' ' . ($kerabatCari['nis'] ?? ''));
        }
        if (!str_contains($hay, strtolower($cariUser))) {
            continue;
        }
    }
    $uFilter['_bidang'] = $bidangF;
    $uFilter['_nis'] = $nisF;
    $uFilter['_nip'] = $nipF;
    $usersTampil[] = $uFilter;
}
$bidangFilterOpsi = [
    'Koordinator Kesehatan',
    "A'wan Kesehatan",
    'Koordinator Ketertiban',
    "A'wan Ketertiban",
    'Kabid Asrama',
    'Kabid Tugas',
    'Kesehatan',
    'Perizinan',
    'Pengasuh',
];

$pageTitle = 'Admin Tambahan';
$bodyClass = 'settings-module-page';
$settingsNavActive = '/settings/admin.php';
require_once __DIR__ . '/../includes/header.php';
?>
<style>
.admin-user-table thead th {
    background: #1e3a5f;
    color: #fff;
    font-weight: 600;
    white-space: nowrap;
    border-color: #1e3a5f;
}
.admin-user-table tbody tr:hover { background: #f4f7fb; }
.admin-user-table td { vertical-align: middle; padding-top: .65rem; padding-bottom: .65rem; }
.admin-user-actions {
    display: grid;
    grid-template-columns: 3.15rem 6.15rem 7.55rem 3.35rem;
    justify-content: end;
    align-items: center;
    gap: .28rem;
}
.admin-user-actions .btn,
.admin-user-actions .aksi-label {
    white-space: nowrap;
    padding: .15rem .45rem;
    font-size: .72rem;
    line-height: 1.25;
    border-radius: .35rem;
    font-weight: 600;
    border-width: 0;
    color: #fff;
    width: 100%;
    text-align: center;
}
.admin-user-actions .aksi-label {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 1.2rem;
}
.admin-user-actions .aksi-label-penuh { background: #dc2626; }
.admin-user-actions .aksi-label-scan { background: #64748b; }
.admin-user-actions form { margin: 0; }
.admin-user-actions .btn-edit { background: #2563eb; }
.admin-user-actions .btn-edit:hover { background: #1d4ed8; color: #fff; }
.admin-user-actions .btn-kerabat { background: #0f766e; }
.admin-user-actions .btn-kerabat:hover { background: #0d5f59; color: #fff; }
.admin-user-actions .btn-akses { background: #16a34a; }
.admin-user-actions .btn-akses:hover { background: #15803d; color: #fff; }
.admin-user-actions .btn-hapus { background: #dc2626; }
.admin-user-actions .btn-hapus:hover { background: #b91c1c; color: #fff; }
.admin-user-actions .badge {
    font-size: .65rem;
    padding: .2rem .4rem;
    font-weight: 600;
}
.admin-user-actions .btn-akses .badge {
    background: rgba(255,255,255,.92) !important;
    color: #166534 !important;
    border: 0 !important;
    margin-left: .25rem;
}
@media (max-width: 767.98px) {
    .admin-user-table thead { display: none; }
    .admin-user-table, .admin-user-table tbody, .admin-user-table tr, .admin-user-table td { display: block; width: 100%; max-width: 100%; }
    .admin-user-table { min-width: 0; }
    .admin-user-table tr { border: 1px solid #d7e0ea; border-radius: .5rem; margin-bottom: .75rem; padding: .5rem .65rem; background: #fff; overflow: hidden; }
    .admin-user-table td { border: 0; padding: .3rem 0; }
    .admin-user-table td::before { content: attr(data-label); display: block; font-size: .72rem; color: #1e3a5f; font-weight: 600; }
    .admin-user-table td.text-end { text-align: left !important; }
    .admin-user-actions { width: 100%; justify-content: start; grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>
<div class="page-intro mb-3">
    <p class="page-intro-kicker mb-1"><a href="/menu/menu_hub.php?id=menu-grp-pengaturan">Pengaturan</a> · Akses</p>
    <h1 class="h4 mb-1">Kelola user &amp; hak akses</h1>
    <p class="text-muted mb-0">Buat akun pengurus / admin / petugas absensi / petugas koperasi, lalu atur hak akses fitur per user. Super admin tetap memiliki akses penuh.</p>
</div>
<?php require __DIR__ . '/partials/pondok_theme_toggle.php'; ?>
<div class="alert alert-info d-flex align-items-start gap-2 small mb-3">
    <i class="fa-solid fa-circle-info mt-1" aria-hidden="true"></i>
    <div>
        <strong>Akun pembimbing tidak diatur di sini.</strong>
        Kelola identitas pembimbing sekaligus akun loginnya (buat, reset password, hapus) dari
        <a href="<?= htmlspecialchars(app_href('/pembimbing/index.php')) ?>" class="alert-link">Data Pembimbing</a>.
        <?php if ($pembimbingUserCount > 0): ?>
            Saat ini ada <strong><?= $pembimbingUserCount ?></strong> akun pembimbing tersembunyi dari daftar di bawah.
        <?php endif; ?>
    </div>
</div>
<div class="card shadow-sm mb-3 border-primary-subtle">
    <div class="card-body py-2 px-3">
        <div class="d-flex flex-column flex-lg-row align-items-stretch align-items-lg-center justify-content-lg-between gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge text-bg-primary-subtle text-primary border border-primary-subtle">
                    <i class="fa-solid fa-bolt me-1"></i> Pintasan
                </span>
                <span class="small text-muted">Pengaturan terkait pengurus &amp; jadwal:</span>
            </div>
            <div class="d-grid d-sm-flex flex-sm-wrap gap-2">
                <a href="<?= htmlspecialchars(app_href('/pengurus/index.php')) ?>" class="btn btn-sm btn-primary">
                    <i class="fa-solid fa-id-card-clip me-1"></i> Data Pengurus
                </a>
                <a href="<?= htmlspecialchars(app_href('/pembimbing/index.php')) ?>" class="btn btn-sm btn-outline-primary">
                    <i class="fa-solid fa-chalkboard-user me-1"></i> Data Pembimbing
                </a>
                <a href="<?= htmlspecialchars(app_href('/jadwal/index.php')) ?>" class="btn btn-sm btn-outline-primary">
                    <i class="fa-solid fa-calendar-days me-1"></i> Jadwal Kegiatan
                </a>
                <a href="<?= htmlspecialchars(app_href('/settings/tingkatan.php')) ?>" class="btn btn-sm btn-outline-primary">
                    <i class="fa-solid fa-layer-group me-1"></i> Tingkatan
                </a>
                <a href="<?= htmlspecialchars(app_href('/settings/tarif_payroll.php')) ?>" class="btn btn-sm btn-outline-primary">
                    <i class="fa-solid fa-coins me-1"></i> Tarif Payroll
                </a>
                <a href="<?= htmlspecialchars(app_href('/settings/payroll_kegiatan.php')) ?>" class="btn btn-sm btn-outline-primary">
                    <i class="fa-solid fa-book-open me-1"></i> Beban Payroll Ta'lim
                </a>
                <a href="<?= htmlspecialchars(app_href('/pembayaran/edit_token.php')) ?>" class="btn btn-sm btn-outline-warning" title="Buat & kelola token sekali pakai untuk membuka mode edit pembayaran">
                    <i class="fa-solid fa-key me-1"></i> Token Edit Pembayaran
                </a>
            </div>
        </div>
    </div>
</div>
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Total user</div>
            <div class="app-mini-stat-value"><?= $totalUsers ?></div>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Super admin</div>
            <div class="app-mini-stat-value text-danger"><?= $totalSuperAdmin ?></div>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Diatur per user</div>
            <div class="app-mini-stat-value"><?= $totalNonSuper ?></div>
        </div>
    </div>
</div>
<div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <div>
                        <h2 class="h5 mb-0">Daftar user</h2>
                        <div class="small text-muted"><?= count($usersTampil) ?> / <?= $totalUsers ?> akun</div>
                    </div>
                    <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#tambahUserModal">
                        <i class="fa-solid fa-user-plus me-1"></i>Tambah user
                    </button>
                </div>
                <p class="small text-muted mb-3">Klik <strong>Edit</strong> untuk data akun, <strong>Atur Kerabat</strong> untuk daftar santri keluarga, atau <strong>Atur akses</strong> untuk hak fitur.</p>
                <form method="get" class="row g-2 align-items-end mb-3 admin-user-filter">
                    <div class="col-md-4">
                        <label class="form-label small mb-1" for="adminUserCari">Cari</label>
                        <input class="form-control form-control-sm" id="adminUserCari" type="search" name="q" value="<?= htmlspecialchars($cariUser) ?>" placeholder="Nama, username, NIS, NIP, kerabat">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1" for="adminUserRole">Role</label>
                        <select class="form-select form-select-sm" id="adminUserRole" name="role">
                            <option value="">Semua role</option>
                            <?php foreach (['admin' => 'Admin', 'pengurus' => 'Pengurus', 'petugas_absensi' => 'Petugas Absensi', 'kiai' => 'Pengasuh', 'petugas_koperasi' => 'Petugas Koperasi'] as $roleKey => $roleLabel): ?>
                                <option value="<?= htmlspecialchars($roleKey) ?>" <?= $filterRole === $roleKey ? 'selected' : '' ?>><?= htmlspecialchars($roleLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1" for="adminUserBidang">Bidang</label>
                        <select class="form-select form-select-sm" id="adminUserBidang" name="bidang">
                            <option value="">Semua bidang</option>
                            <?php foreach ($bidangFilterOpsi as $bidangOpt): ?>
                                <option value="<?= htmlspecialchars($bidangOpt) ?>" <?= $filterBidang === $bidangOpt ? 'selected' : '' ?>><?= htmlspecialchars($bidangOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button class="btn btn-sm btn-primary" type="submit">Filter</button>
                        <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(app_href('/settings/admin.php')) ?>">Reset</a>
                    </div>
                </form>
                <div class="table-responsive">
                <table class="table table-sm table-hover align-middle admin-user-table">
                    <thead>
                        <tr>
                            <th>Nama Lengkap</th>
                            <th>Username</th>
                            <th>Jabatan / Role</th>
                            <th>Bidang / Sub</th>
                            <th>NIS</th>
                            <th>NIP</th>
                            <th>Kerabat Santri</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($usersTampil as $u): ?>
                        <?php
                        $uid = (int) $u['id'];
                        $isSelf = $uid === $currentUserId;
                        $role = (string) ($u['role'] ?? 'pengurus');
                        $aktifUser = (int) ($u['is_aktif'] ?? 1) === 1;
                        $bidangRow = is_array($u['_bidang'] ?? null) ? $u['_bidang'] : [];
                        $kerabatRow = $kerabatMap[$uid] ?? [];
                        $nisRow = trim((string) ($u['_nis'] ?? ''));
                        $nipRow = trim((string) ($u['_nip'] ?? ''));
                        ?>
                        <tr>
                            <td data-label="Nama Lengkap">
                                <div class="d-flex align-items-center gap-2">
                                    <?= user_profil_render_avatar($u, 'app-user-avatar--table') ?>
                                    <span class="fw-semibold"><?= htmlspecialchars($u['nama']) ?></span>
                                    <?php if ($isSelf): ?><span class="badge text-bg-light text-dark border">Anda</span><?php endif; ?>
                                </div>
                            </td>
                            <td data-label="Username" class="font-monospace small"><?= htmlspecialchars($u['username']) ?></td>
                            <td data-label="Jabatan / Role">
                                <span class="badge text-bg-primary"><?= htmlspecialchars(user_role_label($role)) ?></span>
                                <?php if ((int) $u['is_super_admin'] === 1): ?><span class="badge text-bg-danger">Super</span><?php endif; ?>
                            </td>
                            <td data-label="Bidang / Sub">
                                <?php if ($bidangRow === []): ?>
                                    <span class="text-muted">—</span>
                                <?php else: ?>
                                    <?php foreach ($bidangRow as $bidangLabel): ?>
                                        <span class="badge text-bg-light text-dark border"><?= htmlspecialchars($bidangLabel) ?></span>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </td>
                            <td data-label="NIS"><?= $nisRow !== '' ? htmlspecialchars($nisRow) : '<span class="text-muted">—</span>' ?></td>
                            <td data-label="NIP" class="font-monospace small"><?= $nipRow !== '' ? htmlspecialchars($nipRow) : '<span class="text-muted">—</span>' ?></td>
                            <td data-label="Kerabat Santri">
                                <?php if ($kerabatRow === []): ?>
                                    <span class="text-muted">0 santri</span>
                                <?php else: ?>
                                    <span class="badge text-bg-info"><?= count($kerabatRow) ?> santri</span>
                                    <div class="small text-muted mt-1">
                                        <?php
                                        $cuplik = array_slice($kerabatRow, 0, 2);
                                        $teksCuplik = [];
                                        foreach ($cuplik as $kr) {
                                            $teksCuplik[] = trim((string) $kr['nama_santri'] . ' (' . (string) $kr['nis'] . ')');
                                        }
                                        echo htmlspecialchars(implode(', ', $teksCuplik));
                                        if (count($kerabatRow) > 2) {
                                            echo '…';
                                        }
                                        ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Status">
                                <span class="badge <?= $aktifUser ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $aktifUser ? 'Aktif' : 'Nonaktif' ?></span>
                            </td>
                            <td data-label="Aksi" class="text-end">
                                <div class="admin-user-actions">
                                <button type="button" class="btn btn-sm btn-edit" data-bs-toggle="modal" data-bs-target="#editUserModal<?= $uid ?>">Edit</button>
                                <button type="button" class="btn btn-sm btn-kerabat" data-bs-toggle="modal" data-bs-target="#kerabatUserModal<?= $uid ?>">Atur Kerabat</button>
                                <?php if ((int) ($u['is_super_admin'] ?? 0) !== 1 && $role !== 'petugas_koperasi'): ?>
                                    <?php
                                    $permCount = count($accessMap[$uid] ?? []);
                                    $permTotal = count($permissionOptions);
                                    ?>
                                    <button type="button" class="btn btn-sm btn-akses" data-bs-toggle="modal" data-bs-target="#accessUserModal<?= $uid ?>" title="Atur hak akses fitur">
                                        Atur akses
                                        <span class="badge"><?= $permCount ?>/<?= $permTotal ?></span>
                                    </button>
                                <?php elseif ($role === 'petugas_koperasi'): ?>
                                    <span class="aksi-label aksi-label-scan" title="Akses tetap: scan koperasi">Scan koperasi</span>
                                <?php else: ?>
                                    <span class="aksi-label aksi-label-penuh" title="Super admin — akses penuh">Akses penuh</span>
                                <?php endif; ?>
                                <?php if (!$isSelf): ?>
                                    <form method="post" onsubmit="return confirm('Hapus user <?= htmlspecialchars(addslashes($u['nama'])) ?>? Tindakan tidak bisa dibatalkan.');">
                                        <input type="hidden" name="action" value="delete_user">
                                        <input type="hidden" name="target_user_id" value="<?= $uid ?>">
                                        <button class="btn btn-sm btn-hapus" type="submit">Hapus</button>
                                    </form>
                                <?php else: ?>
                                    <span></span>
                                <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($usersTampil === []): ?>
                        <tr><td colspan="9" class="text-center text-muted">Tidak ada user yang cocok dengan pencarian/filter.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
                </div>
            </div>
        </div>

        <div class="card shadow-sm mt-4 border-success border-opacity-25">
            <div class="card-body">
                <h2 class="h5 mb-2">Hak akses per user</h2>
                <p class="text-muted mb-2 small">Klik <strong class="text-success">Atur akses</strong> pada baris user. User <strong>super admin</strong> otomatis akses penuh.</p>
                <div class="alert alert-info py-2 small mb-0">
                    <i class="fa-solid fa-wallet me-1"></i>
                    <strong>User bendahara / keuangan:</strong> di modal akses, bagian <strong>Keuangan (submenu)</strong> ada di urutan kedua (setelah Umum).
                    Centang submenu yang dibutuhkan — misalnya hanya <em>Laporan</em> + <em>Transaksi</em>, atau gunakan tombol preset <em>Operasional keuangan</em>.
                </div>
                <?php if ($totalNonSuper === 0): ?>
                    <div class="alert alert-light border mt-3 mb-0 small">Belum ada user non super admin. Tambahkan akun pengurus lalu atur hak aksesnya.</div>
                <?php endif; ?>
            </div>
        </div>

<div class="modal fade" id="tambahUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" enctype="multipart/form-data" id="admin-create-user-form" autocomplete="off">
                <input type="hidden" name="action" value="create_user">
                <div class="modal-header">
                    <h5 class="modal-title">Tambah user</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted">Untuk loket scan, pilih role <strong>Petugas Koperasi</strong> lalu tentukan koperasi.</p>
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label" for="create-user-nama">Nama</label>
                            <input class="form-control" id="create-user-nama" type="text" name="nama" placeholder="Nama" required autocomplete="off">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="create-user-username">Username</label>
                            <input class="form-control" id="create-user-username" type="text" name="username" placeholder="Username" required autocomplete="off">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="create-user-password">Password</label>
                            <input class="form-control" id="create-user-password" type="password" name="password" placeholder="Password" required autocomplete="new-password">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="create-user-foto">Foto profil (opsional)</label>
                            <input class="form-control form-control-sm" id="create-user-foto" type="file" name="foto_profil" accept="image/jpeg,image/png,image/webp">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="create-user-role">Role</label>
                            <select class="form-select" name="role" id="create-user-role" data-admin-role-select>
                                <option value="pengurus">Pengurus</option>
                                <option value="admin">Admin</option>
                                <option value="petugas_absensi">Petugas Absensi</option>
                                <option value="kiai">Pengasuh</option>
                                <option value="petugas_koperasi">Petugas Koperasi</option>
                            </select>
                        </div>
                        <div class="col-12 d-none" data-admin-koperasi-wrap>
                            <label class="form-label" for="create-user-koperasi">Koperasi</label>
                            <select class="form-select" name="koperasi_id" id="create-user-koperasi">
                                <option value="">— Pilih koperasi —</option>
                                <?php foreach ($koperasiOptions as $kopOpt): ?>
                                    <option value="<?= (int) $kopOpt['id'] ?>"><?= htmlspecialchars((string) $kopOpt['nama']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Login username/password → langsung ke scan koperasi ini.</div>
                        </div>
                        <div class="col-12 form-check ms-1" data-admin-super-wrap>
                            <input class="form-check-input" type="checkbox" id="is_super_admin" name="is_super_admin" value="1">
                            <label class="form-check-label" for="is_super_admin">Jadikan Admin Super</label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button class="btn btn-success" type="submit">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php foreach ($users as $u): ?>
    <?php
    $uid = (int) $u['id'];
    $rolev = (string) ($u['role'] ?? 'pengurus');
    $kopIdEdit = (int) ($u['koperasi_id'] ?? 0);
    ?>
    <div class="modal fade" id="editUserModal<?= $uid ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="update_user">
                    <input type="hidden" name="target_user_id" value="<?= $uid ?>">
                    <div class="modal-header">
                        <h5 class="modal-title">Edit user: <?= htmlspecialchars($u['nama']) ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <?= user_profil_render_avatar($u, 'app-user-avatar--lg') ?>
                            <div class="small text-muted">Unggah foto baru di bawah. Kosongkan file jika tidak diubah.</div>
                        </div>
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">Foto profil</label>
                                <input class="form-control" type="file" name="foto_profil" accept="image/jpeg,image/png,image/webp">
                                <div class="form-text">JPG, PNG, WEBP · maks. 2 MB</div>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Nama</label>
                                <input class="form-control" type="text" name="nama" value="<?= htmlspecialchars($u['nama']) ?>" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Username</label>
                                <input class="form-control" type="text" name="username" value="<?= htmlspecialchars($u['username']) ?>" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Role</label>
                                <select class="form-select" name="role" data-admin-role-select>
                                    <option value="pengurus" <?= $rolev === 'pengurus' ? 'selected' : '' ?>>Pengurus</option>
                                    <option value="admin" <?= $rolev === 'admin' ? 'selected' : '' ?>>Admin</option>
                                    <option value="petugas_absensi" <?= $rolev === 'petugas_absensi' ? 'selected' : '' ?>>Petugas Absensi</option>
                                    <option value="kiai" <?= $rolev === 'kiai' ? 'selected' : '' ?>>Pengasuh</option>
                                    <option value="petugas_koperasi" <?= $rolev === 'petugas_koperasi' ? 'selected' : '' ?>>Petugas Koperasi</option>
                                </select>
                            </div>
                            <div class="col-12<?= $rolev === 'petugas_koperasi' ? '' : ' d-none' ?>" data-admin-koperasi-wrap>
                                <label class="form-label">Koperasi</label>
                                <select class="form-select" name="koperasi_id">
                                    <option value="">— Pilih koperasi —</option>
                                    <?php foreach ($koperasiOptions as $kopOpt): ?>
                                        <option value="<?= (int) $kopOpt['id'] ?>" <?= $kopIdEdit === (int) $kopOpt['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $kopOpt['nama']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 form-check ms-1 mt-3<?= $rolev === 'petugas_koperasi' ? ' d-none' : '' ?>" data-admin-super-wrap>
                                <input class="form-check-input" type="checkbox" name="is_super_admin" value="1" id="is_super_admin_<?= $uid ?>" <?= (int) $u['is_super_admin'] === 1 ? 'checked' : '' ?>>
                                <label class="form-check-label" for="is_super_admin_<?= $uid ?>">Jadikan Admin Super</label>
                            </div>
                            <div class="col-12">
                                <label class="form-label">NIS santri (opsional)</label>
                                <select class="form-select" name="santri_id">
                                    <option value="0">Bukan santri / tidak ditautkan</option>
                                    <?php foreach ($santriOpsi as $santriOpt): ?>
                                        <option value="<?= (int) $santriOpt['id'] ?>" <?= (int) ($u['santri_id'] ?? 0) === (int) $santriOpt['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($santriOpt['nama_santri'] . ' (' . $santriOpt['nis'] . ')') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 form-check ms-1">
                                <input class="form-check-input" type="checkbox" name="is_aktif" value="1" id="is_aktif_<?= $uid ?>" <?= (int) ($u['is_aktif'] ?? 1) === 1 ? 'checked' : '' ?> <?= $uid === $currentUserId ? 'disabled' : '' ?>>
                                <label class="form-check-label" for="is_aktif_<?= $uid ?>">Akun aktif</label>
                                <?php if ($uid === $currentUserId): ?>
                                    <input type="hidden" name="is_aktif" value="1">
                                    <div class="form-text">Akun sendiri tidak bisa dinonaktifkan.</div>
                                <?php endif; ?>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Password baru</label>
                                <input class="form-control" type="password" name="password" placeholder="Kosongkan jika tidak diubah">
                                <div class="form-text">Biarkan kosong untuk mempertahankan password lama.</div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="modal fade" id="kerabatUserModal<?= $uid ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Atur kerabat: <?= htmlspecialchars($u['nama']) ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <form method="post" class="row g-2 align-items-end mb-3">
                        <input type="hidden" name="action" value="kerabat_tambah">
                        <input type="hidden" name="target_user_id" value="<?= $uid ?>">
                        <div class="col-9">
                            <label class="form-label small mb-1">Santri kerabat</label>
                            <select class="form-select form-select-sm" name="santri_id" required>
                                <option value="">Pilih santri</option>
                                <?php foreach ($santriOpsi as $santriOpt): ?>
                                    <option value="<?= (int) $santriOpt['id'] ?>"><?= htmlspecialchars($santriOpt['nama_santri'] . ' (' . $santriOpt['nis'] . ')') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-3">
                            <button class="btn btn-sm btn-primary w-100" type="submit">Tambah</button>
                        </div>
                    </form>
                    <?php $kerabatModal = $kerabatMap[$uid] ?? []; ?>
                    <?php if ($kerabatModal === []): ?>
                        <p class="small text-muted mb-0">Belum ada santri kerabat pada akun ini.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($kerabatModal as $kr): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                    <span><?= htmlspecialchars((string) $kr['nama_santri']) ?> <span class="text-muted small"><?= htmlspecialchars((string) $kr['nis']) ?></span></span>
                                    <form method="post" class="mb-0">
                                        <input type="hidden" name="action" value="kerabat_hapus">
                                        <input type="hidden" name="target_user_id" value="<?= $uid ?>">
                                        <input type="hidden" name="santri_id" value="<?= (int) $kr['santri_id'] ?>">
                                        <button class="btn btn-sm btn-outline-danger" type="submit">Hapus</button>
                                    </form>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php if ((int) ($u['is_super_admin'] ?? 0) !== 1 && $rolev !== 'petugas_koperasi'): ?>
        <?php
        $selected = $accessMap[$uid] ?? [];
        $permCount = count($selected);
        $permTotal = count($permissionOptions);
        ?>
        <?php
        $groupTone = [
            'umum' => 'tone-slate',
            'santri' => 'tone-rose',
            'ketertiban' => 'tone-emerald',
            'perizinan_bidang' => 'tone-amber',
            'kesehatan' => 'tone-cyan',
            'kajian' => 'tone-indigo',
            'pkpps_modul' => 'tone-orange',
            'keuangan' => 'tone-blue',
            'rekap' => 'tone-violet',
            'pengaturan' => 'tone-gray',
        ];
        $groupOpenDefault = ['umum', 'santri', 'ketertiban'];
        ?>
        <div class="modal fade modal-perm-access" id="accessUserModal<?= $uid ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg modal-fullscreen-md-down">
                <div class="modal-content">
                    <form method="post" class="perm-form">
                        <input type="hidden" name="action" value="save_access">
                        <input type="hidden" name="target_user_id" value="<?= $uid ?>">
                        <div class="modal-header border-0 pb-0">
                            <div class="perm-access-identity w-100 pe-4">
                                <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                                    <div>
                                        <p class="text-uppercase text-muted small mb-1 fw-semibold" style="letter-spacing:.04em">Atur hak akses</p>
                                        <h5 class="modal-title mb-1"><?= htmlspecialchars((string) $u['nama']) ?></h5>
                                        <div class="d-flex flex-wrap align-items-center gap-2 small">
                                            <span class="font-monospace text-muted"><?= htmlspecialchars((string) $u['username']) ?></span>
                                            <span class="badge text-bg-light text-dark border"><?= htmlspecialchars(user_role_label($rolev)) ?></span>
                                        </div>
                                    </div>
                                    <div class="perm-count-pill text-end">
                                        <div class="small text-muted">Terpilih</div>
                                        <div class="fs-5 fw-semibold lh-1">
                                            <span class="perm-count-label"><?= $permCount ?></span>
                                            <span class="text-muted fw-normal fs-6"> dari <?= $permTotal ?> fitur</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                        </div>
                        <div class="modal-body pt-2">
                            <div class="perm-access-toolbar">
                                <div class="mb-2">
                                    <label class="visually-hidden" for="perm-search-<?= $uid ?>">Cari fitur</label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-white"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                                        <input type="search" class="form-control perm-search-input" id="perm-search-<?= $uid ?>"
                                               placeholder="Cari nama fitur atau bagian..." autocomplete="off">
                                    </div>
                                </div>
                                <div class="perm-preset-bar mb-2" role="group" aria-label="Preset jabatan cepat">
                                    <div class="small text-muted mb-1 fw-semibold">Preset jabatan sekali klik</div>
                                    <div class="d-flex flex-wrap gap-1">
                                        <button type="button" class="btn btn-sm btn-outline-danger perm-preset-jabatan" data-preset="jabatan_admin_kartu_qr">Admin Kartu &amp; QR Santri</button>
                                        <button type="button" class="btn btn-sm btn-outline-success perm-preset-jabatan" data-preset="jabatan_koordinator_ketertiban">Koordinator Ketertiban</button>
                                        <button type="button" class="btn btn-sm btn-outline-success perm-preset-jabatan" data-preset="jabatan_awan_ketertiban">A'wan / Petugas Ketertiban</button>
                                        <button type="button" class="btn btn-sm btn-outline-info perm-preset-jabatan" data-preset="jabatan_koordinator_kesehatan">Koordinator Kesehatan</button>
                                        <button type="button" class="btn btn-sm btn-outline-info perm-preset-jabatan" data-preset="jabatan_awan_kesehatan">A'wan Kesehatan</button>
                                        <button type="button" class="btn btn-sm btn-outline-primary perm-preset-jabatan" data-preset="jabatan_bendahara">Bendahara &amp; SIPNa</button>
                                        <button type="button" class="btn btn-sm btn-outline-dark perm-preset-jabatan" data-preset="jabatan_admin_operasional">Admin Operasional</button>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-1">
                                    <button type="button" class="btn btn-light btn-sm border perm-expand-all">Buka Semua Grup</button>
                                    <button type="button" class="btn btn-light btn-sm border perm-collapse-all">Tutup Semua Grup</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm perm-check-all">Pilih Semua</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm perm-uncheck-all">Kosongkan Semua</button>
                                </div>
                            </div>
                            <div class="perm-access-scroll-wrap">
                                <div class="perm-access-scroll" tabindex="0" aria-label="Daftar hak akses menurun">
                                    <div class="perm-accordion-list">
                                    <?php foreach ($permissionGroups as $groupId => $group):
                                        $tone = $groupTone[$groupId] ?? 'tone-slate';
                                        $groupKeys = array_keys($group['permissions']);
                                        $groupTotal = count($groupKeys);
                                        $groupChecked = 0;
                                        foreach ($groupKeys as $gk) {
                                            if (in_array($gk, $selected, true)) {
                                                $groupChecked++;
                                            }
                                        }
                                        $isOpen = in_array($groupId, $groupOpenDefault, true) || $groupChecked > 0;
                                        $collapseId = 'perm-collapse-' . $groupId . '-' . $uid;
                                        ?>
                                        <section class="perm-group perm-accordion-group <?= htmlspecialchars($tone) ?><?= $isOpen ? ' is-open' : '' ?>"
                                                 id="perm-group-<?= htmlspecialchars($groupId) ?>-<?= $uid ?>"
                                                 data-group="<?= htmlspecialchars($groupId) ?>">
                                            <div class="perm-accordion-head">
                                                <button type="button" class="perm-accordion-toggle"
                                                        aria-expanded="<?= $isOpen ? 'true' : 'false' ?>"
                                                        aria-controls="<?= htmlspecialchars($collapseId) ?>"
                                                        data-bs-toggle="collapse"
                                                        data-bs-target="#<?= htmlspecialchars($collapseId) ?>">
                                                    <span class="perm-accordion-chevron" aria-hidden="true"><i class="fa-solid fa-chevron-down"></i></span>
                                                    <span class="perm-accordion-title"><?= htmlspecialchars((string) $group['label']) ?></span>
                                                    <span class="badge perm-group-count" data-group-count="<?= htmlspecialchars($groupId) ?>">
                                                        <span class="perm-group-checked"><?= $groupChecked ?></span> / <?= $groupTotal ?> aktif
                                                    </span>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-light border perm-group-check" data-group="<?= htmlspecialchars($groupId) ?>">
                                                    Centang Semua Bagian Ini
                                                </button>
                                            </div>
                                            <div id="<?= htmlspecialchars($collapseId) ?>" class="collapse<?= $isOpen ? ' show' : '' ?> perm-accordion-body-wrap">
                                                <div class="perm-accordion-body">
                                                    <?php foreach ($group['permissions'] as $key => $label):
                                                        $ui = user_permission_ui_item((string) $key, (string) $label);
                                                        $searchBlob = mb_strtolower($ui['title'] . ' ' . $ui['hint'] . ' ' . $key . ' ' . $label . ' ' . $group['label']);
                                                        $badgeSensitif = false;
                                                        $badgeKoord = false;
                                                        foreach ($ui['badges'] as $badge) {
                                                            if (($badge['kind'] ?? '') === 'sensitif') {
                                                                $badgeSensitif = true;
                                                            }
                                                            if (($badge['kind'] ?? '') === 'koordinator') {
                                                                $badgeKoord = true;
                                                            }
                                                        }
                                                        ?>
                                                        <label class="perm-item<?= in_array($key, $selected, true) ? ' is-checked' : '' ?>"
                                                               data-perm-search="<?= htmlspecialchars($searchBlob) ?>"
                                                               for="perm_<?= $uid ?>_<?= htmlspecialchars($key) ?>">
                                                            <span class="perm-item__check">
                                                                <input class="form-check-input perm-checkbox" type="checkbox"
                                                                       name="permissions[]"
                                                                       value="<?= htmlspecialchars($key) ?>"
                                                                       id="perm_<?= $uid ?>_<?= htmlspecialchars($key) ?>"
                                                                       data-group="<?= htmlspecialchars($groupId) ?>"
                                                                       <?= in_array($key, $selected, true) ? 'checked' : '' ?>>
                                                            </span>
                                                            <span class="perm-item__main">
                                                                <span class="perm-item__title"><?= htmlspecialchars($ui['title']) ?></span>
                                                                <span class="perm-item__hint"><?= htmlspecialchars($ui['hint']) ?></span>
                                                            </span>
                                                            <span class="perm-item__meta">
                                                                <?php if ($badgeSensitif): ?>
                                                                    <span class="badge perm-badge-sensitif">SENSITIF</span>
                                                                <?php endif; ?>
                                                                <?php if ($badgeKoord): ?>
                                                                    <span class="badge perm-badge-koordinator">KOORDINATOR</span>
                                                                <?php endif; ?>
                                                                <span class="perm-item__key"><?= htmlspecialchars($key) ?></span>
                                                            </span>
                                                        </label>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </section>
                                    <?php endforeach; ?>
                                    </div>
                                    <p class="perm-search-empty text-muted small text-center py-4 d-none mb-0">Tidak ada fitur yang cocok dengan pencarian.</p>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-success">Simpan akses</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>
<?php endforeach; ?>

<script>
    (function () {
        function syncItemCheckedClass(checkbox) {
            const row = checkbox.closest('.perm-item');
            if (row) {
                row.classList.toggle('is-checked', checkbox.checked);
            }
        }

        function updateGroupCounts(form) {
            form.querySelectorAll('.perm-accordion-group').forEach(function (group) {
                const g = group.getAttribute('data-group');
                const boxes = form.querySelectorAll('.perm-checkbox[data-group="' + g + '"]');
                let checked = 0;
                boxes.forEach(function (c) {
                    if (c.checked) checked += 1;
                });
                const el = group.querySelector('.perm-group-checked');
                if (el) el.textContent = String(checked);
            });
        }

        function updatePermCount(form) {
            const label = form.querySelector('.perm-count-label');
            if (label) {
                label.textContent = String(form.querySelectorAll('.perm-checkbox:checked').length);
            }
            form.querySelectorAll('.perm-checkbox').forEach(syncItemCheckedClass);
            updateGroupCounts(form);
        }

        function permScrollEl(form) {
            return form.querySelector('.perm-access-scroll');
        }

        function permScrollBy(form, delta) {
            const el = permScrollEl(form);
            if (!el) return;
            el.scrollBy({ top: delta, behavior: 'smooth' });
        }

        function permScrollToGroup(form, groupId) {
            const scroll = permScrollEl(form);
            if (!scroll || !groupId) return;
            const block = scroll.querySelector('.perm-group[data-group="' + groupId + '"]');
            if (!block) return;
            const body = block.querySelector('.perm-accordion-body-wrap');
            if (body && typeof bootstrap !== 'undefined' && !body.classList.contains('show')) {
                bootstrap.Collapse.getOrCreateInstance(body, { toggle: false }).show();
            }
            const scrollRect = scroll.getBoundingClientRect();
            const blockRect = block.getBoundingClientRect();
            scroll.scrollTop += blockRect.top - scrollRect.top - 8;
        }

        function setGroupOpenState(group, open) {
            group.classList.toggle('is-open', open);
            const toggle = group.querySelector('.perm-accordion-toggle');
            if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        }

        function expandAllGroups(form) {
            form.querySelectorAll('.perm-accordion-group').forEach(function (group) {
                const body = group.querySelector('.perm-accordion-body-wrap');
                if (body && typeof bootstrap !== 'undefined') {
                    bootstrap.Collapse.getOrCreateInstance(body, { toggle: false }).show();
                } else if (body) {
                    body.classList.add('show');
                }
                setGroupOpenState(group, true);
            });
        }

        function collapseAllGroups(form) {
            form.querySelectorAll('.perm-accordion-group').forEach(function (group) {
                const body = group.querySelector('.perm-accordion-body-wrap');
                if (body && typeof bootstrap !== 'undefined') {
                    bootstrap.Collapse.getOrCreateInstance(body, { toggle: false }).hide();
                } else if (body) {
                    body.classList.remove('show');
                }
                setGroupOpenState(group, false);
            });
        }

        function filterPermItems(form, query) {
            const q = String(query || '').trim().toLowerCase();
            const emptyEl = form.querySelector('.perm-search-empty');
            let visibleItems = 0;
            form.querySelectorAll('.perm-accordion-group').forEach(function (group) {
                let groupVisible = 0;
                group.querySelectorAll('.perm-item').forEach(function (item) {
                    const blob = item.getAttribute('data-perm-search') || '';
                    const show = q === '' || blob.indexOf(q) !== -1;
                    item.classList.toggle('is-perm-hidden', !show);
                    if (show) {
                        groupVisible += 1;
                        visibleItems += 1;
                    }
                });
                group.classList.toggle('is-perm-hidden', groupVisible === 0);
                if (q !== '' && groupVisible > 0) {
                    const body = group.querySelector('.perm-accordion-body-wrap');
                    if (body && typeof bootstrap !== 'undefined') {
                        bootstrap.Collapse.getOrCreateInstance(body, { toggle: false }).show();
                    } else if (body) {
                        body.classList.add('show');
                    }
                    setGroupOpenState(group, true);
                }
            });
            if (emptyEl) {
                emptyEl.classList.toggle('d-none', visibleItems > 0 || q === '');
            }
        }

        document.querySelectorAll('.perm-form').forEach(function (form) {
            const checks = form.querySelectorAll('.perm-checkbox');
            const checkAll = form.querySelector('.perm-check-all');
            const uncheckAll = form.querySelector('.perm-uncheck-all');
            const expandAll = form.querySelector('.perm-expand-all');
            const collapseAll = form.querySelector('.perm-collapse-all');
            const searchInput = form.querySelector('.perm-search-input');
            const scrollStep = 220;

            form.querySelectorAll('.perm-accordion-body-wrap').forEach(function (body) {
                body.addEventListener('shown.bs.collapse', function () {
                    const group = body.closest('.perm-accordion-group');
                    if (group) setGroupOpenState(group, true);
                });
                body.addEventListener('hidden.bs.collapse', function () {
                    const group = body.closest('.perm-accordion-group');
                    if (group) setGroupOpenState(group, false);
                });
            });

            form.querySelectorAll('.perm-group-check').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const g = btn.getAttribute('data-group');
                    const group = form.querySelector('.perm-accordion-group[data-group="' + g + '"]');
                    if (group) {
                        const body = group.querySelector('.perm-accordion-body-wrap');
                        if (body && typeof bootstrap !== 'undefined' && !body.classList.contains('show')) {
                            bootstrap.Collapse.getOrCreateInstance(body, { toggle: false }).show();
                        }
                    }
                    checks.forEach(function (c) {
                        if (c.getAttribute('data-group') !== g) return;
                        if (c.closest('.perm-item.is-perm-hidden')) return;
                        c.checked = true;
                    });
                    updatePermCount(form);
                });
            });

            if (expandAll) {
                expandAll.addEventListener('click', function () { expandAllGroups(form); });
            }
            if (collapseAll) {
                collapseAll.addEventListener('click', function () { collapseAllGroups(form); });
            }

            if (searchInput) {
                searchInput.addEventListener('input', function () {
                    filterPermItems(form, searchInput.value);
                });
            }

            const scrollArea = permScrollEl(form);
            if (scrollArea) {
                scrollArea.addEventListener('wheel', function (e) {
                    e.stopPropagation();
                }, { passive: true });
                scrollArea.addEventListener('keydown', function (e) {
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        permScrollBy(form, scrollStep);
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        permScrollBy(form, -scrollStep);
                    } else if (e.key === 'PageDown') {
                        e.preventDefault();
                        permScrollBy(form, scrollArea.clientHeight - 40);
                    } else if (e.key === 'PageUp') {
                        e.preventDefault();
                        permScrollBy(form, -(scrollArea.clientHeight - 40));
                    }
                });
            }
            checks.forEach(function (c) {
                syncItemCheckedClass(c);
                c.addEventListener('change', function () { updatePermCount(form); });
            });
            if (checkAll) {
                checkAll.addEventListener('click', function () {
                    checks.forEach(function (c) {
                        if (!c.closest('.perm-item.is-perm-hidden') && !c.closest('.perm-accordion-group.is-perm-hidden')) {
                            c.checked = true;
                        }
                    });
                    updatePermCount(form);
                });
            }
            if (uncheckAll) {
                uncheckAll.addEventListener('click', function () {
                    checks.forEach(function (c) { c.checked = false; });
                    updatePermCount(form);
                });
            }
            const presetKeys = <?= json_encode([
                'keuangan_semua' => user_permission_preset_keys('keuangan_semua'),
                'keuangan_operasional' => user_permission_preset_keys('keuangan_operasional'),
                'keuangan_laporan_saja' => user_permission_preset_keys('keuangan_laporan_saja'),
                'pkpps_semua' => user_permission_preset_keys('pkpps_semua'),
                'kajian_semua' => user_permission_preset_keys('kajian_semua'),
                'jamaah_semua' => user_permission_preset_keys('jamaah_semua'),
                'jabatan_admin_kartu_qr' => user_permission_preset_keys('jabatan_admin_kartu_qr'),
                'jabatan_koordinator_ketertiban' => user_permission_preset_keys('jabatan_koordinator_ketertiban'),
                'jabatan_awan_ketertiban' => user_permission_preset_keys('jabatan_awan_ketertiban'),
                'jabatan_koordinator_kesehatan' => user_permission_preset_keys('jabatan_koordinator_kesehatan'),
                'jabatan_awan_kesehatan' => user_permission_preset_keys('jabatan_awan_kesehatan'),
                'jabatan_bendahara' => user_permission_preset_keys('jabatan_bendahara'),
                'jabatan_admin_operasional' => user_permission_preset_keys('jabatan_admin_operasional'),
            ], JSON_THROW_ON_ERROR) ?>;
            form.querySelectorAll('.perm-preset-jabatan').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const preset = btn.getAttribute('data-preset') || '';
                    const keys = presetKeys[preset] || [];
                    checks.forEach(function (c) {
                        c.checked = keys.indexOf(c.value) >= 0;
                    });
                    updatePermCount(form);
                    expandAllGroups(form);
                });
            });
            updateGroupCounts(form);
        });

        <?php if ($openKerabatUserId > 0): ?>
        const openKerabat = document.getElementById('kerabatUserModal<?= $openKerabatUserId ?>');
        if (openKerabat && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(openKerabat).show();
        }
        <?php endif; ?>
        <?php if ($openAksesUserId > 0): ?>
        const openModal = document.getElementById('accessUserModal<?= $openAksesUserId ?>');
        if (openModal && typeof bootstrap !== 'undefined') {
            const inst = bootstrap.Modal.getOrCreateInstance(openModal);
            openModal.addEventListener('shown.bs.modal', function () {
                const form = openModal.querySelector('.perm-form');
                if (form) {
                    permScrollToGroup(form, 'keuangan');
                }
            }, { once: true });
            inst.show();
        }
        <?php endif; ?>
    })();
</script>
<script>
(function () {
    function syncRoleUi(root) {
        if (!root) return;
        var sel = root.querySelector('[data-admin-role-select]');
        if (!sel) return;
        var isKop = sel.value === 'petugas_koperasi';
        root.querySelectorAll('[data-admin-koperasi-wrap]').forEach(function (el) {
            el.classList.toggle('d-none', !isKop);
            var kopSel = el.querySelector('select[name="koperasi_id"]');
            if (kopSel) {
                kopSel.required = isKop;
            }
        });
        root.querySelectorAll('[data-admin-super-wrap]').forEach(function (el) {
            el.classList.toggle('d-none', isKop);
            if (isKop) {
                var cb = el.querySelector('input[name="is_super_admin"]');
                if (cb) cb.checked = false;
            }
        });
    }
    document.querySelectorAll('[data-admin-role-select]').forEach(function (sel) {
        var root = sel.closest('form') || document;
        sel.addEventListener('change', function () { syncRoleUi(root); });
        syncRoleUi(root);
    });
})();
</script>

<?php
require_once __DIR__ . '/includes/settings_nav.php';
require_once __DIR__ . '/../includes/footer.php';
