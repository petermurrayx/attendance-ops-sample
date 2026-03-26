<?php
// --- UPDATED AUTH BLOCK ---
require __DIR__ . '/client_auth.php';
require_any_login();
$pdo = db();

$fixedClientId = is_client() ? (int)current_client()['id'] : null;
// --------------------------

// selected month (defaults to current)
$y = isset($_GET['y']) && ctype_digit($_GET['y']) ? (int)$_GET['y'] : (int)date('Y');
$m = isset($_GET['m']) && ctype_digit($_GET['m']) ? (int)$_GET['m'] : (int)date('n');

$firstDay = sprintf('%04d-%02d-01', $y, $m);
$daysInMonth = (int)date('t', strtotime($firstDay));
$lastDay = date('Y-m-d', strtotime("$firstDay +" . ($daysInMonth - 1) . " days"));

// --- UPDATED: Determine the client filter ID ---
$clientId = $_GET['client_id'] ?? '';
if ($fixedClientId) {
    // If a client is logged in, force the filter to their ID
    $clientId = (string)$fixedClientId;
} else {
    // For Admin, use the selected filter ID
    $clientId = trim($clientId);
}
// ----------------------------------------------

$clients = $pdo->query("SELECT id, name FROM clients ORDER BY name")->fetchAll();

// prev/next month links (preserve client filter)
$prev = date('Y-m', strtotime("$firstDay -1 month"));
$next = date('Y-m', strtotime("$firstDay +1 month"));
[$py,$pm] = explode('-', $prev);
[$ny,$nm] = explode('-', $next);


// base user query
$sql = "SELECT u.id, u.username, c.name AS client_name, c.id AS client_id
        FROM users u
        LEFT JOIN clients c ON u.client_id = c.id";
$params = [];

// --- UPDATED: Apply filter based on $clientId (which is fixed if client is logged in) ---
if ($clientId !== '' && ctype_digit($clientId)) {
    $sql .= " WHERE u.client_id = :cid"; // Filtering on u.client_id to match client-specific access
    $params[':cid'] = (int)$clientId;
}
$sql .= " ORDER BY u.id";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

