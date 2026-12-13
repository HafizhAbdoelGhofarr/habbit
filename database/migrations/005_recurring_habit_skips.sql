USE habitday;

ALTER TABLE habit_skips
  ADD COLUMN weekday TINYINT UNSIGNED NULL AFTER habit_id,
  ADD COLUMN starts_on DATE NULL AFTER weekday;

UPDATE habit_skips
SET weekday = WEEKDAY(skipped_on) + 1,
    starts_on = skipped_on;

DELETE later
FROM habit_skips later
JOIN habit_skips earlier
  ON earlier.habit_id = later.habit_id
 AND earlier.weekday = later.weekday
 AND earlier.starts_on < later.starts_on;

ALTER TABLE habit_skips
  DROP PRIMARY KEY,
  DROP INDEX idx_habit_skips_date,
  DROP COLUMN skipped_on,
  MODIFY weekday TINYINT UNSIGNED NOT NULL,
  MODIFY starts_on DATE NOT NULL,
  ADD PRIMARY KEY (habit_id, weekday),
  ADD KEY idx_habit_skips_weekday_date (weekday, starts_on);
