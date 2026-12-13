USE habitday;

CREATE TABLE IF NOT EXISTS habit_skips (
  habit_id BIGINT UNSIGNED NOT NULL,
  skipped_on DATE NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (habit_id, skipped_on),
  KEY idx_habit_skips_date (skipped_on),
  CONSTRAINT fk_habit_skips_habit
    FOREIGN KEY (habit_id) REFERENCES habits (id)
    ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
