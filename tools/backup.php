<?php
declare(strict_types=1);
/** Cron entry: php tools/backup.php  - makes a database backup when "Automatic daily backup" is switched on in Admin > Backup. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/dbbackup.php';
if (setting('backup_auto', '0') !== '1' && !in_array('--force', $argv ?? [], true)) { echo "Automatic backup is off.\n"; exit(0); }
[$ok, $msg] = dbb_create('auto');
echo $msg . "\n"; exit($ok ? 0 : 1);
