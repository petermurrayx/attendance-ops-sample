<?php
require __DIR__ . '/auth.php';
require_login();
$pdo = db();

// search
$q = trim($_GET['q'] ?? '');
$where = [];
$params = [];
if ($q !== '') {
  $where[] = '(name LIKE :kw OR client_code LIKE :kw OR contact LIKE :kw)';
  $params[':kw'] = "%{$q}%";
}

// --- UPDATED: Added login_email to the SELECT query ---
$sql = "SELECT id, client_code, name, contact, client_code AS serial, created_at, usage_limit, login_email
        FROM clients " . ($where ? "WHERE ".implode(' AND ', $where) : "") . "
        ORDER BY id DESC";
// -----------------------------------------------------

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$title = 'クライアント管理一覧';
$active = 'clients';
ob_start();
?>
<h1 class="mb-3">クライアント管理一覧</h1>

<div class="card">
  <div class="card-body">
    <form method="get" class="toolbar-stack mb-3" role="search">
      <input class="form-control" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="クライアント名、ID、連絡先">
      <button class="btn btn-info text-white" type="submit">検索</button>
      <button type="button" class="btn btn-outline-secondary" onclick="location.href='clients_ui.php'">クリア</button>
      <a href="#" class="btn btn-success ms-auto" id="btnNewClient">＋ 新規登録</a>
    </form>

    <div class="table-responsive">
      <table class="table table-bordered align-middle table-compact">
        <thead class="table-light">
          <tr>
            <th>ID</th>
            <th>クライアントID</th>
            <th>クライアント名</th>
            <th>連絡先</th>
            <th>シリアルコード</th>
            <th>登録日</th>
            <th>使用制限</th>
            <th>編集</th>
            <th>削除</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr
            data-id="<?= (int)$r['id'] ?>"
            data-code="<?= htmlspecialchars($r['client_code']) ?>"
            data-name="<?= htmlspecialchars($r['name']) ?>"
            data-contact="<?= htmlspecialchars((string)$r['contact']) ?>"
            data-usage="<?= htmlspecialchars($r['usage_limit']) ?>"
            data-login-email="<?= htmlspecialchars($r['login_email'] ?? '') ?>"
          >
            <td><?= (int)$r['id'] ?></td>
            <td class="truncate"><?= htmlspecialchars($r['client_code']) ?></td>
            <td class="truncate"><?= htmlspecialchars($r['name']) ?></td>
            <td class="truncate"><?= htmlspecialchars((string)$r['contact']) ?></td>
            <td class="truncate"><?= htmlspecialchars($r['serial']) ?></td>
            <td><?= htmlspecialchars($r['created_at']) ?></td>
            <td><?= htmlspecialchars($r['usage_limit']) ?></td>
            <td><a href="#" class="btn btn-primary btn-sm btn-edit-client">編集</a></td>
            <td><a href="#" class="btn btn-danger btn-sm btn-del-client" data-id="<?= (int)$r['id'] ?>">削除</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="text-muted">全<?= count($rows) ?>件</div>
  </div>
</div>

<div class="modal fade" id="clientModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form id="clientForm" class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">クライアント編集</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="id" id="client_id">

        <div class="mb-3">
          <label class="form-label">クライアントID</label>
          <div class="input-group">
            <input type="text" class="form-control" name="client_code" id="client_code" required>
            <button type="button" class="btn btn-outline-secondary" id="btn_gen_client_code">自動生成</button>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label">クライアント名</label>
          <input type="text" class="form-control" name="name" id="client_name" required>
        </div>

        <div class="mb-3">
          <label class="form-label">連絡先</label>
          <input type="text" class="form-control" name="contact" id="client_contact">
        </div>
        
        <div class="mb-3">
          <label class="form-label">ログイン用メール（任意）</label>
          <input type="email" class="form-control" name="login_email" id="client_login_email">
          <div class="form-text">クライアントがログインする際のメール。</div>
        </div>
        
        <div class="mb-3">
          <label class="form-label">パスワード（編集時に入力で更新）</label>
          <input type="password" class="form-control" name="password" id="client_password" autocomplete="new-password">
        </div>

        <div class="mb-3">
          <label class="form-label">使用制限</label>
          <select name="usage_limit" id="client_usage_limit" class="form-select">
            <option value="可能">可能</option>
            <option value="不可">不可</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">キャンセル</button>
        <button type="submit" class="btn btn-primary">保存</button>
      </div>
    </form>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
