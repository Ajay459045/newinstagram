<?php
// php tools/check_resolver.php  -> plain-language check of the download resolver
if (PHP_SAPI !== 'cli') exit("CLI only\n");
require __DIR__ . '/../app/bootstrap.php';
foreach (Resolver::diagnose() as [$s, $t]) echo strtoupper($s) . '  ' . $t . "\n";
