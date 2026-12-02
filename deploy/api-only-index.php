<?php
declare(strict_types=1);

/**
 * API-only server entry point.
 * Use this file as index.php on api.yourdomain.com or in a backend-only repo.
 * The actual public endpoint is POST /api/v1/resolve.php.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
http_response_code(404);
echo json_encode([
  'success' => false,
  'error' => 'not_found',
  'message' => 'Use POST /api/v1/resolve.php.',
], JSON_UNESCAPED_SLASHES);