// attendance for month (changed to use date range)
$stmt2 = $pdo->prepare("
    SELECT a.user_id, a.check_date, a.check_in, a.check_out
    FROM attendance a
    JOIN users u ON a.user_id = u.id
    WHERE a.check_date BETWEEN :start AND :end
    " . ($fixedClientId ? " AND u.client_id = :fcid" : "") . "
");
$att_params = [':start'=>$firstDay, ':end'=>$lastDay];
if ($fixedClientId) {
    $att_params[':fcid'] = $fixedClientId;
}
$stmt2->execute($att_params);
$attendance = $stmt2->fetchAll();

// index
$attIndex = [];
foreach ($attendance as $a) {
    $attIndex[$a['user_id']][$a['check_date']] = $a;
}

// convenience ranges for export links
$weeklyStart = $firstDay; // or choose a Monday; this is just a simple example
$weeklyEnd = date('Y-m-d', strtotime("$weeklyStart +6 days"));
$biweeklyStart = $firstDay;
$biweeklyEnd = date('Y-m-d', strtotime("$biweeklyStart +13 days"));

$clientInfo = $_SESSION['client'] ?? null;
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>出退勤管理 - Attendance Operations Sample</title>

    <!-- Bootstrap for modal (existing dependency) -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

    <style>
        /* --- CSS RESET & GLOBALS (from test.html) --- */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: #f3f4f6;
            color: #1f2937;
        }

        /* Utilities */
        .hidden { display: none !important; }
        .text-center { text-align: center; }
        .w-full { width: 100%; }
        .flex { display: flex; }
        .justify-between { justify-content: space-between; }
        .items-center { align-items: center; }
        .gap-2 { gap: 0.5rem; }

        /* --- UI COMPONENTS --- */
        .btn {
            padding: 0.5rem 1rem;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            font-size: 0.9rem;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-block;
        }
        .btn-primary { background-color: #2563eb; color: white; }
        .btn-primary:hover { background-color: #1d4ed8; }
        .btn-success { background-color: #10b981; color: white; }
        .btn-secondary { background-color: #6b7280; color: white; }
        .btn-outline-secondary {
            background-color: transparent;
            color: #6b7280;
            border: 1px solid #6b7280;
        }
        .btn-outline-secondary:hover {
            background-color: #6b7280;
            color: white;
        }
        .btn-nav {
            background-color: transparent;
            color: white;
            border: 1px solid rgba(255,255,255,0.3);
        }
        .btn-nav:hover { background-color: rgba(255,255,255,0.1); }
        .btn-sm { padding: 0.3rem 0.6rem; font-size: 0.85rem; }

        .form-input, .form-select {
            width: 100%;
            padding: 0.6rem;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            margin-bottom: 1rem;
        }

        /* --- DASHBOARD STYLES --- */
        .nav-bar {
            background-color: rgb(30, 85, 227);
            color: white;
            padding: 1rem 2rem;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .nav-container {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        .nav-menu-btn {
            display: none;
            background-color: transparent;
            color: white;
            border: 1px solid rgba(255,255,255,0.3);
            padding: 0.35rem 0.7rem;
            border-radius: 6px;
            cursor: pointer;
            align-items: center;
            gap: 0.4rem;
        }

        .nav-dropdown {
            display: none;
            background-color: rgb(30, 85, 227);
            border-top: 1px solid rgba(255,255,255,0.15);
            padding: 0.75rem 1rem 1rem;
        }

        .nav-dropdown.open {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .nav-dropdown .btn {
            width: 100%;
            text-align: left;
        }

        .main-content {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 1rem;
        }

        /* Client Info Card (Accordion) */
        .client-card {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            margin-bottom: 2rem;
            overflow: hidden;
            border-left: 5px solid #2563eb;
        }
        .client-header {
            padding: 1rem 1.5rem;
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background-color: #f9fafb;
        }
        .client-header:hover { background-color: #f3f4f6; }
        .client-body {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease-out;
            padding: 0 1.5rem;
        }
        .client-body.open {
            max-height: 300px;
            padding-bottom: 1.5rem;
            border-top: 1px solid #e5e7eb;
        }
        .info-row {
            display: flex;
            padding: 0.5rem 0;
            border-bottom: 1px solid #f3f4f6;
        }
        .info-label { width: 150px; font-weight: 600; color: #4b5563; }
        .info-value { flex: 1; color: #1f2937; }
        .note-text { font-size: 0.8rem; color: #dc2626; margin-top: 0.5rem; font-style: italic; }

        /* Tables */
        .table-card {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            padding: 1.5rem;
            overflow-x: auto;
        }

        .user-select-list {
            border: 1px solid #e5e7eb;
            max-height: 150px;
            overflow-y: auto;
            padding: 0.5rem;
            margin-bottom: 1rem;
            border-radius: 4px;
        }

        /* Badges & Icons */
        .badge {
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: bold;
        }
        .badge-yes { background-color: #d1fae5; color: #065f46; }
        .badge-no { background-color: #fee2e2; color: #991b1b; }

        svg {
            display: inline-flex;
            align-items: center;
            vertical-align: middle;
            height: 1em;
            width: 1em;
        }

        /* Attendance Table Specifics (from test.html) */
        .attendance-wrapper {
            overflow-x: auto;
            max-height: 600px;
            position: relative;
        }
        .attendance-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9rem;
            min-width: 800px;
        }
        .attendance-table th, .attendance-table td {
            text-align: center;
            border: 1px solid #e5e7eb;
            min-width: 80px;
            padding: 0.75rem;
            vertical-align: middle;
        }
        .attendance-table th {
            background-color: #f3f4f6;
            text-align: center;
            font-weight: 600;
            color: #374151;
        }
        /* Sticky User Column */
        .attendance-table td:first-child,
        .attendance-table th:first-child {
            position: sticky;
            left: 0;
            background-color: white;
            z-index: 10;
            border-right: 2px solid #e5e7eb;
            min-width: 150px;
            text-align: left;
            padding-left: 1rem;
        }
        .attendance-table th:first-child {
            background-color: #f3f4f6;
            z-index: 20;
        }
        .attendance-table tr:hover {
            background-color: #f9fafb;
        }

        .cell-record {
            cursor: pointer;
            transition: 0.2s;
        }
        .cell-record:hover { background-color: #eff6ff; }

        .time-in {
            color: #059669;
            font-weight: bold;
            font-size: 0.8rem;
            display: block;
        }
        .time-out {
            color: #dc2626;
            font-weight: bold;
            font-size: 0.8rem;
            display: block;
        }

        .chevron { transition: transform 0.3s; }
        .chevron.rotate { transform: rotate(180deg); }

        .mb-3 { margin-bottom: 1rem; }
        .d-flex { display: flex; }
        .align-items-center { align-items: center; }
        .me-2 { margin-right: 0.5rem; }

        .stack-sm {
            display: flex;
            gap: 0.75rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .toolbar-row {
            display: flex;
            gap: 0.75rem;
            align-items: center;
            justify-content: space-between;
            flex-wrap: nowrap;
        }

        .toolbar-actions {
            display: flex;
            gap: 0.75rem;
            align-items: center;
            flex-wrap: nowrap;
        }

        .toolbar-row .month-select {
            width: auto;
            min-width: 140px;
        }

        @media (max-width: 768px) {
            .nav-bar { padding: 0.75rem 1rem; }
            .nav-container { align-items: center; flex-wrap: nowrap; }
            .nav-left, .nav-actions { flex-wrap: wrap; }
            .nav-actions { justify-content: flex-start; }
            .main-content { padding: 0 0.5rem; }
            .client-header { align-items: flex-start; gap: 0.5rem; }
            .info-row { flex-direction: column; gap: 0.25rem; }
            .info-label { width: auto; }
            .table-card { padding: 1rem; }
            .stack-sm { flex-direction: column; align-items: stretch; }
            .stack-sm > * { width: 100%; }
            .nav-actions { display: none !important; }
            .nav-menu-btn { display: inline-flex; }
            .nav-left { flex: 1 1 auto; }
            h1 { font-size: 1.25rem; }
            h2 { font-size: 1.1rem; }
            h3 { font-size: 1rem; }
            .btn { font-size: 0.85rem; }
            .toolbar-row { gap: 0.5rem; }
            .toolbar-row .btn { padding: 0.4rem 0.7rem; white-space: nowrap; }
            .toolbar-actions { gap: 0.5rem; }
        }

        @media (max-width: 576px) {
            .main-content { padding: 0 0.5rem; }
            .attendance-table { font-size: 12px; }
            .attendance-table th, .attendance-table td { padding: .35rem .4rem; }
        }

        /* Notification Ribbon */
        #notification-ribbon {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 9999;
            padding: 0.75rem 1rem;
            text-align: center;
            font-size: 0.9rem;
            font-weight: 500;
            color: white;
            transform: translateY(-100%);
            transition: transform 0.3s ease-in-out, opacity 0.3s ease-in-out;
            opacity: 0;
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }
        #notification-ribbon.show {
            transform: translateY(0);
            opacity: 1;
        }
        #notification-ribbon.success {
            background-color: #10b981;
        }
        #notification-ribbon.error {
            background-color: #ef4444;
        }
        #notification-ribbon.info {
            background-color: #3b82f6;
        }
    </style>

    <script>
        // Notification Ribbon System (must be defined early for inline scripts)
        function showNotification(message, type = 'info', duration = 4000) {
            const ribbon = document.getElementById('notification-ribbon');
            if (!ribbon) return;

            ribbon.textContent = message;
            ribbon.className = `show ${type}`;

            setTimeout(() => {
                ribbon.classList.remove('show');
            }, duration);

            setTimeout(() => {
                ribbon.className = '';
                ribbon.textContent = '';
            }, duration + 300);
        }
    </script>
</head>
<body>
    <!-- Notification Ribbon -->
    <div id="notification-ribbon"></div>

    <!-- Navigation Bar -->
    <nav class="nav-bar">
        <div class="nav-container">
            <div class="nav-left" style="display: flex; align-items: center; gap: 2rem;">
                <h2 style="font-weight: bold; font-size: 1.2rem; margin: 0;">
                    <span class="lang-ja">出退勤管理画面</span>
                    <span class="lang-en hidden">Attendance Management</span>
                </h2>
            </div>
            <div class="nav-actions" style="display: flex; gap: 0.5rem; align-items: center;">
                <button onclick="toggleLang()" class="btn btn-nav"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-translate" viewBox="0 0 16 16">
  <path d="M4.545 6.714 4.11 8H3l1.862-5h1.284L8 8H6.833l-.435-1.286zm1.634-.736L5.5 3.956h-.049l-.679 2.022z"/>
  <path d="M0 2a2 2 0 0 1 2-2h7a2 2 0 0 1 2 2v3h3a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-3H2a2 2 0 0 1-2-2zm2-1a1 1 0 0 0-1 1v7a1 1 0 0 0 1 1h7a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1zm7.138 9.995q.289.451.63.846c-.748.575-1.673 1.001-2.768 1.292.178.217.451.635.555.867 1.125-.359 2.08-.844 2.886-1.494.777.665 1.739 1.165 2.93 1.472.133-.254.414-.673.629-.89-1.125-.253-2.057-.694-2.82-1.284.681-.747 1.222-1.651 1.621-2.757H14V8h-3v1.047h.765c-.318.844-.74 1.546-1.272 2.13a6 6 0 0 1-.415-.492 2 2 0 0 1-.94.31"/>
</svg> EN / 日本語</button>
                <a href="users_ui.php" class="btn btn-nav">
                    <span class="lang-ja">ダッシュボード</span>
                    <span class="lang-en hidden">Dashboard</span>
                </a>
                <a href="client_logout.php" class="btn btn-nav">
                    <span class="lang-ja">ログアウト</span>
                    <span class="lang-en hidden">Logout</span>
                </a>
            </div>
            <button id="navMenuButton" class="nav-menu-btn" onclick="toggleNavMenu()" aria-expanded="false" aria-controls="navDropdown">
                <span class="lang-ja">メニュー</span>
                <span class="lang-en hidden">Menu</span>
            </button>
        </div>
        <div id="navDropdown" class="nav-dropdown">
            <button onclick="toggleLang()" class="btn btn-nav">
                <span class="lang-ja">EN / 日本語</span><span class="lang-en hidden">EN / 日本語</span>
            </button>
            <a href="users_ui.php" class="btn btn-nav">
                <span class="lang-ja">ダッシュボード</span>
                <span class="lang-en hidden">Dashboard</span>
            </a>
            <a href="client_logout.php" class="btn btn-nav">
                <span class="lang-ja">ログアウト</span>
                <span class="lang-en hidden">Logout</span>
            </a>
        </div>
    </nav>

    <!-- Main Content Area -->
    <div class="main-content">
        <?php if ($clientInfo): ?>
        <!-- Client Info Accordion -->
        <div class="client-card">
            <div class="client-header">
                <div>
                    <span style="font-size: 0.8rem; color: #6b7280; display: block;">
                        <span class="lang-ja">クライアント名</span>
                        <span class="lang-en hidden">Client Name</span>
                    </span>
                    <strong style="font-size: 1.2rem;"><?= htmlspecialchars($clientInfo['name']) ?></strong>
                </div>
                <span class="chevron">▼</span>
            </div>
            <div class="client-body">
                <div style="margin-top: 1rem;">
                    <div class="info-row">
                        <div class="info-label">
                            <span class="lang-ja">連絡先メール</span>
                            <span class="lang-en hidden">Contact Email</span>
                        </div>
                        <div class="info-value"><?= htmlspecialchars($clientInfo['email']) ?></div>
                    </div>
                    <div class="info-row">
                        <div class="info-label">
                            <span class="lang-ja">アカウント状態</span>
                            <span class="lang-en hidden">Status</span>
                        </div>
                        <div class="info-value"><span class="badge badge-yes">Active</span></div>
                    </div>
                    <div class="note-text">
                        * <span class="lang-ja">情報を編集するには管理者に連絡してください</span>
                        <span class="lang-en hidden">To edit info contact admin</span>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Attendance Management Card -->
        <div class="table-card">
            <div class="toolbar-row" style="margin-bottom: 1.5rem;">
                <div class="flex items-center gap-2">
                    <label style="font-weight: bold;">
                        <span class="lang-ja">対象月:</span><span class="lang-en hidden">Month:</span>
                    </label>
                    <select class="form-input month-select" style="margin-bottom: 0;" onchange="changeMonth(this.value)">
                        <?php
                        // Generate options for current year and previous year
                        $currentYear = (int)date('Y');
                        for ($year = $currentYear; $year >= $currentYear - 1; $year--) {
                            for ($month = 12; $month >= 1; $month--) {
                                $value = sprintf('%04d-%02d', $year, $month);
                                $selected = ($year == $y && $month == $m) ? 'selected' : '';
                                echo "<option value=\"$value\" $selected>$year / " . sprintf('%02d', $month) . "</option>";
                            }
                        }
                        ?>
                    </select>
                </div>

                <div class="toolbar-actions">
                    <button onclick="openBulkModal()" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 0.5rem;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-pencil-square" viewBox="0 0 16 16">
  <path d="M15.502 1.94a.5.5 0 0 1 0 .706l-1 1a.5.5 0 0 1-.707 0L13 3.207l1-1a.5.5 0 0 1 .707 0z"/>
  <path d="M13.5 3.207 6 10.707V11h.293l7.5-7.5z"/>
  <path fill-rule="evenodd" d="M1 13.5V4a1 1 0 0 1 1-1h8a.5.5 0 0 1 0 1H2v9.5a.5.5 0 0 1-.5.5H1z"/>
  <path d="M1 13.5h4.5a.5.5 0 0 1 0 1H1v-1z"/>
</svg>
                        <span class="lang-ja">一括編集</span><span class="lang-en hidden">Bulk Edit</span>
                    </button>
                    <button onclick="openDownloadModal()" class="btn btn-success" style="display: inline-flex; align-items: center; gap: 0.5rem;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-cloud-download" viewBox="0 0 16 16">
  <path d="M4.406 1.342A5.53 5.53 0 0 1 8 0c2.69 0 4.923 2 5.166 4.579C14.758 4.804 16 6.137 16 7.773 16 9.569 14.502 11 12.687 11H10a.5.5 0 0 1 0-1h2.688C13.979 10 15 8.988 15 7.773c0-1.216-1.02-2.228-2.313-2.228h-.5v-.5C12.188 2.825 10.328 1 8 1a4.53 4.53 0 0 0-2.941 1.1c-.757.652-1.153 1.438-1.153 2.055v.448l-.445.049C2.064 4.805 1 5.952 1 7.318 1 8.785 2.23 10 3.781 10H6a.5.5 0 0 1 0 1H3.781C1.708 11 0 9.366 0 7.318c0-1.763 1.266-3.223 2.942-3.593.143-.863.698-1.723 1.464-2.383"/>
  <path d="M7.646 15.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 14.293V5.5a.5.5 0 0 0-1 0v8.793l-2.146-2.147a.5.5 0 0 0-.708.708z"/>
</svg> <span class="lang-ja">レポートダウンロード</span><span class="lang-en hidden">Download Report</span>
                    </button>
                </div>
            </div>

            <!-- Attendance Grid -->
            <div class="attendance-wrapper">
                <table class="attendance-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <?php for($d=1;$d<=$daysInMonth;$d++):
                                $date = sprintf("%04d-%02d-%02d",$y,$m,$d);
                                $dow = ['日','月','火','水','木','金','土'][date('w', strtotime($date))];
                            ?>
                                <th><?= $d ?><br><small>(<?= $dow ?>)</small></th>
                            <?php endfor; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach($users as $u): ?>
                        <tr>
                           <td style="font-weight: bold;">
                           <?= htmlspecialchars($u['username']) ?>
                           <br><span style="color:#6b7280; font-size:0.8rem;"><?= htmlspecialchars($u['client_name'] ?? '') ?></span>
                           </td>

                            <?php for($d=1;$d<=$daysInMonth;$d++):
                                $date = sprintf("%04d-%02d-%02d",$y,$m,$d);
                                $record = $attIndex[$u['id']][$date] ?? null;
                            ?>
                                <td class="cell-record"
                                    data-date="<?= $date ?>"
                                    data-user="<?= $u['id'] ?>">
                                    <?php if ($record): ?>
                                        <span class="time-in"><?= $record['check_in'] ? date('H:i', strtotime($record['check_in'])) : '--' ?></span>
                                        <span class="time-out"><?= $record['check_out'] ? date('H:i', strtotime($record['check_out'])) : '--' ?></span>
                                    <?php else: ?>
                                        <span style="color:#eee">--</span>
                                    <?php endif; ?>
                                </td>
                            <?php endfor; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Edit Modal (Bootstrap) -->
    <div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form id="editForm" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">出退勤編集</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="user_id" id="user_id">
                    <input type="hidden" name="date" id="date">

                    <div class="mb-3">
                        <label class="form-label">入室時刻</label>
                        <input type="time" class="form-control" name="check_in" id="check_in">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">退室時刻</label>
                        <input type="time" class="form-control" name="check_out" id="check_out">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger" id="deleteEntryBtn">
                        <span class="lang-ja">削除</span>
                        <span class="lang-en hidden">Delete</span>
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">キャンセル</button>
                    <button type="submit" class="btn btn-primary">保存</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Bulk Edit Modal -->
    <div class="modal fade" id="bulkModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form id="bulkForm" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <span class="lang-ja">出退勤 一括編集</span>
                        <span class="lang-en hidden">Bulk Attendance Edit</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <label style="display:block; margin-bottom: 0.5rem; font-weight:600;">
                        <span class="lang-ja">ユーザー</span>
                        <span class="lang-en hidden">Users</span>
                    </label>
                    <div class="user-select-list">
                        <label style="display:block;">
                            <input type="checkbox" id="bulkSelectAll" onchange="toggleAllBulkUsers(this)">
                            <strong><span class="lang-ja">全選択</span><span class="lang-en hidden">Select All</span></strong>
                        </label>
                        <?php foreach($users as $u): ?>
                            <label style="display:block;">
                                <input type="checkbox" class="bulk-user-checkbox" value="<?= $u['id'] ?>">
                                <?= htmlspecialchars($u['username']) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="mb-3">
                        <label style="display:block; margin-bottom: 0.25rem; font-weight:600;">
                            <span class="lang-ja">日付</span>
                            <span class="lang-en hidden">Date</span>
                        </label>
                        <div class="d-flex gap-2" style="margin-bottom: 0.5rem;">
                            <label class="d-flex align-items-center gap-2">
                                <input type="radio" name="date_mode" value="single" checked onclick="setBulkDateMode('single')">
                                <span class="lang-ja">単日</span><span class="lang-en hidden">Single</span>
                            </label>
                            <label class="d-flex align-items-center gap-2">
                                <input type="radio" name="date_mode" value="range" onclick="setBulkDateMode('range')">
                                <span class="lang-ja">期間</span><span class="lang-en hidden">Range</span>
                            </label>
                        </div>
                        <div class="d-flex gap-2">
                            <div class="w-full">
                                <label style="font-size:0.8rem">
                                    <span class="lang-ja">開始日</span><span class="lang-en hidden">Start</span>
                                </label>
                                <input type="date" id="bulkStartDate" class="form-input" style="margin-bottom:0" value="<?= $firstDay ?>">
                            </div>
                            <div class="w-full" id="bulkEndDateWrap" style="display:none;">
                                <label style="font-size:0.8rem">
                                    <span class="lang-ja">終了日</span><span class="lang-en hidden">End</span>
                                </label>
                                <input type="date" id="bulkEndDate" class="form-input" style="margin-bottom:0" value="<?= $lastDay ?>">
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label style="display:block; margin-bottom: 0.25rem; font-weight:600;">
                            <span class="lang-ja">除外する曜日</span>
                            <span class="lang-en hidden">Skip Days</span>
                        </label>
                        <div class="d-flex gap-2" style="flex-wrap: wrap;">
                            <label class="d-flex align-items-center gap-2"><input type="checkbox" class="bulk-skip-day" value="0"><span class="lang-ja">日</span><span class="lang-en hidden">Sun</span></label>
                            <label class="d-flex align-items-center gap-2"><input type="checkbox" class="bulk-skip-day" value="1"><span class="lang-ja">月</span><span class="lang-en hidden">Mon</span></label>
                            <label class="d-flex align-items-center gap-2"><input type="checkbox" class="bulk-skip-day" value="2"><span class="lang-ja">火</span><span class="lang-en hidden">Tue</span></label>
                            <label class="d-flex align-items-center gap-2"><input type="checkbox" class="bulk-skip-day" value="3"><span class="lang-ja">水</span><span class="lang-en hidden">Wed</span></label>
                            <label class="d-flex align-items-center gap-2"><input type="checkbox" class="bulk-skip-day" value="4"><span class="lang-ja">木</span><span class="lang-en hidden">Thu</span></label>
                            <label class="d-flex align-items-center gap-2"><input type="checkbox" class="bulk-skip-day" value="5"><span class="lang-ja">金</span><span class="lang-en hidden">Fri</span></label>
                            <label class="d-flex align-items-center gap-2"><input type="checkbox" class="bulk-skip-day" value="6"><span class="lang-ja">土</span><span class="lang-en hidden">Sat</span></label>
                        </div>
                    </div>

                    <div class="d-flex gap-2" style="margin-bottom: 1rem;">
                        <div class="w-full">
                            <label style="font-size:0.8rem"><span class="lang-ja">入室時刻</span><span class="lang-en hidden">Check In</span></label>
                            <input type="time" id="bulkCheckIn" class="form-input" style="margin-bottom:0">
                        </div>
                        <div class="w-full">
                            <label style="font-size:0.8rem"><span class="lang-ja">退室時刻</span><span class="lang-en hidden">Check Out</span></label>
                            <input type="time" id="bulkCheckOut" class="form-input" style="margin-bottom:0">
                        </div>
                    </div>
                    <div class="text-muted" style="font-size:0.8rem;">
                        <span class="lang-ja">※ 入退室のどちらかを入力してください</span>
                        <span class="lang-en hidden">* Enter at least one of check in/out</span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <span class="lang-ja">キャンセル</span>
                        <span class="lang-en hidden">Cancel</span>
                    </button>
                    <button type="submit" class="btn btn-primary">
                        <span class="lang-ja">一括更新</span>
                        <span class="lang-en hidden">Apply</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Download Report Modal -->
    <div class="modal fade" id="downloadModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <span class="lang-ja">レポートダウンロード</span>
                        <span class="lang-en hidden">Download Report</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <label style="display:block; margin-bottom: 0.5rem; font-weight:600;">
                        <span class="lang-ja">ユーザー</span>
                        <span class="lang-en hidden">Users</span>
                    </label>
                    <div style="border: 1px solid #e5e7eb; max-height: 150px; overflow-y: auto; padding: 0.5rem; margin-bottom: 1rem; border-radius: 4px;">
                        <label style="display:block;"><input type="checkbox" id="selectAll" onchange="toggleAllUsers(this)"> <strong>全選択</strong></label>
                        <?php foreach($users as $u): ?>
                            <label style="display:block;"><input type="checkbox" class="user-checkbox" value="<?= $u['id'] ?>"> <?= htmlspecialchars($u['username']) ?></label>
                        <?php endforeach; ?>
                    </div>

                    <div class="flex gap-2" style="margin-bottom: 1rem;">
                        <div class="w-full">
                            <label style="font-size:0.8rem">Start</label>
                            <input type="date" id="startDate" class="form-input" style="margin-bottom:0" value="<?= $firstDay ?>">
                        </div>
                        <div class="w-full">
                            <label style="font-size:0.8rem">End</label>
                            <input type="date" id="endDate" class="form-input" style="margin-bottom:0" value="<?= $lastDay ?>">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <span class="lang-ja">キャンセル</span>
                        <span class="lang-en hidden">Cancel</span>
                    </button>
                    <button type="button" onclick="downloadReport()" class="btn btn-success">
                        <span class="lang-ja">ダウンロード</span>
                        <span class="lang-en hidden">Download</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // --- Language toggle functionality (from test.html) ---
        let isEnglish = false;

        function toggleLang() {
            isEnglish = !isEnglish;
            const jaEls = document.querySelectorAll('.lang-ja');
            const enEls = document.querySelectorAll('.lang-en');

            jaEls.forEach(el => el.classList.toggle('hidden', isEnglish));
            enEls.forEach(el => el.classList.toggle('hidden', !isEnglish));
        }

        function toggleNavMenu() {
            const dropdown = document.getElementById('navDropdown');
            const button = document.getElementById('navMenuButton');
            if (!dropdown) return;
            const isOpen = dropdown.classList.toggle('open');
            if (button) button.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        }

        document.addEventListener('DOMContentLoaded', () => {
            const dropdown = document.getElementById('navDropdown');
            if (dropdown) {
                dropdown.querySelectorAll('button, a').forEach(el => {
                    el.addEventListener('click', () => {
                        dropdown.classList.remove('open');
                        const button = document.getElementById('navMenuButton');
                        if (button) button.setAttribute('aria-expanded', 'false');
                    });
                });
            }
        });

        // --- Accordion toggle (from test.html) ---
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('.client-header').forEach(header => {
                header.addEventListener('click', () => {
                    const body = header.nextElementSibling;
                    const chevron = header.querySelector('.chevron');

                    body.classList.toggle('open');
                    if (chevron) chevron.classList.toggle('rotate');
                });
            });
        });

        // --- Month selection ---
        function changeMonth(value) {
            const [year, month] = value.split('-');
            const clientId = '<?= htmlspecialchars($clientId) ?>';
            window.location.href = `attendance_ui.php?y=${year}&m=${parseInt(month)}&client_id=${clientId}`;
        }

        // --- Download modal ---
        function openDownloadModal() {
            const modal = new bootstrap.Modal(document.getElementById('downloadModal'));
            modal.show();
        }

        // --- Bulk edit modal ---
        function openBulkModal() {
            const modal = new bootstrap.Modal(document.getElementById('bulkModal'));
            modal.show();
        }

        function setBulkDateMode(mode) {
            const endWrap = document.getElementById('bulkEndDateWrap');
            if (!endWrap) return;
            endWrap.style.display = (mode === 'range') ? 'block' : 'none';
        }

        function toggleAllBulkUsers(checkbox) {
            const checkboxes = document.querySelectorAll('.bulk-user-checkbox');
            checkboxes.forEach(cb => cb.checked = checkbox.checked);
        }

        function toggleAllUsers(checkbox) {
            const checkboxes = document.querySelectorAll('.user-checkbox');
            checkboxes.forEach(cb => cb.checked = checkbox.checked);
        }

        document.getElementById('bulkForm').addEventListener('submit', async e => {
            e.preventDefault();
            const selectedUsers = Array.from(document.querySelectorAll('.bulk-user-checkbox:checked')).map(cb => cb.value);
            const startDate = document.getElementById('bulkStartDate').value;
            const endDate = document.getElementById('bulkEndDate').value;
            const checkIn = document.getElementById('bulkCheckIn').value;
            const checkOut = document.getElementById('bulkCheckOut').value;
            const mode = document.querySelector('input[name="date_mode"]:checked')?.value || 'single';
            const skipDays = Array.from(document.querySelectorAll('.bulk-skip-day:checked')).map(cb => cb.value);

            if (selectedUsers.length === 0) {
                showNotification('ユーザーを選択してください', 'error');
                return;
            }
            if (!startDate) {
                showNotification('日付を選択してください', 'error');
                return;
            }
            if (mode === 'range' && !endDate) {
                showNotification('終了日を選択してください', 'error');
                return;
            }
            if (!checkIn && !checkOut) {
                showNotification('入室時刻または退室時刻を入力してください', 'error');
                return;
            }

            const params = new URLSearchParams({
                users: selectedUsers.join(','),
                start: startDate,
                end: mode === 'range' ? endDate : startDate,
                check_in: checkIn,
                check_out: checkOut,
                skip_days: skipDays.join(',')
            });

            try {
                const res = await fetch('attendance_bulk_save.php', {
                    method: 'POST',
                    body: params
                });
                const text = await res.text();
                if (!res.ok) {
                    showNotification('エラー: ' + text, 'error');
                    return;
                }
                showNotification(text, 'success');
                const modal = bootstrap.Modal.getInstance(document.getElementById('bulkModal'));
                modal.hide();
                window.location.reload();
            } catch (err) {
                showNotification('通信エラー: ' + err.message, 'error');
            }
        });

        function downloadReport() {
            const selectedUsers = Array.from(document.querySelectorAll('.user-checkbox:checked')).map(cb => cb.value);
            const startDate = document.getElementById('startDate').value;
            const endDate = document.getElementById('endDate').value;
            const clientId = '<?= htmlspecialchars($clientId) ?>';

            if (selectedUsers.length === 0) {
                showNotification('ユーザーを選択してください', 'error');
                return;
            }

            // Build URL for CSV export
            const params = new URLSearchParams({
                start: startDate,
                end: endDate,
                client_id: clientId,
                users: selectedUsers.join(',')
            });

            window.location.href = `attendance_export.php?${params.toString()}`;

            // Close modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('downloadModal'));
            modal.hide();
        }

        // --- Handler: Cell click to open modal and pre-fill data ---
        document.querySelectorAll('[data-date][data-user]').forEach(cell => {
            cell.addEventListener('click', async () => {
                const userId = cell.dataset.user;
                const date   = cell.dataset.date;
                const deleteBtn = document.getElementById('deleteEntryBtn');

                document.getElementById('user_id').value = userId;
                document.getElementById('date').value    = date;

                // clear first
                document.getElementById('check_in').value  = '';
                document.getElementById('check_out').value = '';
                if (deleteBtn) deleteBtn.disabled = true;

                // fetch from DB
                try {
                    const res = await fetch(`attendance_get.php?user_id=${encodeURIComponent(userId)}&date=${encodeURIComponent(date)}`);
                    const data = await res.json();
                    if (data.check_in)  document.getElementById('check_in').value  = new Date(data.check_in).toTimeString().slice(0,5);
                    if (data.check_out) document.getElementById('check_out').value = new Date(data.check_out).toTimeString().slice(0,5);
                    if (deleteBtn) deleteBtn.disabled = !(data.check_in || data.check_out);
                } catch (e) {
                    console.warn('prefill failed', e);
                    if (deleteBtn) deleteBtn.disabled = true;
                }

                const modal = new bootstrap.Modal(document.getElementById('editModal'));
                modal.show();
            });
        });

        document.getElementById('deleteEntryBtn').addEventListener('click', async () => {
            const userId = document.getElementById('user_id').value;
            const date = document.getElementById('date').value;

            if (!userId || !date) return;
            if (!confirm('この出退勤データを削除してもよろしいですか？')) return;

            const params = new URLSearchParams({ user_id: userId, date });
            try {
                const res = await fetch('attendance_delete.php', {
                    method: 'POST',
                    body: params
                });
                const text = await res.text();
                if (!res.ok) {
                    showNotification('エラー: ' + text, 'error');
                    return;
                }
                showNotification(text, 'success');
                const modal = bootstrap.Modal.getInstance(document.getElementById('editModal'));
                modal.hide();
                location.reload();
            } catch (err) {
                showNotification('通信エラー: ' + err.message, 'error');
            }
        });

        // --- Handler for Edit Modal Save ---
        document.getElementById('editForm').addEventListener('submit', async (e) => {
            e.preventDefault();

            const formData = new FormData(e.target);
            const res = await fetch('attendance_save.php', {
                method: 'POST',
                body: formData
            });

            const text = await res.text();
            showNotification(text, res.ok ? 'success' : 'error');

            const modal = bootstrap.Modal.getInstance(document.getElementById('editModal'));
            modal.hide();
            location.reload();
        });
    </script>
</body>
</html>
