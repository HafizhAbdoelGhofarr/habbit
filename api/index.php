<?php
declare(strict_types=1);

/**
 * Habitday API — Entry point utama
 * Routing sederhana berdasarkan PATH_INFO.
 *
 * Endpoint:
 *   GET/POST        /api/habits
 *   GET/PUT/DELETE  /api/habits?id=X
 *   GET/POST        /api/completions
 *   DELETE          /api/completions?habit_id=X&date=YYYY-MM-DD
 *   GET             /api/habit-skips?date=YYYY-MM-DD
 *   GET             /api/ping
 */

require_once __DIR__ . '/helpers.php';

setCorsHeaders();
handlePreflight();

// Ambil path dari REQUEST_URI, buang query string
$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

// Normalisasi: cari posisi "/api/" lalu ambil segment setelahnya
// Misal: /habbit/api/habits -> habits
$apiPos = strpos($requestUri, '/api/');
if ($apiPos !== false) {
    $after = substr($requestUri, $apiPos + strlen('/api/'));
} elseif (substr($requestUri, -4) === '/api') {
    $after = '';
} else {
    // Fallback: ambil dari PATH_INFO jika ada
    $after = ltrim($_SERVER['PATH_INFO'] ?? '', '/');
}

$segments = $after !== '' ? explode('/', trim($after, '/')) : [];
$resource = $segments[0] ?? '';

match ($resource) {
    'habits'      => require __DIR__ . '/habits/index.php',
    'completions' => require __DIR__ . '/completions/index.php',
    'habit-skips' => require __DIR__ . '/habit-skips/index.php',
    'ping'        => respond(['status' => 'ok', 'time' => date(DATE_ATOM)]),
    default       => respondError('Endpoint tidak ditemukan.', 404),
};
