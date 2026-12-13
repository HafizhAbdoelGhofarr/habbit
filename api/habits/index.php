<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../db.php';

setCorsHeaders();
handlePreflight();

$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int) $_GET['id'] : null;

function scheduleMaskFromDays(mixed $days): int {
    if (!is_array($days) || $days === []) {
        respondError('Pilih setidaknya satu hari.');
    }

    $mask = 0;
    foreach ($days as $day) {
        if (!is_int($day) || $day < 1 || $day > 7) {
            respondError('Jadwal hari tidak valid.');
        }
        $mask |= 1 << ($day - 1);
    }

    return $mask;
}

function isValidDateString(mixed $date): bool {
    if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    [$year, $month, $day] = array_map('intval', explode('-', $date));
    return checkdate($month, $day, $year);
}

function formatHabit(array $habit): array {
    $mask = (int) $habit['schedule_mask'];
    unset($habit['schedule_mask']);
    $habit['days'] = [];

    for ($day = 1; $day <= 7; $day++) {
        if (($mask & (1 << ($day - 1))) !== 0) {
            $habit['days'][] = $day;
        }
    }

    return $habit;
}

// GET /api/habits atau GET /api/habits?id=1
if ($method === 'GET') {
    $db = getDB();
    if ($id) {
        $stmt = $db->prepare('SELECT * FROM habits WHERE id = ? AND is_active = 1');
        $stmt->execute([$id]);
        $habit = $stmt->fetch();
        if (!$habit) respondError('Kebiasaan tidak ditemukan.', 404);
        respond(formatHabit($habit));
    }
    $stmt = $db->query('SELECT * FROM habits WHERE is_active = 1 ORDER BY sort_order ASC, id ASC');
    respond(array_map('formatHabit', $stmt->fetchAll()));
}

