<?php
$pw = $_GET['pw'] ?? '';
if ($pw === '') { echo "Add ?pw=YourSecret"; exit; }
echo password_hash($pw, PASSWORD_DEFAULT);
