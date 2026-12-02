<?php
declare(strict_types=1);

/** Stateless API for Android and a separately hosted web frontend. */
require __DIR__ . '/../../app/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Vary: Origin');
function api_out(array $body, int $status = 200): void { http_response_code($status); echo json_encode($body, JSON_UNESCAPED_SLASHES); exit; }
$mobile = cfg('mobile_api', ['enabled' => true, 'cors_origins' => []]);
$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
$origins = is_array($mobile['cors_origins'] ?? null) ? $mobile['cors_origins'] : [];
if ($origin !== '' && in_array($origin, $origins, true)) {
  header('Access-Control-Allow-Origin: ' . $origin);
  header('Access-Control-Allow-Methods: POST, OPTIONS');
  header('Access-Control-Allow-Headers: Content-Type, X-Client');
  header('Access-Control-Max-Age: 86400');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
if (empty($mobile['enabled'])) api_out(['success' => false, 'error' => 'api_disabled', 'message' => 'The mobile API is disabled.'], 503);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') api_out(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Method not allowed.'], 405);
guard_public('api', true);
if (!rate_limit('mobile_resolve')) api_out(['success' => false, 'error' => 'rate_limited', 'message' => 'Too many requests. Please wait a minute and try again.'], 429);
$body = json_decode((string)file_get_contents('php://input', false, null, 0, 4096), true);
if (!is_array($body) || !is_string($body['url'] ?? null)) api_out(Resolver::fail('invalid_url'), 400);
if (guard_url_blocked($body['url'])) { $result = Resolver::fail('blocked_link'); stats_record($result, $body['url']); api_out($result, 422); }
try { $result = Resolver::resolve($body['url']); } catch (Throwable $error) { log_line('mobile resolve exception: ' . get_class($error)); $result = Resolver::fail('provider_error'); }
stats_record($result, $body['url']);
api_out($result, !empty($result['success']) ? 200 : 422);