<?php
/* One-time installer: creates the app tables. Open this page once after deploy,
   then DELETE this file from the server. */
require __DIR__ . '/config.php';
header('Content-Type: text/plain; charset=utf-8');
echo 'Credentials file used: ' . (defined('KB_DB_CRED_FILE') ? KB_DB_CRED_FILE : 'NONE FOUND') . "\n";
echo 'Password loaded: ' . (KB_DB_PASS === '' ? 'NO (empty)' : 'yes') . "\n";
echo 'Connecting as: ' . KB_DB_USER . '@' . KB_DB_HOST . '/' . KB_DB_NAME . "\n\n";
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
  echo "OK: all tables created. You can now create accounts on the site.\nIMPORTANT: delete install.php from the server now.\n";
} catch (PDOException $e) {
  echo "ERROR: " . $e->getMessage() . "\n";
  if (KB_DB_PASS === '') echo "No password was loaded. Check where db_credentials.php really lives and edit the paths in config.php.\n";
}
