<?php
// Jesus is Lord
error_reporting(E_ALL);
ini_set('display_errors', '1');
?>
<!doctype html>
<html lang="ja">
<head>
  <meta charset="utf-8">
  <title>Attendance Operations Sample</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="p-4">
  <div class="container">
    <h1 class="mb-4">📋 Attendance Operations Sample</h1>

    <p class="text-muted">開発用インデックスページ。各機能ページへのリンク一覧です。</p>

    <ul class="list-group">
      <li class="list-group-item">
        <a href="clients_ui.php">クライアント管理</a>
      </li>
      <li class="list-group-item">
        <a href="users_ui.php">ユーザー管理</a>
      </li>
      <li class="list-group-item">
        <a href="attendance_ui.php">出退勤管理</a>
      </li>
      <li class="list-group-item">
        <a href="nfc_android.php">Android NFC 読み取り (チェックイン/アウト)</a>
      </li>
      <li class="list-group-item">
        <a href="nfc_write.php">Android NFC 書き込み (ユーザーデータ)</a>
      </li>
      <li class="list-group-item">
        <a href="attendance_api.php">API: 出退勤記録 (JSON応答)</a>
      </li>
    </ul>

    <hr class="my-4">

    <h2>テストフォーム (POST)</h2>
    <form method="post" class="d-flex gap-2">
      <input name="card_id" class="form-control" placeholder="card_id">
      <button type="submit" class="btn btn-primary">送信</button>
    </form>

    <?php if ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
      <div class="alert alert-info mt-3">
        Received card_id: <?= htmlspecialchars($_POST['card_id'] ?? '(none)', ENT_QUOTES, 'UTF-8') ?>
      </div>
    <?php endif; ?>
  </div>
</body>
</html>
