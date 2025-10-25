<?php
require __DIR__ . '/../core.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
  http_response_code(405);
  header('Allow: GET');
  exit;
}

header('Content-Type: application/json; charset=utf-8');

$date = $_GET['date'] ?? '';
$tz   = new DateTimeZone('Asia/Tokyo');
$dt   = DateTime::createFromFormat('Y-m-d', $date, $tz);
if (!$dt || $dt->format('Y-m-d') !== $date) {
  http_response_code(400);
  echo json_encode([]);
  exit;
}

$allowedHours = range(10, 17);
$reserved = [];

if (config()['db']['enabled'] ?? false) {
  try {
    $pdo = pdo();
    $st = $pdo->prepare('SELECT slot_hour FROM reservations WHERE slot_date = ?');
    $st->execute([$date]);
    $reserved = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
  } catch (Throwable $e) {
    error_log('available api fallback: ' . $e->getMessage());
    $reserved = [];
  }
}

$now    = new DateTime('now', $tz);
$cutoff = (clone $now)->modify('+5 hours');

$available = [];
foreach ($allowedHours as $hour) {
  if (in_array($hour, $reserved, true)) continue;
  $slot = DateTime::createFromFormat('Y-m-d H', $date . ' ' . $hour, $tz);
  if ($slot < $cutoff) continue;
  $available[] = $hour;
}

echo json_encode($available);
