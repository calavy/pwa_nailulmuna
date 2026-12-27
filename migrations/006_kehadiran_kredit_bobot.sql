-- Bobot uji coba persentase kehadiran sistem kredit.
-- Tidak mengubah rumus rekap resmi. Idempotent.

INSERT INTO app_settings (setting_key, setting_value)
SELECT 'kehadiran_kredit_bobot_hadir', '1'
WHERE NOT EXISTS (
    SELECT 1 FROM app_settings WHERE setting_key = 'kehadiran_kredit_bobot_hadir'
);

INSERT INTO app_settings (setting_key, setting_value)
SELECT 'kehadiran_kredit_bobot_telat', '0.75'
WHERE NOT EXISTS (
    SELECT 1 FROM app_settings WHERE setting_key = 'kehadiran_kredit_bobot_telat'
);

INSERT INTO app_settings (setting_key, setting_value)
SELECT 'kehadiran_kredit_bobot_sakit', '0.75'
WHERE NOT EXISTS (
    SELECT 1 FROM app_settings WHERE setting_key = 'kehadiran_kredit_bobot_sakit'
);

INSERT INTO app_settings (setting_key, setting_value)
SELECT 'kehadiran_kredit_bobot_izin', '0.5'
WHERE NOT EXISTS (
    SELECT 1 FROM app_settings WHERE setting_key = 'kehadiran_kredit_bobot_izin'
);

INSERT INTO app_settings (setting_key, setting_value)
SELECT 'kehadiran_kredit_bobot_alpa', '0'
WHERE NOT EXISTS (
    SELECT 1 FROM app_settings WHERE setting_key = 'kehadiran_kredit_bobot_alpa'
);
