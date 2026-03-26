<?php
require __DIR__ . '/client_auth.php';
require_client_login();

$pdo = db();
$error = '';
$success = '';
$client = current_client();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'];
    $password_confirm = $_POST['password_confirm'];

    if ($password === $password_confirm) {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $pdo->prepare("UPDATE clients SET password_hash = :p WHERE id = :id");
        $stmt->execute([':p' => $password_hash, ':id' => $client['id']]);

        $success = 'Password has been changed successfully.';
    } else {
        $error = 'Passwords do not match.';
    }
}

$title = 'Change Password';
$active = 'password_change';
ob_start();
?>

<h1 class="mb-3">Change Password</h1>

<div class="card">
  <div class="card-body">
    <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
    <form method="post">
      <div class="mb-3">
        <label class="form-label">New Password</label>
        <input type="password" class="form-control" name="password" required>
      </div>
      <div class="mb-3">
        <label class="form-label">Confirm New Password</label>
        <input type="password" class="form-control" name="password_confirm" required>
      </div>
      <button type="submit" class="btn btn-danger">Change Password</button>
    </form>
  </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/_layout.php';