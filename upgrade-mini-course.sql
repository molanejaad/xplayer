-- Free mini course: one public chapter per course, watched with a link instead of a license key.
ALTER TABLE chapters
    ADD COLUMN free_token CHAR(24) CHARACTER SET ascii DEFAULT NULL,
    ADD COLUMN free_button_label VARCHAR(60) DEFAULT NULL,
    ADD COLUMN free_button_url VARCHAR(2000) DEFAULT NULL,
    ADD UNIQUE INDEX chapters_free_token (free_token);
