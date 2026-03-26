<?php
$title = "Android NFC Test";
$active = "";
ob_start();
?>
<h1 class="mb-3">Android NFC チェックイン/アウト</h1>

<p>カードをスマホにタップすると、自動で出退勤が記録されます。</p>
<button id="startScan" class="btn btn-primary">NFCリーダー開始</button>

<div id="log" class="mt-3 text-monospace"></div>

<script>
async function log(msg) {
  const div = document.getElementById("log");
  div.innerHTML += msg + "<br>";
}

document.getElementById("startScan").addEventListener("click", async () => {
  if (!("NDEFReader" in window)) {
    log("❌ Web NFCはこの端末ではサポートされていません。");
    return;
  }

  try {
    const ndef = new NDEFReader();
    await ndef.scan();
    log("✅ NFCスキャン開始… カードをタップしてください");

    ndef.onreading = async (event) => {
      const serial = event.serialNumber || null;
      log("📡 UID: " + (serial || "なし"));

      let parsedPayload = null;
      try {
        for (const record of event.message.records) {
          const textDecoder = new TextDecoder(record.encoding || "utf-8");
          const payloadText = textDecoder.decode(record.data);
          log("📄 NDEF Payload: " + payloadText);

          try {
            parsedPayload = JSON.parse(payloadText);
          } catch {}
        }
      } catch (err) {
        log("⚠️ NDEFペイロードの読み取り失敗: " + err);
      }

      // Use JSON payload if present, otherwise fallback to UID
      let nfcIdToSend = serial;
      if (parsedPayload && parsedPayload.nfc_id) {
        nfcIdToSend = parsedPayload.nfc_id;
        log("✅ JSON内のNFC-IDを利用: " + nfcIdToSend);
      }

      if (!nfcIdToSend) {
        log("❌ NFC-IDが取得できません");
        return;
      }

      // send to API
      try {
        const formData = new FormData();
        formData.append("nfc_id", nfcIdToSend);
        const res = await fetch("attendance_api.php", {
          method: "POST",
          body: formData
        });
        const data = await res.json();
        log("サーバー応答: " + JSON.stringify(data));
      } catch (e) {
        log("❌ API通信エラー: " + e);
      }
    };
  } catch (err) {
    log("❌ エラー: " + err);
  }
});
</script>


<?php
$content = ob_get_clean();
include __DIR__ . "/_layout.php";
