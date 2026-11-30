<?php
/* Kettlebell app config. The database password lives in db_credentials.php,
   kept OUTSIDE this repo. Two supported locations (first found wins):
   1. /files/secure/db_credentials.php  (preferred: outside the web root)
   2. db_credentials.php next to this file (gitignored)
   That file should contain:
     <?php define('KB_DB_PASS', 'your-db-password');
*/
if (file_exists('/files/secure/db_credentials.php')) {
  require '/files/secure/db_credentials.php';
} elseif (file_exists(__DIR__ . '/db_credentials.php')) {
  require __DIR__ . '/db_credentials.php';
}
if (!defined('KB_DB_HOST')) define('KB_DB_HOST', 'srv1147.hstgr.io');
if (!defined('KB_DB_NAME')) define('KB_DB_NAME', 'u638738694_hcervantes');
if (!defined('KB_DB_USER')) define('KB_DB_USER', 'u638738694_hcervantes');
if (!defined('KB_DB_PORT')) define('KB_DB_PORT', '3306');
if (!defined('KB_DB_PASS')) define('KB_DB_PASS', '');
