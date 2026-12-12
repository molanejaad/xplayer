-- Default license settings and the cap on devices across all platforms (1 to 9).
ALTER TABLE licenses ADD COLUMN total_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 3 AFTER windows_device_limit;
ALTER TABLE publisher_license_defaults ADD COLUMN total_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 3 AFTER windows_device_limit;
ALTER TABLE publisher_license_defaults ADD COLUMN offline_days TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN allow_recording BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN watermark_options TEXT DEFAULT NULL;
-- Existing licenses and defaults keep as many devices as their platforms allowed together, at most 9.
UPDATE licenses SET total_device_limit = LEAST(9, GREATEST(1, web_device_limit + android_device_limit + windows_device_limit));
UPDATE publisher_license_defaults SET total_device_limit = LEAST(9, GREATEST(1, web_device_limit + android_device_limit + windows_device_limit));
