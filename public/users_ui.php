<?php
// --- AUTH BLOCK ---
require __DIR__ . '/client_auth.php';
// Only allow clients, not admin (for privacy/security)
if (!is_client()) {
    http_response_code(403);
    exit('<h1>403 Forbidden</h1><p>このページはクライアント専用です。管理者はアクセスできません。</p>');
}
require_client_login();

$pdo = db();
$q = trim($_GET['q'] ?? '');

// If client logged in, pin client_id
$clientFilterId = null;
if (is_client()) {
  $clientFilterId = (int) current_client()['id'];
}

// Clients for dropdown
$clients = $pdo->query("SELECT id, name FROM clients ORDER BY name")->fetchAll();

// Users + their client_id
$conds = [];
$params = [];

if ($clientFilterId) {
  $conds[] = "u.client_id = :cid";
  $params[':cid'] = $clientFilterId;
}

if ($q !== '') {
    $conds[] = '(u.username LIKE :kw OR u.email LIKE :kw OR u.nfc_id LIKE :kw)';
    $params[':kw'] = "%{$q}%";
}

$sql = "
SELECT
  u.id, u.username, u.email, u.nfc_id, u.nfc_settings, u.updated_at,
  u.client_id, c.name AS client_name, u.can_work_overnight, u.nfc_access, u.qr_access
FROM users u
LEFT JOIN clients c ON u.client_id = c.id
";

