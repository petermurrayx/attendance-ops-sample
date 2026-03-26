<?php
require __DIR__ . '/../config.php';
$pdo = db();

$id = $_POST['id'] ?? '';
if (!ctype_digit($id)) {
    exit('Invalid ID');
}

$stmt = $pdo->prepare("DELETE FROM clients WHERE id = ?");
try {
    $stmt->execute([$id]);
    echo "クライアント(ID: $id) を削除しました。";
} catch (Exception $e) {
    echo "削除に失敗しました: " . $e->getMessage();
}
