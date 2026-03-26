<?php
require __DIR__ . '/api_auth.php';
header('Content-Type: application/json; charset=utf-8');

// Authenticate and get client_id
$auth = require_api_auth();
$clientId = $auth['client_id'];

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

// Only allow GET
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'method_not_allowed']);
    exit;
}

$pdo = db();

// Get query parameters
$nfcId = $_GET['nfc_id'] ?? null;
$year = $_GET['year'] ?? date('Y');
$month = $_GET['month'] ?? date('m');

// Validate required parameters
if (!$nfcId) {
    http_response_code(400);
    echo json_encode(['error' => 'nfc_id is required'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Validate year and month
if (!ctype_digit($year) || !ctype_digit($month)) {
    http_response_code(400);
    echo json_encode(['error' => 'year and month must be numeric'], JSON_UNESCAPED_UNICODE);
    exit;
}

$year = (int)$year;
$month = (int)$month;

if ($month < 1 || $month > 12) {
    http_response_code(400);
    echo json_encode(['error' => 'month must be between 1 and 12'], JSON_UNESCAPED_UNICODE);
    exit;
}

// 1. Look up user by NFC ID
$userStmt = $pdo->prepare("SELECT id, username, email, client_id FROM users WHERE nfc_id = :nfc LIMIT 1");
$userStmt->execute([':nfc' => $nfcId]);
$user = $userStmt->fetch();

if (!$user) {
    http_response_code(404);
    echo json_encode(['error' => 'user_not_found'], JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = (int)$user['id'];
$userClientId = $user['client_id'] ? (int)$user['client_id'] : null;

// 2. Verify user belongs to the authenticated client (multi-tenant security)
// Exception: Admin users (null client_id) can be viewed by any authenticated client (optional - adjust as needed)
if ($userClientId !== null && $userClientId !== $clientId) {
    http_response_code(403);
    echo json_encode([
        'error' => 'forbidden',
        'message' => 'User does not belong to your client'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 3. Calculate date range for the month
$monthStr = str_pad($month, 2, '0', STR_PAD_LEFT);
$startDate = "{$year}-{$monthStr}-01";
$endDate = date('Y-m-t', strtotime($startDate)); // Last day of the month

// 4. Fetch attendance records for the month
$attendanceStmt = $pdo->prepare(
    "SELECT id, check_date, check_in, check_out, check_method
     FROM attendance
     WHERE user_id = :uid
     AND check_date >= :start
     AND check_date <= :end
     ORDER BY check_date ASC"
);
$attendanceStmt->execute([
    ':uid' => $userId,
    ':start' => $startDate,
    ':end' => $endDate
]);

$records = [];
while ($row = $attendanceStmt->fetch()) {
    $checkIn = $row['check_in'] ? date('H:i:s', strtotime($row['check_in'])) : null;
    $checkOut = $row['check_out'] ? date('H:i:s', strtotime($row['check_out'])) : null;

    // Calculate hours worked if both check_in and check_out exist
    $hoursWorked = null;
    if ($checkIn && $checkOut) {
        $inTime = strtotime($row['check_in']);
        $outTime = strtotime($row['check_out']);
        $hoursWorked = round(($outTime - $inTime) / 3600, 2); // Convert seconds to hours
    }

    $records[] = [
        'id' => (int)$row['id'],
        'date' => $row['check_date'],
        'check_in' => $checkIn,
        'check_out' => $checkOut,
        'hours_worked' => $hoursWorked,
        'method' => $row['check_method'] ?? 'nfc_tap'
    ];
}

// 5. Calculate summary statistics
$totalDays = count($records);
$totalHours = 0;
$completedDays = 0;

foreach ($records as $record) {
    if ($record['hours_worked'] !== null) {
        $totalHours += $record['hours_worked'];
        $completedDays++;
    }
}

// 6. Return response
echo json_encode([
    'user' => [
        'id' => $userId,
        'username' => $user['username'],
        'email' => $user['email'],
        'nfc_id' => $nfcId
    ],
    'month' => "{$year}-{$monthStr}",
    'summary' => [
        'total_days' => $totalDays,
        'completed_days' => $completedDays,
        'total_hours' => round($totalHours, 2),
        'average_hours_per_day' => $completedDays > 0 ? round($totalHours / $completedDays, 2) : 0
    ],
    'records' => $records
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
