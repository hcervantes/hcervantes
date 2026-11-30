<?php
/* Kettlebell app config. The database password lives in db_credentials.php,
   kept OUTSIDE this repo. Candidate locations are tried in order; the first
   one that exists and is readable is used. */
$kbDocRoot = isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '';
$kbCredFiles = [
  '/home/u638738694/secure/db_credentials.php',
  '/files/secure/db_credentials.php',
  $kbDocRoot ? $kbDocRoot . '/../secure/db_credentials.php' : '/dev/null',
  __DIR__ . '/db_credentials.php',
];
foreach ($kbCredFiles as $kbCredFile) {
  if ($kbCredFile && file_exists($kbCredFile) && is_readable($kbCredFile)) {
    require $kbCredFile;
    define('KB_DB_CRED_FILE', $kbCredFile);
    break;
  }
}
/* Scripts on the same server as the database must connect via localhost.
   The hstgr.io hostname is for external connections only. */
if (!defined('KB_DB_HOST')) define('KB_DB_HOST', 'localhost');
if (!defined('KB_DB_NAME')) define('KB_DB_NAME', 'u638738694_hcervantes');
if (!defined('KB_DB_USER')) define('KB_DB_USER', 'u638738694_hcervantes');
if (!defined('KB_DB_PORT')) define('KB_DB_PORT', '3306');
if (!defined('KB_DB_PASS')) define('KB_DB_PASS', '');
