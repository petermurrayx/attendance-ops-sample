<?php
require __DIR__ . '/../config.php';
$pdo = db();

$clientId = isset($_GET['client_id']) && ctype_digit($_GET['client_id']) ? (int)$_GET['client_id'] : null;

// Accept start/end (YYYY-MM-DD). If missing, default to the current month.
$start = $_GET['start'] ?? null;
$end   = $_GET['end'] ?? null;

if (!$start || !$end) {
  $y = isset($_GET['y']) && ctype_digit($_GET['y']) ? (int)$_GET['y'] : (int)date('Y');
  $m = isset($_GET['m']) && ctype_digit($_GET['m']) ? (int)$_GET['m'] : (int)date('n');
  $first = sprintf('%04d-%02d-01', $y, $m);
  $last  = date('Y-m-d', strtotime("$first +".(date('t', strtotime($first))-1)." days"));
  $start = $start ?: $first;
  $end   = $end   ?: $last;
}

$params = [':start'=>$start, ':end'=>$end];
$whereClient = '';
if ($clientId) { $whereClient = ' AND u.client_id = :cid'; $params[':cid'] = $clientId; }

// Sum only rows with both in/out
$sql = "
SELECT
  u.id AS user_id,
  u.username,
  c.name AS client_name,
  SUM(TIMESTAMPDIFF(MINUTE, a.check_in, a.check_out)) AS total_minutes,
  COUNT(*) AS days_count
FROM attendance a
JOIN users u ON a.user_id = u.id
LEFT JOIN clients c ON u.client_id = c.id
WHERE a.check_date BETWEEN :start AND :end
  AND a.check_in IS NOT NULL
  AND a.check_out IS NOT NULL
$whereClient
GROUP BY u.id, u.username, c.name
ORDER BY c.name, u.username
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

header('Content-Type: text/csv; charset=UTF-8');
$fname = "attendance_" . $start . "_to_" . $end . ".csv";
header('Content-Disposition: attachment; filename="'.$fname.'"');

// UTF-8 BOM for Excel
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');
fputcsv($out, ['ユーザー名','クライアント名','合計時間(分)','合計時間(時:分)','稼働日数','期間開始','期間終了']);

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
  $mins = (int)($row['total_minutes'] ?? 0);
  $hh = floor($mins / 60);
  $mm = $mins % 60;
  fputcsv($out, [
    $row['username'],
    $row['client_name'],
    $mins,
    sprintf('%d:%02d', $hh, $mm),
    (int)$row['days_count'],
    $start,
    $end
  ]);
}
fclose($out);
