<?php /* Modern shared layout */
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/';
$clientInfo = $_SESSION['client'] ?? null;
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <base href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>">
    <title><?= htmlspecialchars($title ?? 'NFC出退勤管理') ?></title>

    <!-- Bootstrap for modals and some components -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <!-- Modern UI -->
    <link rel="stylesheet" href="assets/css/modern-ui.css">

    <style>
        /* Page-specific overrides */
        body { background-color: #f3f4f6; }

        .main-content {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 1rem;
        }

        /* Table responsive improvements */
        .table-responsive { -webkit-overflow-scrolling: touch; }
        .table-compact th, .table-compact td {
            white-space: nowrap;
            font-size: 0.9rem;
            vertical-align: middle;
        }
        .truncate { max-width: 220px; overflow: hidden; text-overflow: ellipsis; }

        /* Attendance table sticky columns */
        .table-logs th:first-child, .table-logs td:first-child {
            position: sticky; left: 0; z-index: 2; background: #dae5f1;
        }
        .table-logs th:first-child { background:#0061AF; color:#fff; z-index:3; }
        .table-logs { white-space: nowrap; }
        .table-logs th, .table-logs td { vertical-align: middle; padding: .5rem .6rem; }

        @media (max-width: 576px) {
            .main-content { padding: 0 0.5rem; }
            .table-logs { font-size: 12px; }
            .table-logs th, .table-logs td { padding: .35rem .4rem; }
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
                <h2 style="font-weight: bold; font-size: 1.2rem; margin: 0;">NFC出退勤管理</h2>
                <div class="nav-links" style="display: flex; gap: 1rem;">
                    <a href="users_ui.php" class="btn btn-nav <?= ($active??'')==='users' ? 'active' : '' ?>">
                        <span class="lang-ja">ユーザー管理</span>
                        <span class="lang-en">Users</span>
                    </a>
                    <a href="attendance_ui.php" class="btn btn-nav <?= ($active??'')==='attendance' ? 'active' : '' ?>">
                        <span class="lang-ja">出退勤管理</span>
                        <span class="lang-en">Attendance</span>
                    </a>
                </div>
            </div>
            <div class="nav-actions" style="display: flex; gap: 0.5rem; align-items: center;">
                <button onclick="toggleLanguage('ja')" class="btn btn-nav" style="padding: 0.3rem 0.8rem;">日本語</button>
                <button onclick="toggleLanguage('en')" class="btn btn-nav" style="padding: 0.3rem 0.8rem;">EN</button>
                <a href="client_logout.php" class="btn btn-nav">
                    <span class="lang-ja">ログアウト</span>
                    <span class="lang-en">Logout</span>
                </a>
            </div>
            <button id="navMenuButton" class="nav-menu-btn" onclick="toggleNavMenu()" aria-expanded="false" aria-controls="navDropdown">
                <span class="lang-ja">メニュー</span>
                <span class="lang-en">Menu</span>
            </button>
        </div>
        <div id="navDropdown" class="nav-dropdown">
            <a href="users_ui.php" class="btn btn-nav <?= ($active??'')==='users' ? 'active' : '' ?>">
                <span class="lang-ja">ユーザー管理</span>
                <span class="lang-en">Users</span>
            </a>
            <a href="attendance_ui.php" class="btn btn-nav <?= ($active??'')==='attendance' ? 'active' : '' ?>">
                <span class="lang-ja">出退勤管理</span>
                <span class="lang-en">Attendance</span>
            </a>
            <button onclick="toggleLanguage('ja')" class="btn btn-nav">日本語</button>
            <button onclick="toggleLanguage('en')" class="btn btn-nav">EN</button>
            <a href="client_logout.php" class="btn btn-nav">
                <span class="lang-ja">ログアウト</span>
                <span class="lang-en">Logout</span>
            </a>
        </div>
    </nav>

    <!-- Main Content Area -->
    <div class="main-content">
        <?php if ($clientInfo && !isset($hideClientCard)): ?>
        <!-- Client Info Accordion -->
        <div class="client-card">
            <div class="client-header">
                <div>
                    <span style="font-size: 0.8rem; color: #6b7280; display: block;">
                        <span class="lang-ja">クライアント名</span>
                        <span class="lang-en">Client Name</span>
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
                            <span class="lang-en">Contact Email</span>
                        </div>
                        <div class="info-value"><?= htmlspecialchars($clientInfo['email']) ?></div>
                    </div>
                    <div class="info-row">
                        <div class="info-label">
                            <span class="lang-ja">アカウント状態</span>
                            <span class="lang-en">Status</span>
                        </div>
                        <div class="info-value"><span class="badge badge-yes">Active</span></div>
                    </div>
                    <div class="note-text">
                        * <span class="lang-ja">情報を編集するには管理者に連絡してください</span>
                        <span class="lang-en">To edit info contact admin</span>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?= $content ?? '' ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/ui-utils.js"></script>
</body>
</html>
