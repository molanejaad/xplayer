-- عکس در پیام‌های تیکت. سایت بعد از Pull خودش آن را اجرا می‌کند (database-upgrades.php).
ALTER TABLE ticket_messages ADD COLUMN images VARCHAR(200) CHARACTER SET ascii NOT NULL DEFAULT '';
