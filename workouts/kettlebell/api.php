<?php
require __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

function db() {
  static $pdo = null;
  if ($pdo === null) {
    $dsn = 'mysql:host=' . KB_DB_HOST . ';port=' . KB_DB_PORT . ';dbname=' . KB_DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, KB_DB_USER, KB_DB_PASS, [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
  }
  return $pdo;
}
function out($data) { echo json_encode($data); exit; }
function fail($msg, $code = 400) { http_response_code($code); out(['ok' => false, 'error' => $msg]); }

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) fail('Invalid request.');
$action = isset($in['action']) ? $in['action'] : '';
$token = isset($in['token']) ? (string)$in['token'] : '';

function user_from_token($token) {
  if (strlen($token) !== 64) return null;
  $st = db()->prepare('SELECT u.id, u.email, u.name FROM kb_tokens t JOIN kb_users u ON u.id = t.user_id WHERE t.token = ?');
  $st->execute([$token]);
  $u = $st->fetch();
  return $u ?: null;
}

try {
  if ($action === 'requestreset') {
    $email = strtolower(trim(isset($in['email']) ? $in['email'] : ''));
    db()->exec("CREATE TABLE IF NOT EXISTS kb_resets (
      token VARCHAR(64) PRIMARY KEY,
      user_id INT NOT NULL,
      expires DATETIME NOT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      INDEX (user_id)
    ) ENGINE=InnoDB");
    $st = db()->prepare('SELECT id FROM kb_users WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();
    if ($u) {
      $t = bin2hex(random_bytes(32));
      $st = db()->prepare('INSERT INTO kb_resets (token, user_id, expires) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))');
      $st->execute([$t, $u['id']]);
      $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
      $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'www.hcervantes.com';
      $link = $scheme . '://' . $host . dirname($_SERVER['SCRIPT_NAME']) . '/reset.html?email=' . urlencode($email) . '&token=' . $t;
      $subject = 'Your workout site password reset';
      $body = "Hi!\n\nSomeone (hopefully you) asked to reset the password for " . $email . ".\n\nOpen this link within one hour to choose a new password:\n" . $link . "\n\nIf you didn't request this, you can ignore this email.";
      $headers = 'From: no-reply@hcervantes.com' . "\r\n" . 'Content-Type: text/plain; charset=utf-8';
      @mail($email, $subject, $body, $headers);
    }
    out(['ok' => true]); // same response either way, so nobody can probe which emails exist
  }

  if ($action === 'doreset') {
    $email = strtolower(trim(isset($in['email']) ? $in['email'] : ''));
    $rtoken = isset($in['reset_token']) ? (string)$in['reset_token'] : '';
    $password = (string)(isset($in['password']) ? $in['password'] : '');
    if (strlen($password) < 6) fail('Password must be at least 6 characters.');
    $st = db()->prepare('SELECT r.user_id FROM kb_resets r JOIN kb_users u ON u.id = r.user_id WHERE r.token = ? AND u.email = ? AND r.expires > NOW()');
    $st->execute([$rtoken, $email]);
    $u = $st->fetch();
    if (!$u) fail('This reset link is invalid or has expired. Request a new one.');
    $st = db()->prepare('UPDATE kb_users SET pass_hash = ? WHERE id = ?');
    $st->execute([password_hash($password, PASSWORD_DEFAULT), $u['user_id']]);
    $st = db()->prepare('DELETE FROM kb_resets WHERE token = ?');
    $st->execute([$rtoken]);
    $st = db()->prepare('DELETE FROM kb_tokens WHERE user_id = ?');
    $st->execute([$u['user_id']]);
    out(['ok' => true]);
  }

  if ($action === 'signup') {
    $email = strtolower(trim(isset($in['email']) ? $in['email'] : ''));
    $password = (string)(isset($in['password']) ? $in['password'] : '');
    $name = trim(isset($in['name']) ? $in['name'] : '') ?: explode('@', $email)[0];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Please enter a valid email.');
    if (strlen($password) < 6) fail('Password must be at least 6 characters.');
    $st = db()->prepare('SELECT id FROM kb_users WHERE email = ?');
    $st->execute([$email]);
    if ($st->fetch()) fail('An account with that email already exists. Sign in instead.');
    $st = db()->prepare('INSERT INTO kb_users (email, name, pass_hash) VALUES (?, ?, ?)');
    $st->execute([$email, $name, password_hash($password, PASSWORD_DEFAULT)]);
    $t = bin2hex(random_bytes(32));
    $st = db()->prepare('INSERT INTO kb_tokens (token, user_id) VALUES (?, ?)');
    $st->execute([$t, db()->lastInsertId()]);
    out(['ok' => true, 'token' => $t, 'name' => $name]);
  }

  if ($action === 'signin') {
    $email = strtolower(trim(isset($in['email']) ? $in['email'] : ''));
    $password = (string)(isset($in['password']) ? $in['password'] : '');
    $st = db()->prepare('SELECT id, name, pass_hash FROM kb_users WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();
    if (!$u || !password_verify($password, $u['pass_hash'])) fail('Wrong email or password.', 401);
    $t = bin2hex(random_bytes(32));
    $st = db()->prepare('INSERT INTO kb_tokens (token, user_id) VALUES (?, ?)');
    $st->execute([$t, $u['id']]);
    out(['ok' => true, 'token' => $t, 'name' => $u['name']]);
  }

  if ($action === 'signout') {
    if ($token !== '') {
      $st = db()->prepare('DELETE FROM kb_tokens WHERE token = ?');
      $st->execute([$token]);
    }
    out(['ok' => true]);
  }

  $user = user_from_token($token);
  if (!$user) fail('Not signed in.', 401);

  if ($action === 'getdata') {
    $st = db()->prepare('SELECT id, log_date AS date, ex, w, reps FROM kb_lifts WHERE user_id = ? ORDER BY id DESC');
    $st->execute([$user['id']]);
    $logs = $st->fetchAll();
    $st = db()->prepare('SELECT id, log_date AS date, w FROM kb_weighins WHERE user_id = ? ORDER BY log_date ASC, id ASC');
    $st->execute([$user['id']]);
    $bws = $st->fetchAll();
    out(['ok' => true, 'name' => $user['name'], 'logs' => $logs, 'weighins' => $bws]);
  }

  if ($action === 'addlog') {
    $ex = trim(isset($in['ex']) ? $in['ex'] : '');
    $w = isset($in['w']) ? (float)$in['w'] : 0;
    $reps = isset($in['reps']) && $in['reps'] !== '' ? (string)$in['reps'] : '';
    $date = date('Y-m-d');
    if ($ex === '' || $w <= 0) fail('Invalid entry.');
    $st = db()->prepare('INSERT INTO kb_lifts (user_id, log_date, ex, w, reps) VALUES (?, ?, ?, ?, ?)');
    $st->execute([$user['id'], $date, $ex, $w, $reps]);
    out(['ok' => true, 'id' => (int)db()->lastInsertId()]);
  }

  if ($action === 'dellog') {
    $st = db()->prepare('DELETE FROM kb_lifts WHERE id = ? AND user_id = ?');
    $st->execute([(int)$in['id'], $user['id']]);
    out(['ok' => true]);
  }

  if ($action === 'addbw') {
    $w = isset($in['w']) ? (float)$in['w'] : 0;
    $date = isset($in['date']) ? $in['date'] : date('Y-m-d');
    if ($w <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) fail('Invalid weigh-in.');
    $st = db()->prepare('INSERT INTO kb_weighins (user_id, log_date, w) VALUES (?, ?, ?)');
    $st->execute([$user['id'], $date, $w]);
    out(['ok' => true, 'id' => (int)db()->lastInsertId()]);
  }

  if ($action === 'delbw') {
    $st = db()->prepare('DELETE FROM kb_weighins WHERE id = ? AND user_id = ?');
    $st->execute([(int)$in['id'], $user['id']]);
    out(['ok' => true]);
  }

  fail('Unknown action.');
} catch (PDOException $e) {
  http_response_code(500);
  out(['ok' => false, 'error' => 'Database error: could not connect. Check db_credentials.php and run install.php once.']);
}
