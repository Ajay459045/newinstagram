<?php
// Development router for PHP's built-in web server. Apache/nginx deployments
// use their existing rewrite configuration instead.
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = __DIR__ . $path;

// PHP's built-in server does not understand the production nginx/Apache proxy
// rule for signed resolver downloads, so proxy these loopback-only routes here.
if (in_array($path, ['/_r/dl', '/_r/prepare', '/_r/status'], true)) {
    $query = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
    $resolverPath = substr($path, strlen('/_r'));
    $target = 'http://127.0.0.1:8787' . $resolverPath . ($query === null || $query === '' ? '' : '?' . $query);
    $ctx = stream_context_create(['http' => ['timeout' => 300, 'ignore_errors' => true]]);
    $upstream = @fopen($target, 'rb', false, $ctx);
    if (!$upstream) { http_response_code(502); echo 'Local resolver is unavailable.'; exit; }
    foreach (($http_response_header ?? []) as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) { http_response_code((int)$m[1]); continue; }
        if (preg_match('#^(Content-Type|Content-Length|Content-Disposition):#i', $line)) header($line);
    }
    fpassthru($upstream); fclose($upstream); exit;
}

if ($path !== '/' && is_file($file)) {
    return false;
}

require __DIR__ . '/index.php';
