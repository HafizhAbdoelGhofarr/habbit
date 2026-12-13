<?php
$url = 'http://localhost/habbit/api/habits';
$data = json_encode(['name' => 'Test Curl Habit', 'category' => 'Kesehatan', 'time' => '09:00']);

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Accept: application/json']);
$res  = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "STATUS: $code\n";
echo "BODY: $res\n";

// Also test GET
$ch2 = curl_init($url);
curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
$res2  = curl_exec($ch2);
$code2 = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
curl_close($ch2);
echo "\nGET STATUS: $code2\n";
$habits = json_decode($res2, true);
echo "TOTAL HABITS: " . count($habits) . "\n";
