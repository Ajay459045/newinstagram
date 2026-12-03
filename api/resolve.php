<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, ['http://localhost:3000', 'http://127.0.0.1:3000'], true)) {
  header('Access-Control-Allow-Origin: ' . $origin);
  header('Access-Control-Allow-Credentials: true');
  header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token, X-Client');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
function out(array $a, int $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_SLASHES); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(['success' => false, 'message' => 'Method not allowed.'], 405);
guard_public('api', true);
if (getenv('IGD_LOCAL_DEV') !== '1' && !csrf_ok($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) out(['success' => false, 'message' => 'Session expired. Please reload the page.'], 403);
if (!rate_limit('resolve')) out(['success' => false, 'message' => 'Too many requests. Please wait a minute and try again.'], 429);
$b = json_decode((string)file_get_contents('php://input', false, null, 0, 4096), true);
if (!is_array($b) || !is_string($b['url'] ?? null)) out(Resolver::fail('invalid_url'), 400);
if (guard_url_blocked($b['url'])) { $r = Resolver::fail('blocked_link'); stats_record($r, $b['url']); out($r, 422); }
try { $r = Resolver::resolve($b['url']); } catch (Throwable $t) { log_line('resolve exception: ' . get_class($t)); $r = Resolver::fail('provider_error'); }
stats_record($r, $b['url']);
out($r, $r['success'] ? 200 : 422);
