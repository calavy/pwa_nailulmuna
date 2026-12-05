# Manajemen Santri - Fokus Presensi QR

Aplikasi lokal XAMPP: `http://localhost/pwa_nailulmuna`

## Setup Wajib

1. Nyalakan `Apache` dan `MySQL` di XAMPP.
2. Untuk data kerja yang sudah ada, database lokal bernama `pwa_nailulmuna` (lihat `config/database.local.php`, berkas ini tidak ikut Git).
3. Untuk ruang latihan, ikuti bagian di bawah. Jangan mengimpor data santri asli ke database latihan.

## Ruang latihan

Ruang latihan memakai database `pwa_latihan` (struktur saja, lalu data contoh fiktif). Mode ini tidak membuka database `pwa_nailulmuna` dan tidak mengirim WhatsApp atau push notification ke wali. Pesan hanya dicatat di log PHP dengan awalan `[latihan]`.

1. Salin `.env.example` menjadi `.env` di akar proyek. Isi bawaan sudah menunjuk ke `pwa_latihan` dengan `APP_MODE=latihan`.
2. Pastikan MySQL XAMPP jalan. Buat database dan impor struktur (tidak berisi data):

```bat
C:\xampp\mysql\bin\mysql.exe -u root -h 127.0.0.1 -e "CREATE DATABASE IF NOT EXISTS pwa_latihan CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"
C:\xampp\mysql\bin\mysql.exe -u root -h 127.0.0.1 pwa_latihan < database\struktur_pwa_latihan.sql
```

Jangan jalankan file SQL itu pada database `pwa_nailulmuna`.

3. Isi data contoh (3 petugas, 5 wali, 20 santri fiktif, presensi termasuk alpa, izin, dan sakit):

```bat
C:\xampp\php\php.exe scripts\isi_data_latihan.php
```

Skrip menolak jalan jika mode bukan latihan atau nama database bukan `pwa_latihan`. Menjalankan ulang tidak menghapus data.

4. Buka `http://localhost/pwa_nailulmuna`. Pita **RUANG LATIHAN** muncul di layar petugas, login, dan portal wali.

Akun contoh:

- Petugas absensi: `petugas.contoh1` / `latihan123`
- Pengurus: `petugas.contoh2` / `latihan123`
- Admin: `petugas.contoh3` / `latihan123`
- Portal wali: NIS `LTH0001` sampai `LTH0020`, PIN `123456`

Nomor wali di data contoh (`6289900001001`–`6289900001005`) fiktif. Santri `LTH0001`–`LTH0005` hadir penuh, `LTH0006`–`LTH0010` punya satu alpa, `LTH0011`–`LTH0014` tiga alpa, `LTH0015`–`LTH0017` enam alpa, `LTH0018` ada izin, `LTH0019` ada sakit, `LTH0020` campuran.

Untuk memastikan notifikasi tidak keluar ke WhatsApp: picu pengiriman dari menu yang biasa mengirim pesan wali, lalu lihat log Apache/PHP (`C:\xampp\apache\logs\error.log`). Harus ada baris `[latihan] WA tidak dikirim` dan tidak ada permintaan ke `api.fonnte.com`.

### Mode pantau izin

Saklar `tolak_otomatis_alpa` mulai mati. Selama mati, gagal syarat alpa hanya penanda pada pengajuan. Belum ada izin yang ditolak otomatis, dan layar pengasuh tidak berubah.

Buka sekali halaman perizinan di ruang latihan (agar kolom dan pengaturan kosong terpasang), lalu jalankan:

```bat
C:\xampp\mysql\bin\mysql.exe -u root -h 127.0.0.1 pwa_latihan -e "SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('tolak_otomatis_alpa','izin_syarat_alpa_jumlah','izin_syarat_alpa_hari','izin_jadwal_belanja','izin_format_pesan_wali','izin_pengirim_penolakan','izin_daftar_darurat') ORDER BY setting_key"
```

`tolak_otomatis_alpa` harus `0`. Angka alpa, rentang hari, jadwal belanja, format pesan, pengirim, dan daftar darurat harus kosong. Tabel `rekomendasi_kesehatan` terpisah dari `ehealth_records` dan masih kosong. Kolom `izin_khusus`, `melewati_syarat_alpa`, dan `alasan_penanda` pada `perizinan` tidak menghapus baris lama.

