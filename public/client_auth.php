<?php
require __DIR__ . '/../config.php';
session_start();

function current_admin() { return $_SESSION['admin'] ?? null; }
function current_client() { return $_SESSION['client'] ?? null; }
function is_admin() { return !!current_admin(); }
function is_client() { return !!current_client(); }

function require_client_login() {
  if (!current_client()) {
    $next = urlencode($_SERVER['REQUEST_URI'] ?? '/game/NFC/attendance-ops-sample/public/users_ui.php');
    header('Location: /game/NFC/attendance-ops-sample/public/client_login.php?next='.$next);
    exit;
  }
}

/** Allow either admin or client */
function require_any_login() {
  if (!current_admin() && !current_client()) {
    $next = urlencode($_SERVER['REQUEST_URI'] ?? '/game/NFC/attendance-ops-sample/public/users_ui.php');
    header('Location: /game/NFC/attendance-ops-sample/public/client_login.php?next='.$next);
    exit;
  }
}
