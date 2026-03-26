<?php

require __DIR__ . '/../config.php';
require __DIR__ . '/client_auth.php';
require_any_login();

$pdo = db();

$usersCsv = trim($_POST['users'] ?? '');
$start = trim($_POST['start'] ?? '');
$end = trim($_POST['end'] ?? '');
$checkIn = trim($_POST['check_in'] ?? '');
$checkOut = trim($_POST['check_out'] ?? '');
$skipDaysCsv = trim($_POST['skip_days'] ?? '');

if ($usersCsv === '' || $start === '' || $end === '') {
  http_response_code(400);
  exit('Invalid input');
}

if ($checkIn === '' && $checkOut === '') {
  http_response_code(400);
  exit('Check in/out required');
}

$startDate = DateTimeImmutable::createFromFormat('Y-m-d', $start);
$endDate = DateTimeImmutable::createFromFormat('Y-m-d', $end);
if (!$startDate || !$endDate) {
  http_response_code(400);
  exit('Invalid date');
}

if ($startDate > $endDate) {
  http_response_code(400);
  exit('Invalid range');
}

$userIds = array_values(array_filter(array_map('trim', explode(',', $usersCsv)), 'ctype_digit'));
if (!$userIds) {
  http_response_code(400);
  exit('No users');
}

$skipDays = array_values(array_filter(array_map('trim', explode(',', $skipDaysCsv)), function ($d) {
  return $d !== '' && ctype_digit($d) && (int)$d >= 0 && (int)$d <= 6;
}));
$skipDays = array_map('intval', $skipDays);

if (is_client()) {
  $clientId = (int) current_client()['id'];
  $placeholders = implode(',', array_fill(0, count($userIds), '?'));
  $stmt = $pdo->prepare("SELECT id FROM users WHERE client_id = ? AND id IN ($placeholders)");
  $stmt->execute(array_merge([$clientId], $userIds));
  $userIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

if (!$userIds) {
  http_response_code(403);
  exit('Forbidden');
}

$sql = "INSERT INTO attendance (user_id, check_date, check_in, check_out)
        VALUES (:u, :d, :in, :out)
        ON DUPLICATE KEY UPDATE
        check_in = VALUES(check_in),
        check_out = VALUES(check_out)";
$stmt = $pdo->prepare($sql);

$pdo->beginTransaction();
try {
  for ($date = $startDate; $date <= $endDate; $date = $date->modify('+1 day')) {
    if ($skipDays) {
      $weekday = (int) $date->format('w');
      if (in_array($weekday, $skipDays, true)) {
        continue;
      }
    }
    $dateStr = $date->format('Y-m-d');
    $checkInTs = $checkIn !== '' ? $dateStr . ' ' . $checkIn : null;
    $checkOutTs = $checkOut !== '' ? $dateStr . ' ' . $checkOut : null;
    foreach ($userIds as $userId) {
      $stmt->execute([
        ':u' => (int) $userId,
        ':d' => $dateStr,
        ':in' => $checkInTs,
        ':out' => $checkOutTs
      ]);
    }
  }
  $pdo->commit();
} catch (Throwable $e) {
  $pdo->rollBack();
  http_response_code(500);
  exit('Bulk update failed');
}

echo "✅ 一括更新しました";
