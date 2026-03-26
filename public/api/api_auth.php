
<?php
require __DIR__ . '/../../config.php';

function issue_token(int $clientId, string $role = 'client', string $ttl = '+30 days'): array {
  $raw   = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='); // URL-safe
  $hash  = hash('sha256', $raw);
  $pdo   = db();
  $exp   = (new DateTimeImmutable($ttl))->format('Y-m-d H:i:s');
  $stmt  = $pdo->prepare("INSERT INTO api_tokens (client_id, role, token_hash, expires_at) VALUES (:c,:r,:h,:e)");
  $stmt->execute([':c'=>$clientId, ':r'=>$role, ':h'=>$hash, ':e'=>$exp]);
  return ['token'=>$raw, 'expires_at'=>$exp];
}

function read_bearer_from_headers(): ?string {
  // Try all the common places/casings
  $candidates = [];

  // 1) Standard CGI var
  if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
    $candidates[] = $_SERVER['HTTP_AUTHORIZATION'];
  }
  // 2) Some Apache/FastCGI setups
  if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
    $candidates[] = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
  }
  // 3) Fallback to getallheaders (case-insensitive scan)
  if (function_exists('getallheaders')) {
    foreach (getallheaders() as $k => $v) {
      if (strcasecmp($k, 'Authorization') === 0 && !empty($v)) {
        $candidates[] = $v;
      }
    }
  }

  foreach ($candidates as $hdr) {
    if (preg_match('/Bearer\s+([A-Za-z0-9\-_]+)\s*$/', $hdr, $m)) {
      return $m[1]; // raw token
    }
  }
  return null;
}

function require_api_auth(array $opts = []): array {
  header('Access-Control-Allow-Origin: *');
  header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
  header('Access-Control-Allow-Headers: Content-Type, Authorization');
  if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

  $token = read_bearer_from_headers();
  if (!$token) {
    http_response_code(401);
    echo json_encode(['error' => 'missing_bearer']);
    exit;
  }

  $hash = hash('sha256', $token);
  $pdo  = db();

  $sql = "SELECT t.client_id, t.role, t.expires_at, t.revoked, c.name AS client_name
          FROM api_tokens t
          JOIN clients c ON c.id = t.client_id
          WHERE t.token_hash = :h LIMIT 1";
  $st = $pdo->prepare($sql);
  $st->execute([':h' => $hash]);
  $row = $st->fetch();

  if (!$row || (int)$row['revoked'] === 1 || strtotime($row['expires_at']) < time()) {
    http_response_code(401);
    echo json_encode(['error' => 'invalid_or_expired']);
    exit;
  }

  // touch last_seen
  $pdo->prepare("UPDATE api_tokens SET last_seen_at = NOW() WHERE token_hash = :h")
      ->execute([':h' => $hash]);

  return [
    'client_id'   => (int)$row['client_id'],
    'role'        => $row['role'],
    'client_name' => $row['client_name'],
    // optionally return the raw token if your endpoint needs to revoke it
    'raw_token'   => $token,
  ];
}
