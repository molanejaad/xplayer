-- Mini course: video length per lesson (for the 60-minute cap) and the full course outline shown under the mini course.
ALTER TABLE lessons ADD COLUMN duration_seconds INT UNSIGNED DEFAULT NULL;
ALTER TABLE chapters ADD COLUMN free_outline MEDIUMTEXT DEFAULT NULL;
