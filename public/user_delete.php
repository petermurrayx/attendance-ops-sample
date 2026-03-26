<?php
require __DIR__ . '/client_auth.php';
require_any_login();

$pdo = db();

$id = $_POST['id'] ?? '';
if (!ctype_digit($id)) {
    http_response_code(400);
    exit('❌ Invalid user ID');
}

// If client is logged in, ensure user belongs to their company
$sql = "DELETE FROM users WHERE id = ?";
$params = [(int)$id];

if (is_client()) {
    // Client can only delete their own users
    $clientId = (int)current_client()['id'];
    $sql = "DELETE FROM users WHERE id = ? AND client_id = ?";
    $params = [(int)$id, $clientId];
}

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    if ($stmt->rowCount() === 0) {
        http_response_code(404);
        exit('❌ ユーザーが見つからないか、削除権限がありません');
    }

    echo "✅ ユーザーを削除しました";
} catch (PDOException $e) {
    // Check for foreign key constraint (attendance records exist)
    if (str_contains($e->getMessage(), 'foreign key constraint')) {
        http_response_code(409);
        exit('❌ このユーザーには出退勤記録が存在するため削除できません');
    }

    http_response_code(500);
    exit('❌ 削除に失敗しました: ' . $e->getMessage());
}
