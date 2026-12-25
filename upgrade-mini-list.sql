-- نمایش هر مینی‌دوره در فهرست «مینی‌دوره‌های دیگر این مدرس». سایت بعد از Pull خودش آن را اجرا می‌کند (database-upgrades.php).
ALTER TABLE chapters ADD COLUMN free_listed BOOLEAN NOT NULL DEFAULT TRUE;
