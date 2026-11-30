<?php
/* Kettlebell app config. To avoid committing your database password to git,
   create a file named db_credentials.php next to this one on the server with:
     <?php define('KB_DB_PASS', 'your-db-password');
   It is gitignored. If absent, the empty default below is used. */
if (file_exists(__DIR__ . '/db_credentials.php')) { require __DIR__ . '/db_credentials.php'; }
if (!defined('KB_DB_HOST')) define('KB_DB_HOST', 'srv1147.hstgr.io');
if (!defined('KB_DB_NAME')) define('KB_DB_NAME', 'u638738694_hcervantes');
if (!defined('KB_DB_USER')) define('KB_DB_USER', 'u638738694_hcervantes');
if (!defined('KB_DB_PORT')) define('KB_DB_PORT', '3306');
if (!defined('KB_DB_PASS')) define('KB_DB_PASS', '');
