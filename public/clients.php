<?php
require __DIR__ . '/../config.php';

$pdo = db();

// Clients
$clients = $pdo->query("SELECT id, client_code, name, contact, usage_limit, created_at
                        FROM clients ORDER BY id DESC")->fetchAll();

// Users per client
$usersStmt = $pdo->prepare("SELECT id, username, email, nfc_id, updated_at
                            FROM users WHERE client_id = :cid ORDER BY id DESC");
?>
<!doctype html>
<html lang="ja"><meta charset="utf-8"><title>クライアント一覧</title>
<body>
<h1>クライアント一覧</h1>

<?php foreach ($clients as $c): ?>
  <section style="border:1px solid #ccc;padding:10px;margin:10px 0;">
    <h2>
      [<?= htmlspecialchars($c['client_code']) ?>]
      <?= htmlspecialchars($c['name']) ?>
      <small>（連絡先: <?= htmlspecialchars((string)$c['contact']) ?> / 使用制限: <?= htmlspecialchars($c['usage_limit']) ?>）</small>
    </h2>
    <div>登録日: <?= htmlspecialchars($c['created_at']) ?></div>

    <?php
      $usersStmt->execute([':cid' => $c['id']]);
      $users = $usersStmt->fetchAll();
    ?>

    <h3>管理ユーザー</h3>
    <?php if (!$users): ?>
      <p>ユーザーなし</p>
    <?php else: ?>
    <table border="1" cellpadding="6" cellspacing="0">
      <thead>
        <tr>
          <th>ID</th><th>ユーザー名</th><th>メールアドレス</th><th>NFC-ID</th><th>更新日</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($users as $u): ?>
        <tr>
          <td><?= (int)$u['id'] ?></td>
          <td><?= htmlspecialchars($u['username']) ?></td>
          <td><?= htmlspecialchars($u['email']) ?></td>
          <td><?= htmlspecialchars($u['nfc_id']) ?></td>
          <td><?= htmlspecialchars($u['updated_at']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>
<?php endforeach; ?>

</body></html>
