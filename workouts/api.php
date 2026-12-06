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
if (!is_array($in)) $in = $_GET; // allow simple GET requests (e.g. one-time admin claim)
if (!is_array($in)) fail('Invalid request.');
$action = isset($in['action']) ? $in['action'] : '';
$token = isset($in['token']) ? (string)$in['token'] : '';

function ensure_schema() {
  static $done = false;
  if ($done) return;
  $done = true;
  $pdo = db();
  $pdo->exec("CREATE TABLE IF NOT EXISTS kb_lifts (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, log_date DATE NOT NULL,
    ex VARCHAR(100) NOT NULL, w DECIMAL(6,2) NOT NULL, reps VARCHAR(10) NOT NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (user_id)
  ) ENGINE=InnoDB");
  $pdo->exec("CREATE TABLE IF NOT EXISTS kb_weighins (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, log_date DATE NOT NULL,
    w DECIMAL(6,2) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (user_id)
  ) ENGINE=InnoDB");
  $pdo->exec("CREATE TABLE IF NOT EXISTS kb_completions (
    user_id INT NOT NULL, prog VARCHAR(50) NOT NULL DEFAULT 'kettlebell', day_no TINYINT NOT NULL, item_no TINYINT NOT NULL,
    checked TINYINT NOT NULL DEFAULT 0, PRIMARY KEY (user_id, prog, day_no, item_no)
  ) ENGINE=InnoDB");
  $old = $pdo->query("SHOW COLUMNS FROM kb_completions LIKE 'prog'")->fetch();
  if (!$old) {
    $pdo->exec("CREATE TABLE kb_completions_new (
      user_id INT NOT NULL, prog VARCHAR(50) NOT NULL DEFAULT 'kettlebell', day_no TINYINT NOT NULL, item_no TINYINT NOT NULL,
      checked TINYINT NOT NULL DEFAULT 0, PRIMARY KEY (user_id, prog, day_no, item_no)
    ) ENGINE=InnoDB");
    $pdo->exec("INSERT IGNORE INTO kb_completions_new (user_id, prog, day_no, item_no, checked) SELECT user_id, 'kettlebell', day_no, item_no, checked FROM kb_completions");
    $pdo->exec("DROP TABLE kb_completions");
    $pdo->exec("RENAME TABLE kb_completions_new TO kb_completions");
  }
  $pdo->exec("CREATE TABLE IF NOT EXISTS kb_notes (
    user_id INT NOT NULL, note_date DATE NOT NULL, note TEXT,
    PRIMARY KEY (user_id, note_date)
  ) ENGINE=InnoDB");
  $pdo->exec("CREATE TABLE IF NOT EXISTS kb_resets (
    token VARCHAR(64) PRIMARY KEY, user_id INT NOT NULL, expires DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (user_id)
  ) ENGINE=InnoDB");
  $pdo->exec("CREATE TABLE IF NOT EXISTS kb_users (
    id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL UNIQUE, name VARCHAR(100) NOT NULL,
    pass_hash VARCHAR(255) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB");
  $pdo->exec("CREATE TABLE IF NOT EXISTS kb_visits (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, anon_id VARCHAR(64) NOT NULL DEFAULT '',
    page VARCHAR(50) NOT NULL DEFAULT 'index', visit_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (visit_date), INDEX (user_id), INDEX (anon_id)
  ) ENGINE=InnoDB");
  $cols = $pdo->query("SHOW COLUMNS FROM kb_users LIKE 'last_login'")->fetch();
  if (!$cols) $pdo->exec("ALTER TABLE kb_users ADD last_login DATETIME NULL");
  $cols = $pdo->query("SHOW COLUMNS FROM kb_users LIKE 'last_seen'")->fetch();
  if (!$cols) $pdo->exec("ALTER TABLE kb_users ADD last_seen DATETIME NULL");
  $cols = $pdo->query("SHOW COLUMNS FROM kb_users LIKE 'units'")->fetch();
  if (!$cols) $pdo->exec("ALTER TABLE kb_users ADD units VARCHAR(2) NOT NULL DEFAULT 'lb'");
  $cols = $pdo->query("SHOW COLUMNS FROM kb_users LIKE 'is_admin'")->fetch();
  if (!$cols) $pdo->exec("ALTER TABLE kb_users ADD is_admin TINYINT NOT NULL DEFAULT 0");
  $cols = $pdo->query("SHOW COLUMNS FROM kb_users LIKE 'workout'")->fetch();
  if (!$cols) $pdo->exec("ALTER TABLE kb_users ADD workout VARCHAR(50) NOT NULL DEFAULT 'kettlebell'");
}

function user_from_token($token) {
  if (strlen($token) !== 64) return null;
  $st = db()->prepare('SELECT u.id, u.email, u.name, u.units, u.is_admin, u.workout FROM kb_tokens t JOIN kb_users u ON u.id = t.user_id WHERE t.token = ?');
  $st->execute([$token]);
  $u = $st->fetch();
  return $u ?: null;
}

try {
  if ($action === 'requestreset') {
    ensure_schema();
    $email = strtolower(trim(isset($in['email']) ? $in['email'] : ''));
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
    out(['ok' => true]);
  }

  if ($action === 'doreset') {
    ensure_schema();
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
    ensure_schema();
    $email = strtolower(trim(isset($in['email']) ? $in['email'] : ''));
    $password = (string)(isset($in['password']) ? $in['password'] : '');
    $name = trim(isset($in['name']) ? $in['name'] : '') ?: explode('@', $email)[0];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Please enter a valid email.');
    if (strlen($password) < 6) fail('Password must be at least 6 characters.');
    $st = db()->prepare('SELECT id FROM kb_users WHERE email = ?');
    $st->execute([$email]);
    if ($st->fetch()) fail('An account with that email already exists. Sign in instead.');
    $count = (int)db()->query('SELECT COUNT(*) FROM kb_users')->fetchColumn();
    $isAdmin = $count === 0 ? 1 : 0; // first registered user is the site owner
    $st = db()->prepare('INSERT INTO kb_users (email, name, pass_hash, is_admin) VALUES (?, ?, ?, ?)');
    $st->execute([$email, $name, password_hash($password, PASSWORD_DEFAULT), $isAdmin]);
    $t = bin2hex(random_bytes(32));
    $st = db()->prepare('INSERT INTO kb_tokens (token, user_id) VALUES (?, ?)');
    $uid = db()->lastInsertId();
    $st->execute([$t, $uid]);
    $st = db()->prepare('UPDATE kb_users SET last_login = NOW(), last_seen = NOW() WHERE id = ?');
    $st->execute([$uid]);
    out(['ok' => true, 'token' => $t, 'name' => $name]);
  }

  if ($action === 'signin') {
    ensure_schema();
    $email = strtolower(trim(isset($in['email']) ? $in['email'] : ''));
    $password = (string)(isset($in['password']) ? $in['password'] : '');
    $st = db()->prepare('SELECT id, name, pass_hash FROM kb_users WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();
    if (!$u || !password_verify($password, $u['pass_hash'])) fail('Wrong email or password.', 401);
    $t = bin2hex(random_bytes(32));
    $st = db()->prepare('INSERT INTO kb_tokens (token, user_id) VALUES (?, ?)');
    $st->execute([$t, $u['id']]);
    $st = db()->prepare('UPDATE kb_users SET last_login = NOW(), last_seen = NOW() WHERE id = ?');
    $st->execute([$u['id']]);
    out(['ok' => true, 'token' => $t, 'name' => $u['name']]);
  }

  if ($action === 'signout') {
    if ($token !== '') {
      $st = db()->prepare('DELETE FROM kb_tokens WHERE token = ?');
      $st->execute([$token]);
    }
    out(['ok' => true]);
  }

  if ($action === 'claimadmin') {
    ensure_schema();
    $key = isset($in['key']) ? (string)$in['key'] : '';
    $email = strtolower(trim(isset($in['email']) ? $in['email'] : ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Please enter a valid email.');
    if ($key === '' || !hash_equals('hc-admin-claim-8f4d2b91c7a6', $key)) fail('Invalid admin key.', 403);
    $st = db()->prepare('UPDATE kb_users SET is_admin = 1 WHERE email = ?');
    $st->execute([$email]);
    out(['ok' => true, 'granted' => $st->rowCount() > 0]);
  }

  if ($action === 'trackvisit') {
    ensure_schema();
    $anon = isset($in['anon']) ? preg_replace('/[^a-z0-9]/', '', strtolower((string)$in['anon'])) : '';
    if (strlen($anon) > 32) $anon = substr($anon, 0, 32);
    $page = isset($in['page']) && preg_match('/^[a-z0-9-]{1,50}$/', (string)$in['page']) ? $in['page'] : 'index';
    $uid = null;
    if ($token !== '') { $u = user_from_token($token); if ($u) $uid = $u['id']; }
    $st = db()->prepare('INSERT INTO kb_visits (user_id, anon_id, page, visit_date) VALUES (?, ?, ?, CURDATE())');
    $st->execute([$uid, $anon, $page]);
    if ($uid) {
      $st = db()->prepare('UPDATE kb_users SET last_seen = NOW() WHERE id = ?');
      $st->execute([$uid]);
    }
    out(['ok' => true]);
  }

  ensure_schema();
  $user = user_from_token($token);
  if (!$user) fail('Not signed in.', 401);

  if ($action === 'getdata') {
    $st = db()->prepare('SELECT id, log_date AS date, ex, w, reps FROM kb_lifts WHERE user_id = ? ORDER BY id DESC');
    $st->execute([$user['id']]);
    $logs = $st->fetchAll();
    $st = db()->prepare('SELECT id, log_date AS date, w FROM kb_weighins WHERE user_id = ? ORDER BY log_date ASC, id ASC');
    $st->execute([$user['id']]);
    $bws = $st->fetchAll();
    $st = db()->prepare('SELECT note_date, note FROM kb_notes WHERE user_id = ? AND note_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)');
    $st->execute([$user['id']]);
    $notes = [];
    foreach ($st->fetchAll() as $n) $notes[$n['note_date']] = $n['note'];
    $st = db()->prepare('SELECT prog, day_no, item_no FROM kb_completions WHERE user_id = ? AND checked = 1');
    $st->execute([$user['id']]);
    $comps = [];
    foreach ($st->fetchAll() as $c) $comps[$c['prog'] . '-' . $c['day_no'] . '-' . $c['item_no']] = 1;
    out(['ok' => true, 'user' => ['name' => $user['name'], 'units' => $user['units'], 'is_admin' => (int)$user['is_admin'], 'workout' => $user['workout']],
      'logs' => $logs, 'weighins' => $bws, 'notes' => $notes, 'completions' => $comps]);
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

  if ($action === 'setcheck') {
    $prog = preg_match('/^[a-z0-9-]{1,50}$/i', isset($in['prog']) ? $in['prog'] : 'kettlebell') ? $in['prog'] : 'kettlebell';
    $d = (int)$in['day']; $i = (int)$in['idx']; $c = !empty($in['checked']) ? 1 : 0;
    if ($d < 0 || $d > 9) fail('Invalid day.');
    $st = db()->prepare('INSERT INTO kb_completions (user_id, prog, day_no, item_no, checked) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE checked = VALUES(checked)');
    $st->execute([$user['id'], $prog, $d, $i, $c]);
    out(['ok' => true]);
  }

  if ($action === 'setworkout') {
    $prog = preg_match('/^[a-z0-9-]{1,50}$/i', isset($in['workout']) ? $in['workout'] : '') ? $in['workout'] : 'kettlebell';
    $st = db()->prepare('UPDATE kb_users SET workout = ? WHERE id = ?');
    $st->execute([$prog, $user['id']]);
    out(['ok' => true, 'workout' => $prog]);
  }

  if ($action === 'savenote') {
    $note = (string)(isset($in['note']) ? $in['note'] : '');
    $st = db()->prepare('INSERT INTO kb_notes (user_id, note_date, note) VALUES (?, CURDATE(), ?) ON DUPLICATE KEY UPDATE note = VALUES(note)');
    $st->execute([$user['id'], $note]);
    out(['ok' => true]);
  }

  if ($action === 'setunits') {
    $units = isset($in['units']) && $in['units'] === 'kg' ? 'kg' : 'lb';
    $st = db()->prepare('UPDATE kb_users SET units = ? WHERE id = ?');
    $st->execute([$units, $user['id']]);
    out(['ok' => true, 'units' => $units]);
  }

  if ($action === 'adminstats') {
    if (empty($user['is_admin'])) fail('Admins only.', 403);
    $q = function($sql) { return db()->query($sql)->fetchColumn(); };
    $uniqExpr = 'COUNT(DISTINCT COALESCE(NULLIF(anon_id, \'\'), CONCAT(\'u\', user_id)))';
    $users = (int)$q('SELECT COUNT(*) FROM kb_users');
    $active = (int)$q('SELECT COUNT(*) FROM kb_users WHERE last_seen >= DATE_SUB(NOW(), INTERVAL 30 DAY)');
    $lifts = (int)$q('SELECT COUNT(*) FROM kb_lifts');
    $weighins = (int)$q('SELECT COUNT(*) FROM kb_weighins');
    $visitsToday = (int)$q('SELECT COUNT(*) FROM kb_visits WHERE visit_date = CURDATE()');
    $visitsWeek = (int)$q('SELECT COUNT(*) FROM kb_visits WHERE visit_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)');
    $visitsMonth = (int)$q('SELECT COUNT(*) FROM kb_visits WHERE visit_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)');
    $uniqueWeek = (int)$q('SELECT ' . $uniqExpr . ' FROM kb_visits WHERE visit_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)');
    $uniqueMonth = (int)$q('SELECT ' . $uniqExpr . ' FROM kb_visits WHERE visit_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)');
    $signupsMonth = (int)$q('SELECT COUNT(*) FROM kb_users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)');
    $st = db()->query('SELECT visit_date, COUNT(*) AS n, ' . $uniqExpr . ' AS uniq FROM kb_visits WHERE visit_date >= DATE_SUB(CURDATE(), INTERVAL 14 DAY) GROUP BY visit_date ORDER BY visit_date DESC');
    $visits = $st->fetchAll();
    $st = db()->query('SELECT u.name, u.email, DATE(u.created_at) AS created,
      DATE(u.last_login) AS lastlogin, DATE(u.last_seen) AS lastseen,
      (SELECT COUNT(*) FROM kb_visits v WHERE v.user_id = u.id AND v.visit_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)) AS visits7,
      (SELECT COUNT(*) FROM kb_visits v WHERE v.user_id = u.id AND v.visit_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)) AS visits30,
      (SELECT COUNT(*) FROM kb_lifts l WHERE l.user_id = u.id) AS lifts,
      COALESCE((SELECT DATE(MAX(l.log_date)) FROM kb_lifts l WHERE l.user_id = u.id), \'never\') AS last
      FROM kb_users u ORDER BY u.created_at DESC');
    out(['ok' => true, 'users' => $users, 'active' => $active, 'lifts' => $lifts, 'weighins' => $weighins,
      'visitsToday' => $visitsToday, 'visitsWeek' => $visitsWeek, 'visitsMonth' => $visitsMonth,
      'uniqueWeek' => $uniqueWeek, 'uniqueMonth' => $uniqueMonth, 'signupsMonth' => $signupsMonth,
      'visits' => $visits, 'list' => $st->fetchAll()]);
  }

  fail('Unknown action.');
} catch (PDOException $e) {
  http_response_code(500);
  out(['ok' => false, 'error' => 'Database error: could not connect. Check db_credentials.php.']);
}
