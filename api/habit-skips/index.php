<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../db.php';

setCorsHeaders();
handlePreflight();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    respondError('Method tidak diizinkan.', 405);
}

$date = $_GET['date'] ?? null;
if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    respondError('Format tanggal tidak valid.');
}

[$year, $month, $day] = array_map('intval', explode('-', $date));
if (!checkdate($month, $day, $year)) {
    respondError('Format tanggal tidak valid.');
}

$db = getDB();
$stmt = $db->prepare(
    'SELECT hs.habit_id
     FROM habit_skips hs
     JOIN habits h ON h.id = hs.habit_id
     WHERE hs.weekday = WEEKDAY(?) + 1 AND hs.starts_on <= ? AND h.is_active = 1'
);
$stmt->execute([$date, $date]);
respond(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