// POST /api/habits — tambah kebiasaan
if ($method === 'POST') {
    $body = getBody();
    $name     = trim($body['name'] ?? '');
    $category = trim($body['category'] ?? 'Lainnya');
    $time     = trim($body['time'] ?? '');
    $scheduleMask = scheduleMaskFromDays($body['days'] ?? range(1, 7));

    if ($name === '') respondError('Nama kebiasaan wajib diisi.');
    if (mb_strlen($name) > 60) respondError('Nama kebiasaan maksimal 60 karakter.');

    $allowed = ['Kesehatan', 'Belajar', 'Kebugaran', 'Mindfulness', 'Lainnya'];
    if (!in_array($category, $allowed, true)) $category = 'Lainnya';

    // Validasi format waktu HH:MM
    $validTime = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time : null;

    $db = getDB();
    // Ambil sort_order berikutnya terlebih dahulu (hindari subquery pada tabel yang sama)
    $maxStmt = $db->query('SELECT COALESCE(MAX(sort_order), 0) + 1 AS next_order FROM habits');
    $nextOrder = (int) $maxStmt->fetchColumn();

    $stmt = $db->prepare(
        'INSERT INTO habits (name, category, reminder_time, schedule_mask, sort_order) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$name, $category, $validTime, $scheduleMask, $nextOrder]);
    $newId = (int) $db->lastInsertId();

    $stmt = $db->prepare('SELECT * FROM habits WHERE id = ?');
    $stmt->execute([$newId]);
    respond(formatHabit($stmt->fetch()), 201);
}

// PUT /api/habits?id=1 — update kebiasaan
if ($method === 'PUT') {
    if (!$id) respondError('ID kebiasaan diperlukan.');
    $body = getBody();
    $name     = isset($body['name']) ? trim($body['name']) : null;
    $category = isset($body['category']) ? trim($body['category']) : null;
    $time     = isset($body['time']) ? trim($body['time']) : null;
    $scheduleMask = array_key_exists('days', $body)
        ? scheduleMaskFromDays($body['days'])
        : null;

    $db = getDB();
    $stmt = $db->prepare('SELECT * FROM habits WHERE id = ? AND is_active = 1');
    $stmt->execute([$id]);
    $habit = $stmt->fetch();
    if (!$habit) respondError('Kebiasaan tidak ditemukan.', 404);

    $newName     = $name !== null ? $name : $habit['name'];
    $newCategory = $category !== null ? $category : $habit['category'];

    if ($newName === '') respondError('Nama kebiasaan wajib diisi.');
    if (mb_strlen($newName) > 60) respondError('Nama kebiasaan maksimal 60 karakter.');

    $allowed = ['Kesehatan', 'Belajar', 'Kebugaran', 'Mindfulness', 'Lainnya'];
    if (!in_array($newCategory, $allowed, true)) $newCategory = 'Lainnya';

    $newTime = null;
    if ($time !== null) {
        $newTime = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time : null;
    } else {
        $newTime = $habit['reminder_time'];
    }
    $newScheduleMask = $scheduleMask ?? (int) $habit['schedule_mask'];

    $stmt = $db->prepare(
        'UPDATE habits SET name = ?, category = ?, reminder_time = ?, schedule_mask = ? WHERE id = ?'
    );
    $stmt->execute([$newName, $newCategory, $newTime, $newScheduleMask, $id]);

    $stmt = $db->prepare('SELECT * FROM habits WHERE id = ?');
    $stmt->execute([$id]);
    respond(formatHabit($stmt->fetch()));
}

// DELETE /api/habits?id=1 — soft delete
if ($method === 'DELETE') {
    if (!$id) respondError('ID kebiasaan diperlukan.');
    $db = getDB();

    if (isset($_GET['weekday'])) {
        $weekday = filter_var($_GET['weekday'], FILTER_VALIDATE_INT);
        if ($weekday === false || $weekday < 1 || $weekday > 7) {
            respondError('Hari tidak valid.');
        }
        $date = $_GET['date'] ?? date('Y-m-d');
        if (!isValidDateString($date)) respondError('Format tanggal tidak valid.');

        $stmt = $db->prepare('SELECT schedule_mask FROM habits WHERE id = ? AND is_active = 1');
        $stmt->execute([$id]);
        $habit = $stmt->fetch();
        if (!$habit) respondError('Kebiasaan tidak ditemukan.', 404);

        $scheduleMask = (int) $habit['schedule_mask'];
        $weekdayMask = 1 << ($weekday - 1);
        if (($scheduleMask & $weekdayMask) === 0) {
            respondError('Kebiasaan tidak dijadwalkan pada hari tersebut.', 409);
        }

        $stmt = $db->prepare('SELECT weekday FROM habit_skips WHERE habit_id = ? AND starts_on <= ?');
        $stmt->execute([$id, $date]);
        $remainingMask = $scheduleMask;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $skippedWeekday) {
            $remainingMask &= ~(1 << ((int) $skippedWeekday - 1));
        }
        $remainingMask &= ~$weekdayMask;

        if ($remainingMask === 0) {
            $stmt = $db->prepare('UPDATE habits SET is_active = 0 WHERE id = ?');
            $stmt->execute([$id]);
            respond(['deleted' => true, 'days' => []]);
        }

        $db->beginTransaction();
        $stmt = $db->prepare(
            'INSERT INTO habit_skips (habit_id, weekday, starts_on) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE starts_on = LEAST(starts_on, VALUES(starts_on))'
        );
        $stmt->execute([$id, $weekday, $date]);
        $stmt = $db->prepare(
            'DELETE FROM habit_completions
             WHERE habit_id = ? AND completed_on >= ? AND WEEKDAY(completed_on) = ?'
        );
        $stmt->execute([$id, $date, $weekday - 1]);
        $db->commit();
        respond(['deleted' => false]);
    }

    $stmt = $db->prepare('UPDATE habits SET is_active = 0 WHERE id = ? AND is_active = 1');
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) respondError('Kebiasaan tidak ditemukan.', 404);
    respond(['message' => 'Kebiasaan berhasil dihapus.']);
}

respondError('Method tidak diizinkan.', 405);
