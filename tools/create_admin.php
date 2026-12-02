<?php
// Create or reset an admin account from the server shell:  php tools/create_admin.php yourusername
if (PHP_SAPI !== 'cli') exit("CLI only\n");
require __DIR__ . '/../app/bootstrap.php';
$u = $argv[1] ?? '';
if (!preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $u)) exit("Usage: php tools/create_admin.php USERNAME (3-60 letters/digits/._-)\n");
if (!db()) exit("Database not connected. Check app/config.php and import database/schema.sql first.\n");
function sh(string $c): void { if (function_exists('shell_exec')) { @shell_exec($c); } }   // aaPanel disables shell_exec; it is only used to hide typing
function ask(string $q): string { echo $q; sh('stty -echo 2>/dev/null'); $v = trim((string)fgets(STDIN)); sh('stty echo 2>/dev/null'); echo "\n"; return $v; }
$p = ask('New password (12+ characters): '); $p2 = ask('Repeat password: ');
if ($p !== $p2 || strlen($p) < 12) exit("Passwords differ or are shorter than 12 characters.\n");
$h = password_hash($p, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT);
echo dbexec('INSERT INTO admin_users (username, pass_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE pass_hash = VALUES(pass_hash)', [$u, $h]) ? "Admin '$u' saved.\n" : "Failed.\n";
