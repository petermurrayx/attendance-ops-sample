<?php
require __DIR__ . '/../config.php';
session_start();
unset($_SESSION['client']);
header('Location: /game/NFC/attendance-ops-sample/public/client_login.php');
