<?php
/* Kettlebell app config. The database password lives in db_credentials.php,
   kept OUTSIDE this repo. This file searches these locations in order:
   1. /files/secure/db_credentials.php
   2. /home/u638738694/files/secure/db_credentials.php
   3. db_credentials.php next to this file (gitignored)
   That file should contain:
     <?php define('KB_DB_PASS', 'your-db-password');
*/
$kbCredFiles = [
  '/files/secure/db_credentials.php',
  '/home/u638738694/files/secure/db_credentials.php',
  __DIR__ . '/db_credentials.php',
];
foreach ($kbCredFiles as $kbCredFile) {
  if (file_exists($kbCredFile)) { require $kbCredFile; define('KB_DB_CRED_FILE', $kbCredFile); break; }
}
if (!defined('KB_DB_HOST')) define('KB_DB_HOST', 'srv1147.hstgr.io');
if (!defined('KB_DB_NAME')) define('KB_DB_NAME', 'u638738694_hcervantes');
if (!defined('KB_DB_USER')) define('KB_DB_USER', 'u638738694_hcervantes');
if (!defined('KB_DB_PORT')) define('KB_DB_PORT', '3306');
if (!defined('KB_DB_PASS')) define('KB_DB_PASS', '');
