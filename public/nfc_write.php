<?php
require __DIR__ . '/../config.php';
$pdo = db();
$users = $pdo->query("SELECT id, username, email, nfc_id FROM users ORDER BY id DESC")->fetchAll();

$title = "Android NFC Write Test";
$active = "";
ob_start();
?>
<h1 class="mb-3">Android NFC 書き込みテスト</h1>

<form id="writeForm" class="mb-3">
  <div class="mb-3">
    <label class="form-label">ユーザーを選択</label>
    <select id="user_select" class="form-select" name="user_id">
      <option value="">新規ユーザーを作成</option>
      <?php foreach ($users as $u): ?>
        <option value="<?= (int)$u['id'] ?>"
                data-username="<?= htmlspecialchars($u['username']) ?>"
                data-email="<?= htmlspecialchars($u['email']) ?>"
                data-nfc-id="<?= htmlspecialchars($u['nfc_id']) ?>">
          <?= htmlspecialchars($u['username']) ?> (<?= htmlspecialchars($u['email']) ?>)
        </option>
      <?php endforeach; ?>
    </select>
  </div>

  <div id="newUserFields">
    <div class="mb-2">
      <label class="form-label">ユーザー名</label>
      <input type="text" class="form-control" id="username" placeholder="田中太郎">
    </div>
    <div class="mb-2">
      <label class="form-label">メールアドレス</label>
      <input type="email" class="form-control" id="email" placeholder="taro@example.com">
    </div>
    <div class="mb-2">
      <label class="form-label">NFC-ID（任意）</label>
      <input type="text" class="form-control" id="nfc_id" placeholder="自動生成または手動入力">
    </div>
  </div>

<div class="d-flex gap-2 mb-3">
  <button type="submit" class="btn btn-success">カードに書き込む</button>
  <button type="button" class="btn btn-outline-danger" id="btnErase">消去(最小データ書込)</button>
</div>


</form>

<div id="log" class="text-monospace"></div>

<script>
// === Helpers ===
function log(msg) {
  const div = document.getElementById("log");
  div.innerHTML += msg + "<br>";
}

async function preformatTag() {
  const ndef = new NDEFReader();
  await ndef.write({ records: [{ recordType: "text", data: "init" }] });
}

async function writeNfcId(nfcId) {
  const ndef = new NDEFReader();
  const jsonStr = JSON.stringify({ nfc_id: nfcId });
  const payload = new TextEncoder().encode(jsonStr);
  try {
    await ndef.write({ records: [{ recordType: "mime", mediaType: "application/json", data: payload }] });
    return "json";
  } catch (e) {
    await ndef.write({ records: [{ recordType: "text", data: nfcId }] });
    return "text";
  }
}

async function eraseTag() {
  const ndef = new NDEFReader();
  await ndef.write({ records: [{ recordType: "text", data: "" }] });
}

// === Wire up UI after DOM is ready ===
document.addEventListener('DOMContentLoaded', () => {
  // Support check (show once on load)
  if (!("NDEFReader" in window)) {
    log("❌ この端末/ブラウザはWeb NFCに未対応です (Android Chrome + HTTPS が必要)");
  } else {
    log("✅ Web NFC 対応端末です。カードを近づけてください。");
  }

  const userSelect = document.getElementById("user_select");
  const newUserFields = document.getElementById("newUserFields");
  const writeForm = document.getElementById("writeForm");
  const btnErase = document.getElementById("btnErase");

  // Show/hide "new user" fields based on selection
  function refreshNewUserVisibility() {
    newUserFields.style.display = userSelect.value ? "none" : "block";
  }
  refreshNewUserVisibility();
  userSelect.addEventListener("change", refreshNewUserVisibility);

  // Erase button
  btnErase.addEventListener("click", async () => {
    if (!("NDEFReader" in window)) return log("❌ Web NFC未対応");
    try {
      await eraseTag();
      log("🧹 消去(最小データ)完了");
    } catch (e) {
      log(`❌ 消去失敗: ${e.name} / ${e.message}`);
    }
  });

  // Write submit
  writeForm.addEventListener("submit", async (e) => {
    e.preventDefault();
    if (!("NDEFReader" in window)) return log("❌ Web NFC未対応");

    // Resolve nfcId (keep short)
    let nfcId = "";
    if (userSelect.value) {
      nfcId = (userSelect.selectedOptions[0].dataset.nfcId || "").trim();
    } else {
      nfcId = (document.getElementById("nfc_id").value || "").trim();
    }
    if (!nfcId) nfcId = ("NFC" + Date.now()).slice(0, 16);

    try {
      await preformatTag();                 // pre-format blank cards
      log("🧰 事前フォーマットOK");
      const mode = await writeNfcId(nfcId); // write tiny payload
      log(mode === "json"
        ? `✅ JSON書き込み成功: ${nfcId}`
        : `✅ テキスト書き込み成功: ${nfcId}`);
    } catch (err) {
      log(`❌ 書き込み失敗: ${err.name} / ${err.message}`);
      log("👉 第三者アプリでNDEFフォーマット後に再試行してください");
    }
  });
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . "/_layout.php";