## Modul

- Scan presensi QR (`presensi/scan.php`)
- Jadwal kegiatan per tingkatan (`jadwal/index.php`)
- Perizinan + surat izin A5 (`perizinan/index.php`)
- Scan kembali dari izin (`perizinan/kembali.php`)
- Rekap presensi masehi/hijriyah (`rekap/index.php`)
- Settings WA Gateway + kriteria alpa (`settings/index.php`)
- Admin tambahan (`settings/admin.php`)
- Upload logo langsung dari komputer (`settings/index.php`)
- Import data santri massal Excel/CSV (`santri/import.php`)

## Update penting terbaru

- Tampilan aplikasi dioptimalkan untuk ponsel (`assets/css/app.css`)
- Menu aplikasi model sidebar kiri (desktop) + offcanvas (mobile)
- Surat izin A5 memakai layout modern + jam terbit otomatis
- Surat izin memuat QR return untuk scan saat santri kembali
- Nama pengasuh di surat otomatis dari settings
- Scan QR realtime ditingkatkan dengan pilihan kamera + validasi 2x scan agar lebih akurat

## Scheduler WA Otomatis

`jam_kirim_wa_auto` akan dieksekusi lebih akurat jika endpoint cron dipanggil berkala:

- File cron: `cron/wa_auto.php`
- Mode CLI (disarankan):
  - `C:\xampp\php\php.exe C:\xampp\htdocs\pwa_nailulmuna\cron\wa_auto.php`
- Mode HTTP:
  - `http://localhost/pwa_nailulmuna/cron/wa_auto.php`
  - Jika setting `wa_auto_cron_key` diisi, tambahkan `?key=ISI_KEY`.

Contoh jadwal:
- Linux cron: tiap 1 menit.
- Windows Task Scheduler: jalankan per 1 menit memakai `php.exe` + argumen file di atas.

## Menutup jendela presensi

Saat saklar `presensi_jendela_wajib` hidup, sesi yang melewati batas ditutup dan ALPA ditulis hanya untuk sesi yang sudah ditutup. Pasang pekerjaan ini tiap menit, terpisah dari cron WhatsApp.

- File: `cron/presensi_tutup_jendela.php`
- CLI:
  - `C:\xampp\php\php.exe C:\xampp\htdocs\pwa_nailulmuna\cron\presensi_tutup_jendela.php`
- HTTP:
  - `http://localhost/pwa_nailulmuna/cron/presensi_tutup_jendela.php`
  - Jika pengaturan `presensi_jendela_cron_key` diisi, tambahkan `?key=ISI_KEY`.
- Linux: `* * * * *` php dan path file di atas.
- Windows Task Scheduler: ulangi setiap 1 menit.
- Saklar mati: perintah ini tidak menulis presensi.

## Pagar ALPA lama

Saklar `presensi_jendela_wajib` yang berubah dari mati ke hidup menyimpan `presensi_jendela_berlaku_sejak` = hari berikutnya. Tanggal presensi hanya menyimpan hari, tidak menyimpan jam penulisan, dan pembaruan baris lama tidak mengubah waktu buatnya. Karena itu seluruh hari penghidupan berada di luar pagar: ALPA aturan jam jadwal yang sudah tertulis pagi itu tidak ikut terhitung. ALPA sesi, PKPPS, dan input manual mulai terhitung keesokan harinya. Sebelum tanggal mulai, ketiganya tidak masuk hitungan. Rekap tetap menampilkan angka lama. Untuk tanggal sebelum tanggal mulai, keterangannya: dihitung dengan aturan jam jadwal. Tidak ada penghapusan baris.

Mematikan saklar membuat tanggal mulai tidak dipakai: hitungan kembali memakai seluruh ALPA. Menghidupkannya lagi mencatat hari berikutnya yang baru. ALPA pada hari penghidupan yang lama, ALPA yang tertulis saat saklar sempat mati, dan semua ALPA sebelum hari berikutnya yang baru, tetap ada di tabel tetapi tidak masuk syarat izin.

## Login awal

Di ruang latihan pakai akun pada bagian Ruang latihan. Jika database lama masih memuat pengguna `admin` dengan sandi bawaan `admin123`, login itu hanya berlaku di database tersebut, bukan di `pwa_latihan`.
