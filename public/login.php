<?php
require __DIR__ . '/../config.php';
session_start();
$pdo = db();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $email = trim($_POST['email'] ?? '');
  $pw    = $_POST['password'] ?? '';
  $st = $pdo->prepare("SELECT id,name,email,password_hash FROM admins WHERE email=:e LIMIT 1");
  $st->execute([':e'=>$email]);
  $adm = $st->fetch();

  if ($adm && password_verify($pw, $adm['password_hash'])) {
    $_SESSION['admin'] = ['id'=>$adm['id'],'name'=>$adm['name'],'email'=>$adm['email']];
    $next = $_GET['next'] ?? 'clients_ui.php';
    header("Location: ".$next); exit;
  } else {
    $error = 'メールまたはパスワードが正しくありません。';
  }
}
?>
<!doctype html><html lang="ja"><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<title>ログイン</title>
<body class="bg-light">
<div class="container py-5" style="max-width:420px">
  <div class="card shadow-sm"><div class="card-body">
    <h1 class="h4 mb-3">管理ログイン</h1>
    <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <form method="post">
      <div class="mb-3"><label class="form-label">メール</label>
        <input class="form-control" type="email" name="email" required autofocus></div>
      <div class="mb-3"><label class="form-label">パスワード</label>
        <input class="form-control" type="password" name="password" required></div>
      <button class="btn btn-primary w-100">ログイン</button>
    </form>
  </div></div>
</div>
</body></html>
