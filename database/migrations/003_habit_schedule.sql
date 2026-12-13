USE habitday;

ALTER TABLE habits
  ADD COLUMN schedule_mask TINYINT UNSIGNED NOT NULL DEFAULT 127
  AFTER reminder_time;
