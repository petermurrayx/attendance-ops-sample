<?php
header('Content-Type: text/plain; charset=utf-8');
echo "--- _SERVER ---\n";
foreach (['HTTP_AUTHORIZATION','REDIRECT_HTTP_AUTHORIZATION','Authorization'] as $k) {
  echo "$k: ".($_SERVER[$k] ?? '(none)')."\n";
}
echo "\n--- getallheaders() ---\n";
if (function_exists('getallheaders')) {
  foreach (getallheaders() as $k=>$v) {
    echo "$k: $v\n";
  }
} else {
  echo "(getallheaders not available)\n";
}
