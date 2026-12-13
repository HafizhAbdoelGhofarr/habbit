<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../db.php';

setCorsHeaders();
handlePreflight();

$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int) $_GET['id'] : null;

// GET /api/habits atau GET /api/habits?id=1
if ($method === 'GET') {
    $db = getDB();
    if ($id) {
        $stmt = $db->prepare('SELECT * FROM habits WHERE id = ? AND is_active = 1');
        $stmt->execute([$id]);
        $habit = $stmt->fetch();
        if (!$habit) respondError('Kebiasaan tidak ditemukan.', 404);
        respond($habit);
    }
    $stmt = $db->query('SELECT * FROM habits WHERE is_active = 1 ORDER BY sort_order ASC, id ASC');
    respond($stmt->fetchAll());
}

// POST /api/habits — tambah kebiasaan
if ($method === 'POST') {
    $body = getBody();
    $name     = trim($body['name'] ?? '');
    $category = trim($body['category'] ?? 'Lainnya');
    $time     = trim($body['time'] ?? '');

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
        'INSERT INTO habits (name, category, reminder_time, sort_order) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$name, $category, $validTime, $nextOrder]);
    $newId = (int) $db->lastInsertId();

    $stmt = $db->prepare('SELECT * FROM habits WHERE id = ?');
    $stmt->execute([$newId]);
    respond($stmt->fetch(), 201);
}

// PUT /api/habits?id=1 — update kebiasaan
if ($method === 'PUT') {
    if (!$id) respondError('ID kebiasaan diperlukan.');
    $body = getBody();
    $name     = isset($body['name']) ? trim($body['name']) : null;
    $category = isset($body['category']) ? trim($body['category']) : null;
    $time     = isset($body['time']) ? trim($body['time']) : null;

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

    $stmt = $db->prepare(
        'UPDATE habits SET name = ?, category = ?, reminder_time = ? WHERE id = ?'
    );
    $stmt->execute([$newName, $newCategory, $newTime, $id]);

    $stmt = $db->prepare('SELECT * FROM habits WHERE id = ?');
    $stmt->execute([$id]);
    respond($stmt->fetch());
}

// DELETE /api/habits?id=1 — soft delete
if ($method === 'DELETE') {
    if (!$id) respondError('ID kebiasaan diperlukan.');
    $db = getDB();
    $stmt = $db->prepare('UPDATE habits SET is_active = 0 WHERE id = ? AND is_active = 1');
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) respondError('Kebiasaan tidak ditemukan.', 404);
    respond(['message' => 'Kebiasaan berhasil dihapus.']);
}

respondError('Method tidak diizinkan.', 405);
