<?php
/* One-time installer + diagnostics. Open this page once after deploy,
   then DELETE this file from the server. */
require __DIR__ . '/config.php';
header('Content-Type: text/plain; charset=utf-8');
echo 'open_basedir: ' . (ini_get('open_basedir') ?: '(none)') . "\n";
echo 'document root: ' . (isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '?') . "\n";
echo 'this script dir: ' . __DIR__ . "\n\n";
echo "Credential candidates:\n";
$kbDocRoot = isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '';
$kbCands = [
  '/home/u638738694/secure/db_credentials.php',
  '/files/secure/db_credentials.php',
  $kbDocRoot ? $kbDocRoot . '/../secure/db_credentials.php' : '',
  __DIR__ . '/db_credentials.php',
];
foreach ($kbCands as $c) {
  if (!$c) continue;
  echo ($c === (defined('KB_DB_CRED_FILE') ? KB_DB_CRED_FILE : '') ? '*' : ' ') . $c
    . ' => ' . (file_exists($c) ? 'EXISTS' : 'not found')
    . (file_exists($c) && !is_readable($c) ? ' (NOT READABLE)' : '') . "\n";
}
echo 'Directory listing of /home/u638738694: ';
$h = @glob('/home/u638738694/*');
echo $h === false || empty($h) ? '(blocked or empty)' : implode(', ', array_map('basename', $h));
echo "\n\n";
echo 'Credentials file used: ' . (defined('KB_DB_CRED_FILE') ? KB_DB_CRED_FILE : 'NONE FOUND') . "\n";
echo 'Password loaded: ' . (KB_DB_PASS === '' ? 'NO (empty)' : 'yes') . "\n\n";
try {
  $dsn = 'mysql:host=' . KB_DB_HOST . ';port=' . KB_DB_PORT . ';dbname=' . KB_DB_NAME . ';charset=utf8mb4';
  $pdo = new PDO($dsn, KB_DB_USER, KB_DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
  $pdo->exec("CREATE TABLE IF NOT EXISTS kb_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(191) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL DEFAULT '',
    pass_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB");
  $pdo->exec("CREATE TABLE IF NOT EXISTS kb_tokens (
    token VARCHAR(64) PRIMARY KEY,
    user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (user_id)
  ) ENGINE=InnoDB");
  $pdo->exec("CREATE TABLE IF NOT EXISTS kb_lifts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    log_date DATE NOT NULL,
    ex VARCHAR(100) NOT NULL,
    w DECIMAL(6,2) NOT NULL,
    reps VARCHAR(10) NOT NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (user_id)
  ) ENGINE=InnoDB");
  $pdo->exec("CREATE TABLE IF NOT EXISTS kb_weighins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    log_date DATE NOT NULL,
    w DECIMAL(6,2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (user_id)
  ) ENGINE=InnoDB");
  echo "OK: all tables created. Delete install.php from the server now.\n";
} catch (PDOException $e) {
  echo "ERROR: " . $e->getMessage() . "\n";
}
