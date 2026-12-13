<?php
/**
 * Habitday — Setup & Diagnostik
 * Akses: http://localhost/habbit/setup.php
 * Hapus file ini setelah berhasil!
 */

$host   = 'localhost';
$user   = 'root';
$pass   = '';
$dbName = 'habitday';

$log = [];

function ok(string $msg): string { return "✅ $msg"; }
function fail(string $msg): string { return "❌ $msg"; }
function warn(string $msg): string { return "⚠️  $msg"; }

// 1. Test koneksi MySQL
try {
    $pdo = new PDO("mysql:host={$host};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
    $log[] = ok("Koneksi MySQL berhasil (host: {$host}, user: {$user})");
} catch (PDOException $e) {
    $log[] = fail("Koneksi MySQL GAGAL: " . $e->getMessage());
    showLog($log);
    exit;
}

// 2. Jalankan migration
$sqlFiles = [
    __DIR__ . '/database/migrations/001_initial_schema.sql',
    __DIR__ . '/database/migrations/002_seed_habits.sql',
    __DIR__ . '/database/migrations/003_habit_schedule.sql',
    __DIR__ . '/database/migrations/004_habit_skips.sql',
    __DIR__ . '/database/migrations/005_recurring_habit_skips.sql',
];

foreach ($sqlFiles as $file) {
    if (!file_exists($file)) {
        $log[] = fail("File tidak ditemukan: " . basename($file));
        continue;
    }
    try {
        if (basename($file) === '003_habit_schedule.sql') {
            $column = $pdo->query("SHOW COLUMNS FROM {$dbName}.habits LIKE 'schedule_mask'")->fetch();
            if ($column) {
                $log[] = ok("Migrasi sudah diterapkan: " . basename($file));
                continue;
            }
        }
        if (basename($file) === '005_recurring_habit_skips.sql') {
            $column = $pdo->query("SHOW COLUMNS FROM {$dbName}.habit_skips LIKE 'weekday'")->fetch();
            if ($column) {
                $log[] = ok("Migrasi sudah diterapkan: " . basename($file));
                continue;
            }
        }
        $sql = file_get_contents($file);
        $statements = array_filter(array_map('trim', explode(';', $sql)));
        foreach ($statements as $stmt) {
            if ($stmt) $pdo->exec($stmt);
        }
        $log[] = ok("Migrasi berhasil: " . basename($file));
    } catch (PDOException $e) {
        $log[] = fail("Migrasi gagal (" . basename($file) . "): " . $e->getMessage());
    }
}

// 3. Verifikasi tabel dan data
try {
    $pdo->exec("USE {$dbName}");
    $count = $pdo->query('SELECT COUNT(*) FROM habits')->fetchColumn();
    $log[] = ok("Tabel habits OK — {$count} baris ditemukan");
} catch (PDOException $e) {
    $log[] = fail("Verifikasi tabel gagal: " . $e->getMessage());
}

// 4. Cek mod_rewrite
$log[] = function_exists('apache_get_modules') && in_array('mod_rewrite', apache_get_modules())
    ? ok("mod_rewrite aktif")
    : warn("mod_rewrite tidak terdeteksi (normal jika pakai Nginx atau PHP built-in server)");

// 5. Cek PHP version
$phpVer = PHP_VERSION;
$log[] = version_compare($phpVer, '8.0', '>=')
    ? ok("PHP {$phpVer}")
    : fail("PHP {$phpVer} — butuh minimal PHP 8.0");

// 6. Test API endpoint
$apiUrl = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST']
    . rtrim(dirname($_SERVER['PHP_SELF']), '/') . '/api/ping';
$ctx = stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => true]]);
$resp = @file_get_contents($apiUrl, false, $ctx);
if ($resp !== false) {
    $json = json_decode($resp, true);
    if (isset($json['status']) && $json['status'] === 'ok') {
        $log[] = ok("API ping OK — {$apiUrl}");
    } else {
        $log[] = warn("API ping menjawab tapi respons tidak sesuai: " . htmlspecialchars($resp));
    }
} else {
    $log[] = warn("Tidak bisa test API secara internal — coba buka manual: <a href='{$apiUrl}'>{$apiUrl}</a>");
}

showLog($log);

function showLog(array $lines): void {
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">
    <title>Habitday Setup</title>
    <style>
      body { font-family: monospace; padding: 2rem; background: #f5f5f5; }
      pre  { background: #fff; border: 1px solid #ddd; padding: 1.5rem; border-radius: 8px; line-height: 2; font-size: 14px; }
      h1   { font-family: sans-serif; }
    </style></head><body>';
    echo '<h1>🔧 Habitday Setup</h1><pre>';
    echo implode("\n", $lines);
    echo "\n\n⚠️  HAPUS file <strong>setup.php</strong> ini setelah setup selesai!";
    echo '</pre></body></html>';
}
