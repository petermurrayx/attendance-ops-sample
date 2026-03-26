<?php

require __DIR__ . '/../config.php';

$pdo = db();



$user_id = (int)($_POST['user_id'] ?? 0);

$date = $_POST['date'] ?? null;

$in = $_POST['check_in'] ?? null;

$out = $_POST['check_out'] ?? null;



if (!$user_id || !$date) {

http_response_code(400);

exit("Invalid input");

}



$checkIn = $in ? $date . ' ' . $in : null;

$checkOut = $out ? $date . ' ' . $out : null;



// Upsert attendance row

$sql = "INSERT INTO attendance (user_id, check_date, check_in, check_out)

VALUES (:u, :d, :in, :out)

ON DUPLICATE KEY UPDATE

check_in = VALUES(check_in),

check_out = VALUES(check_out)";

$stmt = $pdo->prepare($sql);

$stmt->execute([

':u' => $user_id,

':d' => $date,

':in'=> $checkIn,

':out'=> $checkOut

]);



echo "✅ 保存しました";