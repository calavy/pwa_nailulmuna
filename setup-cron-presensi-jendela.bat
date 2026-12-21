@echo off
setlocal
title PWA Nailul Muna - Cron Tutup Jendela Presensi
echo.
echo ============================================================
echo  Jadwalkan cron tutup jendela + tulis ALPA (setiap 5 menit)
echo  Syarat: saklar presensi_jendela_wajib = 1 di DB yang aktif
echo ============================================================
echo.

set "PHP_EXE=C:\xampp\php\php.exe"
set "CRON_SCRIPT=C:\xampp\htdocs\pwa_nailulmuna\cron\presensi_tutup_jendela.php"
set "CEK_SAKLAR=C:\xampp\htdocs\pwa_nailulmuna\scripts\_cek_saklar_jendela.php"
set "TASK_NAME=PWA_NailulMuna_Presensi_Jendela"

if not exist "%PHP_EXE%" (
    echo [ERROR] PHP tidak ditemukan: %PHP_EXE%
    pause
    exit /b 1
)
if not exist "%CRON_SCRIPT%" (
    echo [ERROR] Skrip cron tidak ditemukan: %CRON_SCRIPT%
    pause
    exit /b 1
)

echo Cek saklar jendela...
"%PHP_EXE%" "%CEK_SAKLAR%"
if errorlevel 1 (
    echo.
    echo [DITOLAK] Saklar presensi_jendela_wajib masih mati.
    echo Nyalakan saklar di halaman Jendela Presensi dulu, lalu jalankan ulang bat ini.
    echo Cron sengaja belum dipasang agar tidak aktif sebelum fitur dihidupkan.
    echo.
    echo Uji manual aman ^(no-op saat saklar mati^):
    echo   "%PHP_EXE%" "%CRON_SCRIPT%"
    echo.
    pause
    exit /b 2
)

echo.
echo Membuat/mengganti task Windows Scheduler: %TASK_NAME%
echo Perintah: "%PHP_EXE%" "%CRON_SCRIPT%"
echo.

schtasks /Create /TN "%TASK_NAME%" /TR "\"%PHP_EXE%\" \"%CRON_SCRIPT%\"" /SC MINUTE /MO 5 /F
if errorlevel 1 (
    echo.
    echo [GAGAL] Tidak bisa membuat task. Jalankan sebagai Administrator.
    pause
    exit /b 1
)

echo.
echo [OK] Task terjadwal setiap 5 menit.
schtasks /Query /TN "%TASK_NAME%" /FO LIST /V | findstr /I "Status Next"
echo.
echo Uji manual sekarang:
"%PHP_EXE%" "%CRON_SCRIPT%"
echo.
echo Hapus task: schtasks /Delete /TN "%TASK_NAME%" /F
echo.
pause
