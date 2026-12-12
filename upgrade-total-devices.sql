-- A cap on devices across all platforms together (0 = none), and the same in the publisher's default license settings.
ALTER TABLE licenses ADD COLUMN total_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER windows_device_limit;
ALTER TABLE publisher_license_defaults ADD COLUMN total_device_limit TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER windows_device_limit;