function reloadPage(){ location.href = location.href; }

const clientModal = new bootstrap.Modal(document.getElementById('clientModal'));
const modalTitle  = document.querySelector('#clientModal .modal-title');

function openClientModal(row){
  const form = document.getElementById('clientForm');
  if (row){
    modalTitle.textContent = 'クライアント編集';
    document.getElementById('client_id').value          = row.dataset.id;
    document.getElementById('client_code').value        = row.dataset.code;
    document.getElementById('client_name').value        = row.dataset.name;
    document.getElementById('client_contact').value     = row.dataset.contact;
    document.getElementById('client_usage_limit').value = row.dataset.usage;
    
    // --- UPDATED: Populate login_email, leave password empty ---
    document.getElementById('client_login_email').value = row.dataset.loginEmail || '';
    document.getElementById('client_password').value = ''; // Always leave password empty
    // -----------------------------------------------------------
    
  } else {
    modalTitle.textContent = '新規クライアント登録';
    form.reset();
    document.getElementById('client_id').value = '';
  }
  clientModal.show();
}

// Edit
document.querySelectorAll('.btn-edit-client').forEach(btn=>{
  btn.addEventListener('click', e=>{
    e.preventDefault();
    openClientModal(btn.closest('tr'));
  });
});

// New
document.getElementById('btnNewClient').addEventListener('click', e=>{
  e.preventDefault();
  openClientModal();
});

// Generate unique client_code
document.getElementById('btn_gen_client_code')?.addEventListener('click', async ()=>{
  try{
    const res = await fetch('client_code_generate.php');
    if(!res.ok) throw new Error('HTTP '+res.status);
    const data = await res.json();
    if(data.client_code){
      document.getElementById('client_code').value = data.client_code;
    }else{
      showNotification('生成に失敗しました。再試行してください。', 'error');
    }
  }catch(err){
    showNotification('通信エラー: '+ err.message, 'error');
  }
});

// Save
document.getElementById('clientForm').addEventListener('submit', async e=>{
  e.preventDefault();
  const formData = new FormData(e.target);
  try{
    const res  = await fetch('client_save.php', { method:'POST', body: formData });
    const text = await res.text();
    if(!res.ok){ showNotification('エラー: ' + text, 'error'); return; }
    showNotification(text, 'success');
    clientModal.hide();
    reloadPage();
  }catch(err){
    showNotification('通信エラー: ' + err.message, 'error');
  }
});

// Delete
document.querySelectorAll('.btn-del-client').forEach(btn=>{
  btn.addEventListener('click', async e=>{
    e.preventDefault();
    if(!confirm('このクライアントを削除してもよろしいですか？')) return;
    const id = btn.dataset.id;
    try{
      const res  = await fetch('client_delete.php', { method:'POST', body: new URLSearchParams({ id }) });
      const text = await res.text();
      if(!res.ok){ showNotification('エラー: ' + text, 'error'); return; }
      showNotification(text, 'success');
      reloadPage();
    }catch(err){
      showNotification('通信エラー: ' + err.message, 'error');
    }
  });
});

// prevent stray anchors navigating
document.querySelectorAll('a[href="#"]').forEach(a=>a.addEventListener('click',e=>e.preventDefault()));
</script>


<?php
$content = ob_get_clean();
include __DIR__ . '/_layout.php';