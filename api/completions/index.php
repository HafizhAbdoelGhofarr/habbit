<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../db.php';

setCorsHeaders();
handlePreflight();

$method = $_SERVER['REQUEST_METHOD'];

/**
 * GET /api/completions?date=YYYY-MM-DD
 * Ambil semua completion pada tanggal tertentu.
 */
if ($method === 'GET') {
    $date = $_GET['date'] ?? null;

    // Validasi format tanggal
    if ($date && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        respondError('Format tanggal tidak valid. Gunakan YYYY-MM-DD.');
    }

    $db = getDB();

    if ($date) {
        $stmt = $db->prepare(
            'SELECT hc.habit_id, hc.completed_on, hc.completed_at, h.name, h.category, h.reminder_time
             FROM habit_completions hc
             JOIN habits h ON h.id = hc.habit_id
             WHERE hc.completed_on = ? AND h.is_active = 1'
        );
        $stmt->execute([$date]);
        respond($stmt->fetchAll());
    }

    // Tanpa filter: ambil 7 hari terakhir
    $stmt = $db->query(
        'SELECT hc.habit_id, hc.completed_on, COUNT(*) as count
         FROM habit_completions hc
         JOIN habits h ON h.id = hc.habit_id
         WHERE hc.completed_on >= CURDATE() - INTERVAL 6 DAY AND h.is_active = 1
         GROUP BY hc.completed_on
         ORDER BY hc.completed_on ASC'
    );
    respond($stmt->fetchAll());
}

/**
 * POST /api/completions — tandai habit selesai
 * Body: { "habit_id": 1, "date": "YYYY-MM-DD" }
 */
if ($method === 'POST') {
    $body    = getBody();
    $habitId = isset($body['habit_id']) ? (int) $body['habit_id'] : null;
    $date    = $body['date'] ?? date('Y-m-d');

    if (!$habitId) respondError('habit_id wajib diisi.');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) respondError('Format tanggal tidak valid.');

    $db = getDB();

    // Pastikan habit aktif ada
    $stmt = $db->prepare('SELECT id FROM habits WHERE id = ? AND is_active = 1');
    $stmt->execute([$habitId]);
    if (!$stmt->fetch()) respondError('Kebiasaan tidak ditemukan.', 404);

    // INSERT IGNORE untuk hindari duplikat (idempoten)
    $stmt = $db->prepare(
        'INSERT IGNORE INTO habit_completions (habit_id, completed_on) VALUES (?, ?)'
    );
    $stmt->execute([$habitId, $date]);

    respond(['habit_id' => $habitId, 'completed_on' => $date, 'marked' => true], 201);
}

/**
 * DELETE /api/completions?habit_id=1&date=YYYY-MM-DD — batalkan completion
 */
if ($method === 'DELETE') {
    $habitId = isset($_GET['habit_id']) ? (int) $_GET['habit_id'] : null;
    $date    = $_GET['date'] ?? null;

    if (!$habitId) respondError('habit_id wajib diisi.');
    if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) respondError('Format tanggal tidak valid.');

    $db = getDB();
    $stmt = $db->prepare(
        'DELETE FROM habit_completions WHERE habit_id = ? AND completed_on = ?'
    );
    $stmt->execute([$habitId, $date]);

    if ($stmt->rowCount() === 0) respondError('Data completion tidak ditemukan.', 404);
    respond(['habit_id' => $habitId, 'completed_on' => $date, 'marked' => false]);
}

respondError('Method tidak diizinkan.', 405);
