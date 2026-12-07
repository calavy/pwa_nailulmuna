<?php

declare(strict_types=1);

/** Dipanggil dari presensi/scan.php atau presensi_scan_portal_json(). */
    presensi_scan_jadwal_context_invalidate();
    if (!function_exists('sesi_presensi_jendela_wajib')) {
        require_once __DIR__ . '/sesi_presensi.php';
    }
    if (sesi_presensi_jendela_wajib($pdo)) {
        sesi_presensi_tutup_yang_lewat_batas($pdo);
    }
    if (!function_exists('presensi_scan_perangkat_resolve_request')) {
        require_once __DIR__ . '/presensi_scan_perangkat.php';
    }
    $scanPerangkatId = 0;
    kegiatan_khusus_ensure_schema_deferred($pdo);
    $scanClock = presensi_scan_resolve_clock($_POST, [
        'trust_delayed_client' => presensi_scan_trust_delayed_client_clock($_POST),
    ]);
    /** @var array<string, mixed> $scanResponseMeta */
    $scanResponseMeta = [
        'scan_clock' => presensi_scan_clock_meta($scanClock),
    ];
    $action = trim((string) ($_POST['action'] ?? ''));
    if ($action === 'munawib_pick_schedule') {
        $pending = $_SESSION['munawib_scan_pending'] ?? null;
        $pickKid = (int) ($_POST['kegiatan_id'] ?? 0);
        $pickMid = (int) ($_POST['munawib_id'] ?? 0);
        if (is_array($pending) && $pickKid > 0 && $pickMid > 0 && (int) ($pending['munawib_id'] ?? 0) === $pickMid) {
            $allowedSlots = is_array($pending['slots'] ?? null) ? $pending['slots'] : [];
            $okSlot = null;
            foreach ($allowedSlots as $slot) {
                if ((int) ($slot['kegiatan_id'] ?? 0) === $pickKid) {
                    $okSlot = $slot;
                    break;
                }
            }
            if ($okSlot !== null) {
                $resPick = munawib_catat_presensi($pdo, $pickMid, $pickKid, $scanClock['tanggal'], $scanClock['jam'], $createdBy);
                $resultType = $resPick['ok'] ? 'success' : 'warning';
                $resultMessage = ($resPick['ok'] ? 'Munawib: ' : '') . $resPick['message'];
                if ($resPick['ok']) {
                    $resultMessage .= ' · ' . (string) ($okSlot['nama_kegiatan'] ?? ('Kegiatan #' . $pickKid));
                }
            } else {
                $resultType = 'warning';
                $resultMessage = 'Jadwal yang dipilih tidak valid. Silakan scan ulang munawib.';
            }
        } else {
            $resultType = 'warning';
            $resultMessage = 'Pilihan jadwal munawib tidak ditemukan. Silakan scan ulang.';
        }
        unset($_SESSION['munawib_scan_pending']);
        goto end_scan_process;
    }

    if (($_POST['scan_source'] ?? '') !== 'camera') {
        $resultType = 'warning';
        $resultMessage = 'Input manual dinonaktifkan. Silakan gunakan scan kamera.';
    } else {
    $code = trim($_POST['kode_qr'] ?? '');
    if ($code !== '') {
        require_once __DIR__ . '/santri_kartu_sementara.php';
        $santri = santri_resolve_by_scan_code($pdo, $code, true);
        if (is_array($santri)) {
            $loadFull = $pdo->prepare('SELECT * FROM santri WHERE id = :id LIMIT 1');
            $loadFull->execute(['id' => (int) ($santri['id'] ?? 0)]);
            $santri = $loadFull->fetch() ?: $santri;
        } else {
            $santri = null;
        }

        $pembimbing = null;
        $munawib = null;
        if (!$santri && table_exists($pdo, 'pembimbing')) {
            $findP = $pdo->prepare('SELECT id, nama_pembimbing FROM pembimbing WHERE qr = :code OR nip = :code LIMIT 1');
            $findP->execute(['code' => $code]);
            $pembimbing = $findP->fetch() ?: null;
        }
        if (!$santri && !$pembimbing && function_exists('munawib_find_by_code')) {
            munawib_ensure_schema($pdo);
            $munawib = munawib_find_by_code($pdo, $code);
        }
        if (!$santri && !$pembimbing && !$munawib) {
            $resultType = 'warning';
            $resultMessage = 'Peringatan: kode QR tidak terdaftar (santri, pembimbing, atau munawib).';
        } elseif ($santri) {
            unset($_SESSION['munawib_scan_pending']);
            $devGate = presensi_scan_perangkat_resolve_request($pdo, $_POST);
            if (empty($devGate['diizinkan'])) {
                $resultType = 'warning';
                $resultMessage = (string) ($devGate['alasan'] ?? 'HP ini belum terdaftar sebagai perangkat scan.');
                goto end_scan_process;
            }
            $scanPerangkatId = (int) ($devGate['perangkat_id'] ?? 0);
            $izinSelesaiMsg = $izinSelesaiMsgPreset;
            if ($izinSelesaiMsg === '') {
                $izinSelesai = perizinan_selesai_dari_scan_kartu($pdo, (int) $santri['id'], $createdBy);
                if ($izinSelesai !== null && ($izinSelesai['ok'] ?? false)) {
                    $izinSelesaiMsg = (string) ($izinSelesai['message'] ?? 'Izin selesai.') . ' Santri kembali aktif. ';
                }
            } else {
                $izinSelesai = ['ok' => true];
            }
            $chkAktif = $pdo->prepare('SELECT 1 FROM santri s WHERE s.id = :id AND ' . santri_sql_aktif_only('s') . ' LIMIT 1');
            $chkAktif->execute(['id' => (int) $santri['id']]);
            if (!$chkAktif->fetchColumn()) {
                if ($izinSelesai === null || !($izinSelesai['ok'] ?? false)) {
                    $pesanNonaktif = santri_pesan_scan_nonaktif($santri);
                    $resultType = 'warning';
                    $resultMessage = $pesanNonaktif ?? 'Santri tidak aktif atau sedang izin — presensi tidak dicatat. Saat kembali dari izin, scan QR kartu santri di halaman ini.';
                    goto end_scan_process;
                }
            }
            $tanggal = $scanClock['tanggal'];
            require_once __DIR__ . '/santri_penepian_keaktifan.php';
            $penepianSelesai = santri_penepian_selesai_dari_scan_kartu($pdo, (int) ($santri['id'] ?? 0), $tanggal);
            if ($penepianSelesai !== null && ($penepianSelesai['ok'] ?? false)) {
                $izinSelesaiMsg .= (string) ($penepianSelesai['message'] ?? 'Penepian selesai.') . ' Santri kembali aktif keaktifan. ';
            }
            if (santri_penepian_blocks_presensi($pdo, (int) ($santri['id'] ?? 0), $tanggal)) {
                $resultType = 'warning';
                $prefix = $izinSelesaiMsg !== '' ? $izinSelesaiMsg : '';
                $resultMessage = $prefix . 'Sedang menepi keaktifan — presensi tidak dihitung. Scan ulang setelah penepian ditutup, atau minta pengasuh menutup penepian.';
                goto end_scan_process;
            }
            ensure_akademik_libur_table($pdo);
            $liburP = akademik_libur_info($pdo, $tanggal, 'presensi');
            $jam = $scanClock['jam'];
            $hijri = akademik_hijri_ym_untuk_masehi($pdo, $tanggal);
            pkpps_ensure_schema($pdo);
            $kegiatan = activity_for_pkpps_santri($pdo, (int) $santri['id'], $tanggal, $jam);
            $jendelaWajib = false;
            if (!$kegiatan) {
                require_once __DIR__ . '/sesi_presensi.php';
                $jendelaWajib = sesi_presensi_jendela_wajib($pdo);
                if ($jendelaWajib) {
                    $cariSesi = sesi_presensi_cari_scan($pdo, (string) ($santri['tingkatan'] ?? ''), $tanggal, $jam);
                    if (($cariSesi['tolak'] ?? '') !== '') {
                        $resultType = 'warning';
                        $resultMessage = (string) $cariSesi['tolak'];
                        goto end_scan_process;
                    }
                    $kegiatan = $cariSesi['kegiatan'] ?? null;
                } else {
                    $kegiatan = activity_for_tingkatan($pdo, (string) ($santri['tingkatan'] ?? ''), $tanggal, $jam);
                }
            }
            $modeLiburAktif = akademik_libur_presensi_mode_aktif_di_tanggal($pdo, $tanggal);
            if ($liburP !== null && akademik_blokir_presensi_libur($pdo)) {
                if ($modeLiburAktif === 'ALL_BLOCKED') {
                    $resultType = 'warning';
                    $resultMessage = 'Hari libur akademik: ' . $liburP['nama'] . ' — semua jalur presensi diliburkan.';
                    goto end_scan_process;
                }
                if ($kegiatan) {
                    $kategori = strtoupper((string) ($kegiatan['kategori_kegiatan'] ?? 'TAALIM'));
                    if (!akademik_libur_presensi_diizinkan($pdo, $kategori)) {
                        $resultType = 'warning';
                        $resultMessage = 'Hari libur akademik: ' . $liburP['nama'] . ' — mode saat libur: ' . akademik_libur_presensi_mode_label($pdo) . '.';
                        goto end_scan_process;
                    }
                }
            }
            $kegiatanKhusus = null;
            if (!$kegiatan) {
                $kegiatanKhusus = kegiatan_khusus_find_active_for_santri(
                    $pdo,
                    $tanggal,
                    $jam,
                    (int) ($santri['id'] ?? 0),
                    (string) ($santri['tingkatan'] ?? '')
                );
            }
            if (!$kegiatan) {
                if ($kegiatanKhusus === null) {
                    $resultType = 'warning';
                    $tingkatanSantri = trim((string) ($santri['tingkatan'] ?? '')) ?: '-';
                    $activeSlots = presensi_scan_active_slots_at($pdo, $tanggal, $jam);
                    $scanResponseMeta['active_slots'] = presensi_scan_active_slots_compact($activeSlots);
                    $activeList = presensi_scan_format_active_slots_list($activeSlots);
                    $jamShort = substr($jam, 0, 5);
                    if ($modeLiburAktif !== null) {
                        $resultMessage = 'Kartu terbaca. Hari libur akademik: ' . ($liburP['nama'] ?? 'Libur') . ' — mode saat libur: ' . akademik_libur_presensi_mode_label($pdo) . '.';
                    } elseif (!empty($jendelaWajib)) {
                        $resultMessage = 'Kartu terbaca. Jendela presensi belum dibuka petugas untuk tingkatan ' . $tingkatanSantri . '.';
                    } else {
                        $pkppsLabel = pkpps_tingkatan_nama_for_santri($pdo, (int) $santri['id']);
                        $resultMessage = 'Kartu terbaca. Tidak ada jadwal aktif untuk tingkatan ' . $tingkatanSantri . ' pukul ' . $jamShort . '.';
                        if ($pkppsLabel !== '') {
                            $resultMessage .= ' (PKPPS: ' . $pkppsLabel . '.)';
                        }
                        if ($activeList !== '') {
                            $resultMessage .= ' Yang berlangsung sekarang: ' . $activeList . '.';
                        } elseif ($activeSlots === []) {
                            $resultMessage .= ' Belum ada kegiatan berlangsung di sistem untuk jam ini.';
                        }
                    }
                    if (!empty($scanClock['from_client_skew'])) {
                        $resultMessage .= ' Jam HP tidak sinkron — absensi memakai waktu server.';
                    }
                    goto end_scan_process;
                }
                $cekKhusus = $pdo->prepare('
                    SELECT id
                    FROM presensi_kegiatan_khusus
                    WHERE kegiatan_khusus_id = :kid AND santri_id = :sid AND tanggal = :tgl
                    LIMIT 1
                ');
                $cekKhusus->execute([
                    'kid' => (int) ($kegiatanKhusus['id'] ?? 0),
                    'sid' => (int) ($santri['id'] ?? 0),
                    'tgl' => $tanggal,
                ]);
                if ($cekKhusus->fetch()) {
                    $resultType = 'warning';
                    $resultMessage = 'Presensi kegiatan khusus sudah tercatat untuk ' . $santri['nama_santri'] . '.';
                    goto end_scan_process;
                }
                if ($scanPerangkatId > 0 && column_exists($pdo, 'presensi_kegiatan_khusus', 'scan_perangkat_id')) {
                    $insKhusus = $pdo->prepare('
                        INSERT INTO presensi_kegiatan_khusus (kegiatan_khusus_id, santri_id, tanggal, jam, created_by, scan_perangkat_id)
                        VALUES (:kid, :sid, :tgl, :jam, :by, :dev)
                    ');
                    $insKhusus->execute([
                        'kid' => (int) ($kegiatanKhusus['id'] ?? 0),
                        'sid' => (int) ($santri['id'] ?? 0),
                        'tgl' => $tanggal,
                        'jam' => $jam,
                        'by' => $createdBy,
                        'dev' => $scanPerangkatId,
                    ]);
                } else {
                    $insKhusus = $pdo->prepare('
                        INSERT INTO presensi_kegiatan_khusus (kegiatan_khusus_id, santri_id, tanggal, jam, created_by)
                        VALUES (:kid, :sid, :tgl, :jam, :by)
                    ');
                    $insKhusus->execute([
                        'kid' => (int) ($kegiatanKhusus['id'] ?? 0),
                        'sid' => (int) ($santri['id'] ?? 0),
                        'tgl' => $tanggal,
                        'jam' => $jam,
                        'by' => $createdBy,
                    ]);
                }
                if ($scanPerangkatId > 0) {
                    presensi_scan_perangkat_tandai_pakai($pdo, $scanPerangkatId);
                }
                $resultType = 'success';
                $resultMessage = 'Santri hadir kegiatan khusus: ' . $santri['nama_santri']
                    . ' · ' . (string) ($kegiatanKhusus['nama_kegiatan'] ?? 'Kegiatan')
                    . ' [' . substr((string) ($kegiatanKhusus['jam_mulai'] ?? ''), 0, 5)
                    . '-' . substr((string) ($kegiatanKhusus['jam_selesai'] ?? ''), 0, 5) . ']';
                goto end_scan_process;
            }
            $kegiatanId = isset($kegiatan['id']) ? (int) $kegiatan['id'] : null;
            $jadwalId = isset($kegiatan['jadwal_kegiatan_id']) ? (int) $kegiatan['jadwal_kegiatan_id'] : 0;
            $pkppsJadwalId = isset($kegiatan['pkpps_jadwal_id']) ? (int) $kegiatan['pkpps_jadwal_id'] : 0;
            if (!$jendelaWajib && function_exists('sesi_presensi_jendela_wajib')) {
                $jendelaWajib = sesi_presensi_jendela_wajib($pdo);
            }
            if ($jendelaWajib && $jadwalId > 0 && $pkppsJadwalId <= 0) {
                if (!function_exists('sesi_presensi_scan_diizinkan')) {
                    require_once __DIR__ . '/sesi_presensi.php';
                }
                $izinSesi = sesi_presensi_scan_diizinkan($pdo, $jadwalId, $tanggal, $jam);
                if (empty($izinSesi['diizinkan'])) {
                    $resultType = 'warning';
                    $resultMessage = (string) ($izinSesi['alasan'] ?? 'Sesi belum dibuka petugas.');
                    goto end_scan_process;
                }
            }
            ensure_presensi_jadwal_column($pdo);
            $lateThreshold = (int) app_setting($pdo, 'batas_telat_menit', '15');
            $catatan = presensi_scan_catatan_telat(
                isset($kegiatan['jam_mulai']) ? (string) $kegiatan['jam_mulai'] : null,
                $jam,
                $lateThreshold
            );

            $clientUuidPresensi = offline_sync_client_uuid_from_post($_POST);
            if ($clientUuidPresensi !== '') {
                $idemPresensi = offline_sync_idempotent_response($pdo, $clientUuidPresensi, 'presensi_scan');
                if ($idemPresensi !== null && ($idemPresensi['handled'] ?? false)) {
                    $resultType = (string) ($idemPresensi['type'] ?? 'success');
                    $resultMessage = (string) ($idemPresensi['message'] ?? 'OK');
                    goto end_scan_process;
                }
            }

            $existingStmt = $pdo->prepare('
                SELECT id, status_presensi, jam_presensi
                FROM presensi
                WHERE santri_id = :santri_id
                  AND tanggal_presensi = :tanggal_presensi
                  AND (
                        (:kegiatan_id IS NULL AND kegiatan_id IS NULL)
                        OR kegiatan_id = :kegiatan_id
                  )
                ORDER BY id DESC
                LIMIT 1
            ');
            $existingStmt->execute([
                'santri_id' => (int) $santri['id'],
                'tanggal_presensi' => $tanggal,
                'kegiatan_id' => $kegiatanId,
            ]);
            $existing = $existingStmt->fetch();
            $presensiRowId = 0;
            if ($existing) {
                $decision = offline_sync_presensi_existing_decision(
                    is_array($existing) ? $existing : [],
                    $jam,
                    (bool) ($scanClock['from_client'] ?? false)
                );
                if (($decision['action'] ?? '') === 'replace') {
                    if ($scanPerangkatId > 0 && column_exists($pdo, 'presensi', 'scan_perangkat_id')) {
                        $updPres = $pdo->prepare('UPDATE presensi SET jam_presensi = :jam, catatan = :catatan, scan_perangkat_id = :dev WHERE id = :id');
                        $updPres->execute([
                            'jam' => $jam,
                            'catatan' => $catatan,
                            'dev' => $scanPerangkatId,
                            'id' => (int) $existing['id'],
                        ]);
                    } else {
                        $updPres = $pdo->prepare('UPDATE presensi SET jam_presensi = :jam, catatan = :catatan WHERE id = :id');
                        $updPres->execute([
                            'jam' => $jam,
                            'catatan' => $catatan,
                            'id' => (int) $existing['id'],
                        ]);
                    }
                    $presensiRowId = (int) $existing['id'];
                    if ($scanPerangkatId > 0) {
                        presensi_scan_perangkat_tandai_pakai($pdo, $scanPerangkatId);
                    }
                    if ($clientUuidPresensi !== '') {
                        offline_sync_log_write(
                            $pdo,
                            $clientUuidPresensi,
                            'presensi_scan',
                            $createdBy,
                            'accepted',
                            $presensiRowId,
                            trim((string) ($_POST['scan_client_at'] ?? '')) ?: null
                        );
                    }
                } else {
                    // type: duplicate agar antrian offline langsung bersih (tanpa retry).
                    $resultType = 'duplicate';
                    $resultMessage = (string) ($decision['message'] ?? ('Duplikat — sudah tercatat di perangkat lain: ' . $santri['nama_santri'] . '.'));
                    if ($clientUuidPresensi !== '') {
                        offline_sync_log_write(
                            $pdo,
                            $clientUuidPresensi,
                            'presensi_scan',
                            $createdBy,
                            'duplicate',
                            (int) ($existing['id'] ?? 0),
                            trim((string) ($_POST['scan_client_at'] ?? '')) ?: null
                        );
                    }
                    goto end_scan_process;
                }
            } else {
                if ($scanPerangkatId > 0 && column_exists($pdo, 'presensi', 'scan_perangkat_id')) {
                    $insert = $pdo->prepare('
                        INSERT INTO presensi (santri_id, kegiatan_id, jadwal_kegiatan_id, pkpps_jadwal_id, tanggal_presensi, jam_presensi, status_presensi, kalender_hijriyah, created_by, catatan, scan_perangkat_id)
                        VALUES (:santri_id, :kegiatan_id, :jid, :pjid, :tanggal_presensi, :jam_presensi, :status_presensi, :kalender_hijriyah, :created_by, :catatan, :dev)
                    ');
                    $insert->execute([
                        'santri_id' => (int) $santri['id'],
                        'kegiatan_id' => $kegiatanId,
                        'jid' => $jadwalId > 0 ? $jadwalId : null,
                        'pjid' => $pkppsJadwalId > 0 ? $pkppsJadwalId : null,
                        'tanggal_presensi' => $tanggal,
                        'jam_presensi' => $jam,
                        'status_presensi' => 'HADIR',
                        'kalender_hijriyah' => $hijri,
                        'created_by' => $createdBy,
                        'catatan' => $catatan,
                        'dev' => $scanPerangkatId,
                    ]);
                } else {
                    $insert = $pdo->prepare('
                        INSERT INTO presensi (santri_id, kegiatan_id, jadwal_kegiatan_id, pkpps_jadwal_id, tanggal_presensi, jam_presensi, status_presensi, kalender_hijriyah, created_by, catatan)
                        VALUES (:santri_id, :kegiatan_id, :jid, :pjid, :tanggal_presensi, :jam_presensi, :status_presensi, :kalender_hijriyah, :created_by, :catatan)
                    ');
                    $insert->execute([
                        'santri_id' => (int) $santri['id'],
                        'kegiatan_id' => $kegiatanId,
                        'jid' => $jadwalId > 0 ? $jadwalId : null,
                        'pjid' => $pkppsJadwalId > 0 ? $pkppsJadwalId : null,
                        'tanggal_presensi' => $tanggal,
                        'jam_presensi' => $jam,
                        'status_presensi' => 'HADIR',
                        'kalender_hijriyah' => $hijri,
                        'created_by' => $createdBy,
                        'catatan' => $catatan,
                    ]);
                }
                $presensiRowId = (int) $pdo->lastInsertId();
                if ($scanPerangkatId > 0) {
                    presensi_scan_perangkat_tandai_pakai($pdo, $scanPerangkatId);
                }
                if ($clientUuidPresensi !== '') {
                    offline_sync_log_write(
                        $pdo,
                        $clientUuidPresensi,
                        'presensi_scan',
                        $createdBy,
                        'accepted',
                        $presensiRowId,
                        trim((string) ($_POST['scan_client_at'] ?? '')) ?: null
                    );
                }
            }

            $resultType = 'success';
            $tingkatanTampil = (string) ($santri['tingkatan'] ?: '-');
            if ($pkppsJadwalId > 0 && !empty($kegiatan['pkpps_tingkatan'])) {
                $tingkatanTampil = (string) $kegiatan['pkpps_tingkatan'] . ' (PKPPS)';
            }
            $resultMessage = $izinSelesaiMsg . 'Santri hadir: ' . $santri['nama_santri'] . ' (' . $tingkatanTampil . ').';
            $namaKeg = (string) ($kegiatan['nama_kegiatan'] ?? '');
            $tempatKeg = trim((string) ($kegiatan['tempat'] ?? ''));
            if ($namaKeg !== '') {
                $resultMessage .= ' Kegiatan: ' . $namaKeg;
            }
            if ($tempatKeg !== '') {
                $resultMessage .= ' — Tempat: ' . $tempatKeg;
            }
            try {
                presensi_notif_santri_hadir($pdo, $santri, $kegiatan, $tanggal, $jam, $catatan);
            } catch (Throwable $e) {
                // jangan ganggu alur scan
            }
        } elseif ($munawib) {
            $tanggal = $scanClock['tanggal'];
            $jam = $scanClock['jam'];
            $liburP = akademik_libur_info($pdo, $tanggal, 'presensi');
            $modeLiburAktif = akademik_libur_presensi_mode_aktif_di_tanggal($pdo, $tanggal);
            if ($modeLiburAktif === 'ALL_BLOCKED') {
                $resultType = 'warning';
                $resultMessage = 'Hari libur akademik: ' . $liburP['nama'] . ' — presensi tidak dicatat.';
                goto end_scan_process;
            }
            require_once __DIR__ . '/munawib.php';
            $mwIdScan = (int) ($munawib['id'] ?? 0);
            $slotsM = munawib_active_scan_slots($pdo, $mwIdScan, $tanggal, $jam);
            if ($slotsM === []) {
                $resultType = 'warning';
                $resultMessage = 'Tidak ada kegiatan aktif untuk scan munawib pada jam ini.';
                goto end_scan_process;
            }
            $_SESSION['munawib_scan_pending'] = [
                'munawib_id' => $mwIdScan,
                'munawib_nama' => (string) ($munawib['nama'] ?? ''),
                'slots' => munawib_pending_slots_from_scan($pdo, $slotsM, $tanggal, $jam),
                'created_at' => time(),
            ];
            $resultType = 'warning';
            $resultMessage = 'Munawib terdeteksi: ' . (string) ($munawib['nama'] ?? '-') . '. Pilih jadwal/pembimbing yang diwakili.';
        } else {
            unset($_SESSION['munawib_scan_pending']);
            $tanggal = $scanClock['tanggal'];
            $jam = $scanClock['jam'];
            $liburP = akademik_libur_info($pdo, $tanggal, 'presensi');
            $modeLiburAktif = akademik_libur_presensi_mode_aktif_di_tanggal($pdo, $tanggal);
            pkpps_ensure_schema($pdo);
            $jadwalAktif = jadwal_aktif_for_pembimbing($pdo, (int) $pembimbing['id'], $tanggal, $jam);
            if (!$jadwalAktif) {
                $resultType = 'warning';
                $resultMessage = 'Tidak ada kegiatan aktif untuk pembimbing "' . $pembimbing['nama_pembimbing'] . '" pada jam sekarang (kajian atau PKPPS).';
                goto end_scan_process;
            }
            if ($liburP !== null && akademik_blokir_presensi_libur($pdo)) {
                if ($modeLiburAktif === 'ALL_BLOCKED') {
                    $resultType = 'warning';
                    $resultMessage = 'Hari libur akademik: ' . $liburP['nama'] . ' — semua jalur presensi diliburkan.';
                    goto end_scan_process;
                }
                $kategori = strtoupper((string) ($jadwalAktif['kategori_kegiatan'] ?? 'TAALIM'));
                if (!akademik_libur_presensi_diizinkan($pdo, $kategori)) {
                    $resultType = 'warning';
                    $resultMessage = 'Hari libur akademik: ' . $liburP['nama'] . ' — mode saat libur: ' . akademik_libur_presensi_mode_label($pdo) . '.';
                    goto end_scan_process;
                }
            }
            $check = $pdo->prepare('
                SELECT id
                FROM presensi_pembimbing
                WHERE pembimbing_id = :id
                  AND kegiatan_id = :kegiatan_id
                  AND tanggal = :tgl
                LIMIT 1
            ');
            $check->execute([
                'id' => (int) $pembimbing['id'],
                'kegiatan_id' => (int) $jadwalAktif['kegiatan_id'],
                'tgl' => $tanggal,
            ]);
            $existsThisKegiatan = $check->fetch();
            if ($existsThisKegiatan) {
                $resultType = 'warning';
                $resultMessage = 'Presensi pembimbing "' . $pembimbing['nama_pembimbing'] . '" sudah tercatat untuk kegiatan "' . (string) $jadwalAktif['nama_kegiatan'] . '".';
                goto end_scan_process;
            }
            $ins = $pdo->prepare('
                INSERT INTO presensi_pembimbing (pembimbing_id, kegiatan_id, tanggal, jam, jenis_scan, created_by)
                VALUES (:id, :kegiatan_id, :tgl, :jam, "DATANG", :by)
            ');
            $ins->execute([
                'id' => (int) $pembimbing['id'],
                'kegiatan_id' => (int) $jadwalAktif['kegiatan_id'],
                'tgl' => $tanggal,
                'jam' => $jam,
                'by' => $createdBy,
            ]);
            $resultType = 'success';
            $sumberPb = (string) ($jadwalAktif['sumber'] ?? '') === 'pkpps' ? ' (PKPPS)' : '';
            $resultMessage = 'Pembimbing hadir: ' . $pembimbing['nama_pembimbing'] . ' — Kegiatan ' . (string) $jadwalAktif['nama_kegiatan'] . $sumberPb;
            $tempat = trim((string) ($jadwalAktif['tempat'] ?? ''));
            if ($tempat !== '') {
                $resultMessage .= ' (Tempat: ' . $tempat . ')';
            }
            try {
                presensi_notif_pembimbing_hadir($pdo, $pembimbing, (string) $jadwalAktif['nama_kegiatan'], $tanggal, $jam);
            } catch (Throwable $e) {
                // jangan ganggu alur scan
            }
        }
    }
    }
end_scan_process:

/** @var array<string, mixed> $scanPortalJsonExtra */
$scanPortalJsonExtra = [];
if (isset($scanResponseMeta['scan_clock'])) {
    $scanPortalJsonExtra['scan_clock'] = $scanResponseMeta['scan_clock'];
}
if (!empty($scanResponseMeta['active_slots'])) {
    $scanPortalJsonExtra['active_slots'] = $scanResponseMeta['active_slots'];
}

if ($resultMessage !== null && $resultMessage !== '' && $resultType === 'warning') {
    $pendingForClassify = $_SESSION['munawib_scan_pending'] ?? null;
    if (is_array($pendingForClassify) && !empty($pendingForClassify['slots'])) {
        $resultType = 'info';
    } elseif (preg_match('/Kartu terbaca|luar jadwal|tidak ada jadwal aktif|Santri tidak aktif|dinonaktifkan pada|Hari libur akademik/i', $resultMessage)) {
        $resultType = 'warning';
    } elseif (preg_match('/sudah tercatat|sudah scan|Scan ditolak|sudah diwakili|pembimbing asli sudah|Kegiatan ini sudah|sudah scan pada jadwal|Duplikat/i', $resultMessage)) {
        $resultType = 'duplicate';
    } else {
        $resultType = 'danger';
    }
}
