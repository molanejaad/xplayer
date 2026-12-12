-- Support text per course, shown to buyers in the players (separate from the locked-lessons message in `contact`).
ALTER TABLE courses ADD COLUMN support VARCHAR(2000) NOT NULL DEFAULT '' AFTER contact;
