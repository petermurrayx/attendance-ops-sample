<?php
require __DIR__ . '/../config.php';
session_start();
$pdo = db();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $email = trim($_POST['email'] ?? '');
  $pw    = $_POST['password'] ?? '';

  $st = $pdo->prepare("SELECT id, name, login_email, password_hash FROM clients WHERE login_email = :e LIMIT 1");
  $st->execute([':e' => $email]);
  $c  = $st->fetch();

  if ($c && !empty($c['password_hash']) && password_verify($pw, $c['password_hash'])) {
    $_SESSION['client'] = ['id' => (int)$c['id'], 'name' => $c['name'], 'email' => $c['login_email']];
    $pdo->prepare("UPDATE clients SET last_login = NOW() WHERE id = :id")->execute([':id' => $c['id']]);
    $next = $_GET['next'] ?? 'users_ui.php';
    header("Location: " . $next); exit;
  } else {
    $error = 'メールまたはパスワードが正しくありません。';
  }
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Management System</title>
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

        /* --- 1. LOGIN PAGE (Relaxing Animation) --- */
        .animated-bg {
            background: linear-gradient(-45deg, rgb(30, 85, 227),#ffffff, rgb(24, 68, 181), rgb(60, 110, 240), #ffffff);
            background-size: 400% 400%;
            animation: gradientBG 15s ease infinite;
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        @keyframes gradientBG {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }

        .login-card {
            background: rgba(255, 255, 255, 0.95);
            padding: 2.5rem;
            border-radius: 16px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
            width: 100%;
            max-width: 400px;
            backdrop-filter: blur(5px);
        }

        /* --- UI COMPONENTS --- */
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
        .btn-secondary { background-color: #6b7280; color: white; }

        .form-input {
            width: 100%;
            padding: 0.6rem;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            margin-bottom: 1rem;
        }

        .password-input-wrapper {
            position: relative;
            display: block;
            margin-bottom: 1rem;
        }

        .password-input-wrapper .form-input {
            padding-right: 2.5rem;
            margin-bottom: 0;
        }

        .password-input-wrapper .eye-icon {
            position: absolute;
            right: 0.75rem;
            top: 0.65rem;
            margin-left: 0;
        }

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

    <div id="loginPage" class="animated-bg">
        <div class="login-card">
            <div style="text-align: right; margin-bottom: 1rem;">
                <button onclick="toggleLang()" class="btn btn-secondary" style="font-size: 0.8rem; padding: 2px 8px;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-translate" viewBox="0 0 16 16">
                        <path d="M4.545 6.714 4.11 8H3l1.862-5h1.284L8 8H6.833l-.435-1.286zm1.634-.736L5.5 3.956h-.049l-.679 2.022z"/>
                        <path d="M0 2a2 2 0 0 1 2-2h7a2 2 0 0 1 2 2v3h3a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-3H2a2 2 0 0 1-2-2zm2-1a1 1 0 0 0-1 1v7a1 1 0 0 0 1 1h7a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1zm7.138 9.995q.289.451.63.846c-.748.575-1.673 1.001-2.768 1.292.178.217.451.635.555.867 1.125-.359 2.08-.844 2.886-1.494.777.665 1.739 1.165 2.93 1.472.133-.254.414-.673.629-.89-1.125-.253-2.057-.694-2.82-1.284.681-.747 1.222-1.651 1.621-2.757H14V8h-3v1.047h.765c-.318.844-.74 1.546-1.272 2.13a6 6 0 0 1-.415-.492 2 2 0 0 1-.94.31"/>
                    </svg> EN / 日本語
                </button>
            </div>

            <div class="text-center" style="margin-bottom: 2rem;">
                <h1 style="font-size: 1.8rem; font-weight: bold; margin-bottom: 0.5rem;">
                    <span class="lang-ja">ログイン</span><span class="lang-en hidden">Login</span>
                </h1>
                <p style="color: #6b7280;">Client Management System</p>
            </div>

            <?php if ($error): ?>
                <div style="background-color: #fee2e2; color: #991b1b; padding: 0.75rem; border-radius: 6px; margin-bottom: 1rem;">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="post">
                <label style="display:block; margin-bottom: 0.5rem; font-weight: bold;">
                    <span class="lang-ja">メールアドレス</span><span class="lang-en hidden">Email Address</span>
                </label>
                <input type="email" name="email" class="form-input" required placeholder="admin@client.com">

                <label style="display:block; margin-bottom: 0.5rem; font-weight: bold;">
                    <span class="lang-ja">パスワード</span><span class="lang-en hidden">Password</span>
                </label>
                <div class="password-input-wrapper">
                    <input type="password" id="loginPassword" name="password" class="form-input" required>
                    <span onclick="togglePasswordVisibility()" class="eye-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-eye-slash" viewBox="0 0 16 16">
                            <path d="M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7 7 0 0 0-2.79.588l.77.771A6 6 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755q-.247.248-.517.486z"/>
                            <path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829"/>
                            <path d="M3.35 5.47q-.27.24-.518.487A13 13 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7 7 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.708 12 12z"/>
                        </svg>
                    </span>
                </div>

                <button type="submit" class="btn btn-primary w-full" style="padding: 0.75rem; margin-bottom: 1rem;">
                    <span class="lang-ja">ログイン</span><span class="lang-en hidden">Login</span>
                </button>
            </form>

            <div class="text-center" style="font-size: 0.9rem;">
                <a href="#" style="color: #2563eb; display: block; margin-bottom: 0.5rem;" onclick="showNotification('パスワードリセット機能は近日実装予定です', 'info'); return false;">
                    <span class="lang-ja">パスワードを忘れた方</span><span class="lang-en hidden">Forgot Password?</span>
                </a>
                <a href="#" style="color: #2563eb;" onclick="showNotification('管理者への連絡: support@example.com', 'info'); return false;">
                    <span class="lang-ja">管理者に連絡</span><span class="lang-en hidden">Contact Admin Support</span>
                </a>
            </div>
        </div>
    </div>

    <script>
        // Notification Ribbon System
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

        // --- Language Toggle (from test.html) ---
        let isEnglish = false;
        function toggleLang() {
            isEnglish = !isEnglish;
            const jaEls = document.querySelectorAll('.lang-ja');
            const enEls = document.querySelectorAll('.lang-en');

            jaEls.forEach(el => el.classList.toggle('hidden', isEnglish));
            enEls.forEach(el => el.classList.toggle('hidden', !isEnglish));
        }

        // Toggle Password Visibility (from test.html)
        function togglePasswordVisibility() {
            const passwordField = document.getElementById('loginPassword');
            const eyeIcon = document.querySelector('#loginPage .eye-icon');
            const svg = eyeIcon.querySelector('svg');

            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                // Change to open eye
                svg.innerHTML = `<path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z"/><path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>`;
            } else {
                passwordField.type = 'password';
                // Change to slashed eye
                svg.innerHTML = `<path d="M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7 7 0 0 0-2.79.588l.77.771A6 6 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755q-.247.248-.517.486z"/><path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829"/><path d="M3.35 5.47q-.27.24-.518.487A13 13 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7 7 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.708 12 12z"/>`;
            }
        }
    </script>
</body>
</html>
