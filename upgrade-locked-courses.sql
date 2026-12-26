-- «بقیهٔ دوره‌هایم را قفل‌شده نشان بده» برای لایسنس‌های تازه. سایت بعد از Pull خودش آن را اجرا می‌کند (database-upgrades.php).
ALTER TABLE publisher_license_defaults ADD COLUMN show_other_courses BOOLEAN NOT NULL DEFAULT FALSE;