if ($conds) $sql .= " WHERE " . implode(" AND ", $conds);
$sql .= " ORDER BY u.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Get client info for display
$clientInfo = is_client() ? current_client() : null;
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Management System</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <style>
        /* CSS RESET & GLOBALS (from test.html) */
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

        /* DASHBOARD STYLES */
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
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9rem;
            min-width: 800px;
        }
        th {
            background-color: #f3f4f6;
            text-align: left;
            padding: 0.75rem;
            font-weight: 600;
            color: #374151;
            border-bottom: 2px solid #e5e7eb;
        }
        td {
            padding: 0.75rem;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: middle;
        }
        tr:hover { background-color: #f9fafb; }

        /* Badges */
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

        .eye-icon {
            cursor: pointer;
            margin-left: 8px;
            color: #6b7280;
            display: inline-flex;
            align-items: center;
            vertical-align: middle;
        }
        .eye-icon:hover { color: #2563eb; }
        .masked-text { letter-spacing: 2px; color: #9ca3af; display: inline-flex; align-items: center; vertical-align: middle; }

        .chevron { transition: transform 0.3s; }
        .chevron.rotate { transform: rotate(180deg); }

        /* Buttons */
        .btn {
            padding: 0.5rem 1rem;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            font-size: 0.9rem;
            transition: all 0.2s;
        }
        .btn-primary { background-color: #2563eb; color: white; }
        .btn-primary:hover { background-color: #1d4ed8; }
        .btn-success { background-color: #10b981; color: white; }
        .btn-secondary { background-color: #6b7280; color: white; }
        .btn-nav { background-color: transparent; color: white; border: 1px solid rgba(255,255,255,0.3); }
        .btn-nav:hover { background-color: rgba(255,255,255,0.1); }

        .form-control {
            padding: 0.6rem;
            border: 1px solid #d1d5db;
            border-radius: 6px;
        }

        .mb-4 { margin-bottom: 1.5rem; }

        .stack-sm {
            display: flex;
            gap: 0.75rem;
            align-items: center;
            flex-wrap: wrap;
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
            #userTable { font-size: 0.85rem; }
            .nav-actions { display: none !important; }
            .nav-menu-btn { display: inline-flex; }
            .nav-left { flex: 1 1 auto; }
            h1 { font-size: 1.25rem; }
            h2 { font-size: 1.1rem; }
            h3 { font-size: 1rem; }
            .btn { font-size: 0.85rem; }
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
</head>
<body>
    <!-- Notification Ribbon -->
    <div id="notification-ribbon"></div>

    <div id="dashboardPage">
        <nav class="nav-bar">
            <div class="nav-container">
                <h2 class="nav-left" style="font-weight: bold; font-size: 1.2rem;">
                    <span class="lang-ja">ダッシュボード</span><span class="lang-en hidden">Dashboard</span>
                </h2>
                <div class="flex gap-2 nav-actions">
                    <button onclick="toggleLang()" class="btn btn-nav">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-translate" viewBox="0 0 16 16">
                            <path d="M4.545 6.714 4.11 8H3l1.862-5h1.284L8 8H6.833l-.435-1.286zm1.634-.736L5.5 3.956h-.049l-.679 2.022z"/>
                            <path d="M0 2a2 2 0 0 1 2-2h7a2 2 0 0 1 2 2v3h3a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-3H2a2 2 0 0 1-2-2zm2-1a1 1 0 0 0-1 1v7a1 1 0 0 0 1 1h7a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1zm7.138 9.995q.289.451.63.846c-.748.575-1.673 1.001-2.768 1.292.178.217.451.635.555.867 1.125-.359 2.08-.844 2.886-1.494.777.665 1.739 1.165 2.93 1.472.133-.254.414-.673.629-.89-1.125-.253-2.057-.694-2.82-1.284.681-.747 1.222-1.651 1.621-2.757H14V8h-3v1.047h.765c-.318.844-.74 1.546-1.272 2.13a6 6 0 0 1-.415-.492 2 2 0 0 1-.94.31"/>
                        </svg> EN / 日本語
                    </button>
                    <button onclick="window.location.href='attendance_ui.php'" class="btn btn-nav" style="display: inline-flex; align-items: center; gap: 0.5rem;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-calendar-week" viewBox="0 0 16 16">
                            <path d="M11 6.5a.5.5 0 0 1 .5-.5h1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-1a.5.5 0 0 1-.5-.5zm-3 0a.5.5 0 0 1 .5-.5h1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-1a.5.5 0 0 1-.5-.5zm-5 3a.5.5 0 0 1 .5-.5h1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-1a.5.5 0 0 1-.5-.5zm3 0a.5.5 0 0 1 .5-.5h1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-1a.5.5 0 0 1-.5-.5z"/>
                            <path d="M3.5 0a.5.5 0 0 1 .5.5V1h8V.5a.5.5 0 0 1 1 0V1h1a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2h1V.5a.5.5 0 0 1 .5-.5M1 4v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V4z"/>
                        </svg>
                        <span class="lang-ja">出退勤管理画面</span><span class="lang-en hidden">Attendance Mgmt</span>
                    </button>
                    <button onclick="window.location.href='client_logout.php'" class="btn btn-nav">
                        <span class="lang-ja">ログアウト</span><span class="lang-en hidden">Logout</span>
                    </button>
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
                <button onclick="window.location.href='attendance_ui.php'" class="btn btn-nav">
                    <span class="lang-ja">出退勤管理画面</span><span class="lang-en hidden">Attendance Mgmt</span>
                </button>
                <button onclick="window.location.href='client_logout.php'" class="btn btn-nav">
                    <span class="lang-ja">ログアウト</span><span class="lang-en hidden">Logout</span>
                </button>
            </div>
        </nav>

        <div class="main-content">

            <?php if ($clientInfo): ?>
            <div class="client-card">
                <div class="client-header" onclick="toggleClientCard()">
                    <div>
                        <span style="font-size: 0.8rem; color: #6b7280; display: block;">クライアント名</span>
                        <strong style="font-size: 1.2rem;"><?= htmlspecialchars($clientInfo['name']) ?></strong>
                    </div>
                    <span id="clientChevron" class="chevron">▼</span>
                </div>
                <div id="clientBody" class="client-body">
                    <div style="margin-top: 1rem;">
                        <div class="info-row">
                            <div class="info-label"><span class="lang-ja">連絡先メール</span><span class="lang-en hidden">Contact Email</span></div>
                            <div class="info-value"><?= htmlspecialchars($clientInfo['email']) ?></div>
                        </div>
                        <div class="info-row">
                            <div class="info-label"><span class="lang-ja">ログインID</span><span class="lang-en hidden">Login ID</span></div>
                            <div class="info-value">
                                <span id="clientLoginMask" class="masked-text">•••••••••••</span>
                                <span id="clientLoginReal" class="hidden"><?= htmlspecialchars($clientInfo['email']) ?></span>
                                <span onclick="toggleEyeIcon(this, 'clientLoginMask', 'clientLoginReal')" class="eye-icon">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-eye-slash" viewBox="0 0 16 16">
                                        <path d="M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7 7 0 0 0-2.79.588l.77.771A6 6 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755q-.247.248-.517.486z"/>
                                        <path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829"/>
                                        <path d="M3.35 5.47q-.27.24-.518.487A13 13 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7 7 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.708 12 12z"/>
                                    </svg>
                                </span>
                            </div>
                        </div>
                        <div class="info-row">
                            <div class="info-label"><span class="lang-ja">アカウント状態</span><span class="lang-en hidden">Status</span></div>
                            <div class="info-value"><span class="badge badge-yes">Active</span></div>
                        </div>
                        <div class="note-text">
                            * <span class="lang-ja">情報を編集するには管理者に連絡してください</span><span class="lang-en hidden">To edit info contact admin</span>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="table-card">
                <div class="stack-sm" style="margin-bottom: 1rem;">
                    <div style="display: flex; gap: 0.5rem; align-items: center;">
                        <h3 style="margin: 0;"><span class="lang-ja">ユーザーリスト</span><span class="lang-en hidden">User List</span></h3>
                        <button onclick="addNewUser()" class="btn btn-success" style="display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.5rem 1rem;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-person-plus" viewBox="0 0 16 16">
                                <path d="M6 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6m2-3a2 2 0 1 1-4 0 2 2 0 0 1 4 0m4 8c0 1-1 1-1 1H1s-1 0-1-1 1-4 6-4 6 3 6 4m-1-.004c-.001-.246-.154-.986-.832-1.664C9.516 10.68 8.289 10 6 10s-3.516.68-4.168 1.332c-.678.678-.83 1.418-.832 1.664z"/>
                                <path fill-rule="evenodd" d="M13.5 5a.5.5 0 0 1 .5.5V7h1.5a.5.5 0 0 1 0 1H14v1.5a.5.5 0 0 1-1 0V8h-1.5a.5.5 0 0 1 0-1H13V5.5a.5.5 0 0 1 .5-.5"/>
                            </svg>
                            <span class="lang-ja">新規ユーザー</span>
                            <span class="lang-en hidden">Add User</span>
                        </button>
                    </div>
                    <input type="text" placeholder="Search..." id="searchInput" onkeyup="filterTable(this)" style="padding: 0.5rem; border: 1px solid #ddd; border-radius: 4px;">
                </div>

                <table id="userTable">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th><span class="lang-ja">ユーザー名</span><span class="lang-en hidden">Username</span></th>
                            <th><span class="lang-ja">メールアドレス</span><span class="lang-en hidden">Email</span></th>
                            <th>NFC-ID</th>
                            <th><span class="lang-ja">更新日</span><span class="lang-en hidden">Updated</span></th>
                            <th><span class="lang-ja">NFC</span><span class="lang-en hidden">NFC</span></th>
                            <th><span class="lang-ja">QR</span><span class="lang-en hidden">QR</span></th>
                            <th><span class="lang-ja">夜勤</span><span class="lang-en hidden">Overnight</span></th>
                            <th><span class="lang-ja">操作</span><span class="lang-en hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><?= (int)$r['id'] ?></td>
                            <td><?= htmlspecialchars($r['username']) ?></td>
                            <td>
                                <span id="mail<?= $r['id'] ?>m" class="masked-text">•••••••</span>
                                <span id="mail<?= $r['id'] ?>r" class="hidden"><?= htmlspecialchars($r['email']) ?></span>
                                <span onclick="toggleEyeIcon(this, 'mail<?= $r['id'] ?>m', 'mail<?= $r['id'] ?>r')" class="eye-icon">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-eye-slash" viewBox="0 0 16 16">
                                        <path d="M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7 7 0 0 0-2.79.588l.77.771A6 6 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755q-.247.248-.517.486z"/>
                                        <path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829"/>
                                        <path d="M3.35 5.47q-.27.24-.518.487A13 13 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7 7 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.708 12 12z"/>
                                    </svg>
                                </span>
                            </td>
                            <td>
                                <span id="nfc<?= $r['id'] ?>m" class="masked-text">••••</span>
                                <span id="nfc<?= $r['id'] ?>r" class="hidden"><?= htmlspecialchars($r['nfc_id']) ?></span>
                                <span onclick="toggleEyeIcon(this, 'nfc<?= $r['id'] ?>m', 'nfc<?= $r['id'] ?>r')" class="eye-icon">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-eye-slash" viewBox="0 0 16 16">
                                        <path d="M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7 7 0 0 0-2.79.588l.77.771A6 6 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755q-.247.248-.517.486z"/>
                                        <path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829"/>
                                        <path d="M3.35 5.47q-.27.24-.518.487A13 13 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7 7 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.708 12 12z"/>
                                    </svg>
                                </span>
                            </td>
                            <td><?= htmlspecialchars($r['updated_at']) ?></td>
                            <td><span class="badge badge-<?= $r['nfc_access'] ? 'yes' : 'no' ?>"><?= $r['nfc_access'] ? 'ON' : 'OFF' ?></span></td>
                            <td><span class="badge badge-<?= $r['qr_access'] ? 'yes' : 'no' ?>"><?= $r['qr_access'] ? 'ON' : 'OFF' ?></span></td>
                            <td><span class="badge badge-<?= $r['can_work_overnight'] ? 'yes' : 'no' ?>"><?= $r['can_work_overnight'] ? 'Yes' : 'No' ?></span></td>
                            <td style="display: flex; gap: 0.25rem;">
                                <button class="btn btn-secondary" style="padding: 2px 6px; font-size: 0.8rem;" onclick="editUser(<?= $r['id'] ?>)">
                                    <span class="lang-ja">編集</span><span class="lang-en hidden">Edit</span>
                                </button>
                                <button class="btn btn-danger" style="padding: 2px 6px; font-size: 0.8rem;" onclick="deleteUser(<?= $r['id'] ?>, '<?= htmlspecialchars($r['username'], ENT_QUOTES) ?>')">
                                    <span class="lang-ja">削除</span><span class="lang-en hidden">Delete</span>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Add User Modal -->
    <div class="modal fade" id="addUserModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form id="addUserForm" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <span class="lang-ja">新規ユーザー追加</span>
                        <span class="lang-en hidden">Add New User</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?php if (is_client()): ?>
                        <!-- Client is logged in: auto-assign their company, don't show dropdown -->
                        <input type="hidden" name="client_id" value="<?= (int)current_client()['id'] ?>">
                    <?php else: ?>
                        <!-- Admin is logged in: show company dropdown -->
                        <div class="mb-3">
                            <label class="form-label">
                                <span class="lang-ja">クライアント</span>
                                <span class="lang-en hidden">Client</span>
                            </label>
                            <select class="form-control" name="client_id" id="add_client_id" required>
                                <option value="">選択してください</option>
                                <?php
                                $clientsStmt = $pdo->query("SELECT id, name FROM clients ORDER BY name");
                                while ($client = $clientsStmt->fetch()):
                                ?>
                                    <option value="<?= $client['id'] ?>"><?= htmlspecialchars($client['name']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label">
                            <span class="lang-ja">ユーザー名</span>
                            <span class="lang-en hidden">Username</span>
                        </label>
                        <input type="text" class="form-control" name="username" id="add_username" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">
                            <span class="lang-ja">メールアドレス</span>
                            <span class="lang-en hidden">Email</span>
                        </label>
                        <input type="email" class="form-control" name="email" id="add_email" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">NFC-ID</label>
                        <div style="display: flex; gap: 0.5rem;">
                            <input type="text" class="form-control" name="nfc_id" id="add_nfc_id" required>
                            <button type="button" onclick="generateNfcId()" class="btn btn-secondary" style="white-space: nowrap;">
                                <span class="lang-ja">自動生成</span>
                                <span class="lang-en hidden">Generate</span>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <span class="lang-ja">キャンセル</span>
                        <span class="lang-en hidden">Cancel</span>
                    </button>
                    <button type="submit" class="btn btn-primary">
                        <span class="lang-ja">追加</span>
                        <span class="lang-en hidden">Add</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div class="modal fade" id="editUserModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form id="editUserForm" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <span class="lang-ja">ユーザー編集</span>
                        <span class="lang-en hidden">Edit User</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="edit_user_id">
                    <input type="hidden" name="nfc_settings" id="edit_nfc_settings">

                    <?php if (is_client()): ?>
                        <!-- Client is logged in: client_id is fixed, don't allow changes -->
                        <input type="hidden" name="client_id" id="edit_client_id">
                    <?php else: ?>
                        <!-- Admin is logged in: allow changing company (rare, but possible) -->
                        <div class="mb-3">
                            <label class="form-label">
                                <span class="lang-ja">クライアント</span>
                                <span class="lang-en hidden">Client</span>
                            </label>
                            <select class="form-control" name="client_id" id="edit_client_id" required>
                                <?php
                                $clientsStmt2 = $pdo->query("SELECT id, name FROM clients ORDER BY name");
                                while ($client = $clientsStmt2->fetch()):
                                ?>
                                    <option value="<?= $client['id'] ?>"><?= htmlspecialchars($client['name']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label">
                            <span class="lang-ja">ユーザー名</span>
                            <span class="lang-en hidden">Username</span>
                        </label>
                        <input type="text" class="form-control" name="username" id="edit_username" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">
                            <span class="lang-ja">メールアドレス</span>
                            <span class="lang-en hidden">Email</span>
                        </label>
                        <input type="email" class="form-control" name="email" id="edit_email" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">NFC-ID</label>
                        <input type="text" class="form-control" name="nfc_id" id="edit_nfc_id" readonly>
                    </div>
                    <div class="mb-3">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" name="can_work_overnight" id="edit_can_work_overnight" value="1">
                            <label class="form-check-label" for="edit_can_work_overnight">
                                <span class="lang-ja">夜勤シフト可能</span>
                                <span class="lang-en hidden">Can Work Overnight Shifts</span>
                            </label>
                            <div class="form-text">
                                <span class="lang-ja">チェックすると、このユーザーは1日目にチェックインし、翌日にチェックアウトできます</span>
                                <span class="lang-en hidden">If checked, user can check-in one day and check-out the next day</span>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">
                            <span class="lang-ja">アクセス権限</span>
                            <span class="lang-en hidden">Access Permissions</span>
                        </label>
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" name="nfc_access" id="edit_nfc_access" value="1">
                            <label class="form-check-label" for="edit_nfc_access">
                                <span class="lang-ja">NFCカードアクセス</span>
                                <span class="lang-en hidden">NFC Card Access</span>
                            </label>
                        </div>
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" name="qr_access" id="edit_qr_access" value="1">
                            <label class="form-check-label" for="edit_qr_access">
                                <span class="lang-ja">QRコードアクセス</span>
                                <span class="lang-en hidden">QR Code Access</span>
                            </label>
                        </div>
                        <small class="form-text text-muted">
                            <span class="lang-ja">※無効にすると該当方法でのチェックイン/アウトができなくなります</span>
                            <span class="lang-en hidden">Disabling will prevent check-in/out via that method</span>
                        </small>
                    </div>
                    <div class="mb-3">
                        <button type="button" class="btn btn-warning btn-sm w-100" onclick="confirmRegenerateProvisionCodes()">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" style="margin-right: 5px;">
                                <path d="M11.534 7h3.932a.25.25 0 0 1 .192.41l-1.966 2.36a.25.25 0 0 1-.384 0l-1.966-2.36a.25.25 0 0 1 .192-.41zm-11 2h3.932a.25.25 0 0 0 .192-.41L2.692 6.23a.25.25 0 0 0-.384 0L.342 8.59A.25.25 0 0 0 .534 9z"/>
                                <path fill-rule="evenodd" d="M8 3c-1.552 0-2.94.707-3.857 1.818a.5.5 0 1 1-.771-.636A6.002 6.002 0 0 1 13.917 7H12.9A5.002 5.002 0 0 0 8 3zM3.1 9a5.002 5.002 0 0 0 8.757 2.182.5.5 0 1 1 .771.636A6.002 6.002 0 0 1 2.083 9H3.1z"/>
                            </svg>
                            <span class="lang-ja">QR/NFCコード再生成</span>
                            <span class="lang-en hidden">Regenerate QR/NFC Codes</span>
                        </button>
                        <small class="form-text text-danger">
                            <span class="lang-ja">⚠️ 再生成すると既存のデバイス/カードは使用不可になります</span>
                            <span class="lang-en hidden">⚠️ Regeneration will invalidate existing devices/cards</span>
                        </small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <span class="lang-ja">キャンセル</span>
                        <span class="lang-en hidden">Cancel</span>
                    </button>
                    <button type="submit" class="btn btn-primary">
                        <span class="lang-ja">保存</span>
                        <span class="lang-en hidden">Save</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        // Notification Ribbon System
        function showNotification(message, type = 'info', duration = 4000) {
            const ribbon = document.getElementById('notification-ribbon');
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

        // Language Toggle (from test.html)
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

        // Client Card Accordion (from test.html)
        function toggleClientCard() {
            const body = document.getElementById('clientBody');
            const chevron = document.getElementById('clientChevron');
            body.classList.toggle('open');
            chevron.classList.toggle('rotate');
        }

        // Toggle Eye Icon and Text Visibility (from test.html)
        function toggleEyeIcon(eyeElement, maskId, realId) {
            const mask = document.getElementById(maskId);
            const real = document.getElementById(realId);
            const svg = eyeElement.querySelector('svg');

            // Toggle visibility
            if (mask.classList.contains('hidden')) {
                mask.classList.remove('hidden');
                real.classList.add('hidden');
                // Change to slashed eye
                svg.innerHTML = `<path d="M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7 7 0 0 0-2.79.588l.77.771A6 6 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755q-.247.248-.517.486z"/><path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829"/><path d="M3.35 5.47q-.27.24-.518.487A13 13 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7 7 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.708 12 12z"/>`;
            } else {
                mask.classList.add('hidden');
                real.classList.remove('hidden');
                // Change to open eye
                svg.innerHTML = `<path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z"/><path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>`;
            }
        }

        // Search Filter (from test.html)
        function filterTable(input) {
            const filter = input.value.toUpperCase();
            const table = document.getElementById("userTable");
            const tr = table.getElementsByTagName("tr");

            // Loop through all table rows (skipping header)
            for (let i = 1; i < tr.length; i++) {
                const tds = tr[i].getElementsByTagName("td");
                let txtValue = "";
                // Check Name (index 1) or Email (index 2)
                if (tds.length > 2) {
                    txtValue = tds[1].textContent + tds[2].textContent;
                    if (txtValue.toUpperCase().indexOf(filter) > -1) {
                        tr[i].style.display = "";
                    } else {
                        tr[i].style.display = "none";
                    }
                }
            }
        }

        function addNewUser() {
            // Clear form fields
            document.getElementById('add_username').value = '';
            document.getElementById('add_email').value = '';
            document.getElementById('add_nfc_id').value = '';

            // Only clear client dropdown if it exists (admin view)
            const clientDropdown = document.getElementById('add_client_id');
            if (clientDropdown) {
                clientDropdown.value = '';
            }

            // Show modal
            const modal = new bootstrap.Modal(document.getElementById('addUserModal'));
            modal.show();
        }

        async function generateNfcId() {
            try {
                const res = await fetch('user_nfc_generate.php');
                const data = await res.json();

                if (data.nfc_id) {
                    document.getElementById('add_nfc_id').value = data.nfc_id;
                } else {
                    showNotification('NFC-IDの生成に失敗しました', 'error');
                }
            } catch (e) {
                console.error('Failed to generate NFC ID:', e);
                showNotification('NFC-IDの生成に失敗しました', 'error');
            }
        }

        // Handle add user form submission
        document.getElementById('addUserForm').addEventListener('submit', async (e) => {
            e.preventDefault();

            const formData = new FormData(e.target);
            const res = await fetch('user_save.php', {
                method: 'POST',
                body: formData
            });

            const result = await res.text();
            showNotification(result, res.ok ? 'success' : 'error');

            const modal = bootstrap.Modal.getInstance(document.getElementById('addUserModal'));
            modal.hide();
            location.reload();
        });

        async function editUser(userId) {
            // Fetch fresh data from server to ensure we have the most current information
            try {
                const res = await fetch(`user_get.php?id=${userId}`);

                if (!res.ok) {
                    throw new Error('Failed to fetch user data');
                }

                const user = await res.json();

                // Populate modal fields with fresh data from database
                document.getElementById('edit_user_id').value = user.id;
                document.getElementById('edit_username').value = user.username;
                document.getElementById('edit_email').value = user.email;
                document.getElementById('edit_nfc_id').value = user.nfc_id || '';
                document.getElementById('edit_nfc_settings').value = user.nfc_settings || '';

                // Set overnight checkbox
                document.getElementById('edit_can_work_overnight').checked = user.can_work_overnight == 1;

                // Set access control checkboxes
                document.getElementById('edit_nfc_access').checked = user.nfc_access == 1;
                document.getElementById('edit_qr_access').checked = user.qr_access == 1;

                // Set client_id (could be hidden input or dropdown depending on user role)
                const clientField = document.getElementById('edit_client_id');
                if (clientField) {
                    clientField.value = user.client_id || '';
                }

                // Show modal
                const modal = new bootstrap.Modal(document.getElementById('editUserModal'));
                modal.show();
            } catch (e) {
                console.error('Failed to fetch user data:', e);
                showNotification('ユーザー情報の取得に失敗しました。もう一度お試しください。', 'error');
            }
        }

        // Handle edit form submission
        document.getElementById('editUserForm').addEventListener('submit', async (e) => {
            e.preventDefault();

            const formData = new FormData(e.target);
            const res = await fetch('user_save.php', {
                method: 'POST',
                body: formData
            });

            const result = await res.text();
            showNotification(result, res.ok ? 'success' : 'error');

            const modal = bootstrap.Modal.getInstance(document.getElementById('editUserModal'));
            modal.hide();
            location.reload();
        });

        // Delete user function
        async function deleteUser(userId, username) {
            const confirmed = confirm(`本当に「${username}」を削除しますか？\n\nこの操作は元に戻せません。`);

            if (!confirmed) {
                return;
            }

            try {
                const res = await fetch('user_delete.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `id=${userId}`
                });

                const result = await res.text();
                showNotification(result, res.ok ? 'success' : 'error');

                if (res.ok) {
                    location.reload();
                }
            } catch (e) {
                console.error('Failed to delete user:', e);
                showNotification('ユーザー削除に失敗しました。もう一度お試しください。', 'error');
            }
        }

        function confirmRegenerateProvisionCodes() {
            const confirmed = confirm(
                '⚠️ 警告: この操作により、既存のQRアプリ/NFCカードは無効化されます。\n\n' +
                'ユーザーは新しいQRコードをスキャンするか、新しいNFCカードを発行する必要があります。\n\n' +
                '続行しますか？'
            );

            if (!confirmed) {
                return;
            }

            // Double confirmation for safety
            const doubleConfirm = confirm(
                '本当によろしいですか？\n\n' +
                'この操作は元に戻せません。'
            );

            if (doubleConfirm) {
                regenerateProvisionCodes();
            }
        }

        async function regenerateProvisionCodes() {
            const userId = document.getElementById('edit_user_id').value;

            try {
                const res = await fetch('user_regenerate_codes.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `id=${userId}`
                });

                const result = await res.text();
                showNotification(result, res.ok ? 'success' : 'error');

                if (res.ok) {
                    // Refresh modal data
                    editUser(userId);
                }
            } catch (e) {
                console.error('Failed to regenerate codes:', e);
                showNotification('コード再生成に失敗しました。もう一度お試しください。', 'error');
            }
        }
    </script>
</body>
</html>
