-- Seed data awal untuk Habitday
-- Jalankan setelah 001_initial_schema.sql

USE habitday;

INSERT INTO habits (name, category, reminder_time, sort_order) VALUES
  ('Meditasi pagi',               'Mindfulness', '07:00:00', 1),
  ('Minum air putih',             'Kesehatan',   NULL,       2),
  ('Membaca 20 halaman',          'Belajar',     '18:00:00', 3),
  ('Jalan kaki sore',             'Kebugaran',   '19:30:00', 4),
  ('Jauhkan ponsel sebelum tidur','Mindfulness', '22:00:00', 5);
