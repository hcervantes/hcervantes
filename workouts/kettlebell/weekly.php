<?php
/* Weekly summary email. Run by cron, e.g. in Hostinger hPanel cron jobs:
   0 8 * * 1  php /home/u638738694/domains/hcervantes.com/public_html/workouts/kettlebell/weekly.php
   Or call it via URL: weekly.php?key=hc-weekly-key  (change the key below!) */
require __DIR__ . '/config.php';
$KEY = 'hc-weekly-key'; // CHANGE THIS
if (PHP_SAPI !== 'cli' && (!isset($_GET['key']) || $_GET['key'] !== $KEY)) { http_response_code(403); exit('Forbidden'); }
$dsn = 'mysql:host=' . KB_DB_HOST . ';port=' . KB_DB_PORT . ';dbname=' . KB_DB_NAME . ';charset=utf8mb4';
$pdo = new PDO($dsn, KB_DB_USER, KB_DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$users = $pdo->query('SELECT id, email, name FROM kb_users')->fetchAll();
$sent = 0;
foreach ($users as $u) {
  $st = $pdo->prepare('SELECT COUNT(*) AS n, COUNT(DISTINCT log_date) AS days, SUM(w * (reps+0)) AS vol FROM kb_lifts WHERE user_id = ? AND log_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)');
  $st->execute([$u['id']]);
  $s = $st->fetch();
  $st = $pdo->prepare('SELECT log_date, w FROM kb_weighins WHERE user_id = ? AND log_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) ORDER BY log_date');
  $st->execute([$u['id']]);
  $bws = $st->fetchAll();
  if ((int)$s['n'] === 0 && count($bws) === 0) continue; // skip inactive users
  $delta = count($bws) >= 2 ? round($bws[count($bws)-1]['w'] - $bws[0]['w'], 1) : null;
  $body = "Hi " . $u['name'] . "!\n\nYour week at hcervantes.com/workouts/kettlebell:\n\n";
  $body .= "- Lifts logged: " . $s['n'] . "\n- Training days: " . $s['days'] . "\n";
  if ($s['vol']) $body .= "- Total volume: " . round($s['vol']) . " lb\n";
  if ($delta !== null) $body .= "- Body weight change: " . ($delta > 0 ? "+" : "") . $delta . " lb\n";
  $body .= "\nKeep swinging!\n";
  @mail($u['email'], 'Your workout week in review', $body, 'From: no-reply@hcervantes.com' . "\r\n");
  $sent++;
}
echo "Weekly summaries sent: " . $sent . "\n";
