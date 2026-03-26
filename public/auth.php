<?php
require __DIR__ . '/../config.php';
session_start();

function current_admin(){ return $_SESSION['admin'] ?? null; }
function require_login(){
  if (!current_admin()){
    $next = urlencode($_SERVER['REQUEST_URI'] ?? '/game/NFC/attendance-ops-sample/public/clients_ui.php');
    header('Location: /game/NFC/attendance-ops-sample/public/login.php?next='.$next);
    exit;
  }
}
