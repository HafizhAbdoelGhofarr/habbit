<?php
try {
    $pdo = new PDO('mysql:host=localhost;dbname=habitday;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
    echo "DB_OK\n";
    $count = $pdo->query('SELECT COUNT(*) FROM habits')->fetchColumn();
    echo "HABITS_COUNT:" . $count . "\n";
    $rows = $pdo->query('SELECT id, name FROM habits LIMIT 3')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) echo "ROW:" . $r['id'] . ":" . $r['name'] . "\n";
} catch (Exception $e) {
    echo "ERROR:" . $e->getMessage() . "\n";
}
