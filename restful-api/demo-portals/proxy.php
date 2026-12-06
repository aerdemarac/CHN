<?php
/**
 * Demo-only server-to-server forwarder simulating an external ministry backend.
 * Forwards requests to the Raspberry Pi ngrok Gateway (/api/v1/*) without touching CHN's DB.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'METHOD_NOT_ALLOWED', 'message' => 'Use POST.']);
    exit;
}

$raw = (string) file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'INVALID_JSON', 'message' => 'Invalid JSON payload.']);
    exit;
}

$baseUrl = rtrim(trim((string) ($input['base_url'] ?? '')), '/');
$endpoint = '/' . ltrim(trim((string) ($input['endpoint'] ?? '')), '/');
$method = strtoupper(trim((string) ($input['method'] ?? 'GET')));
$token = trim((string) ($input['token'] ?? ''));
$body = $input['body'] ?? null;

$parsed = parse_url($baseUrl);
if (!is_array($parsed) || !in_array(strtolower((string) ($parsed['scheme'] ?? '')), ['http', 'https'], true) || empty($parsed['host'])) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'INVALID_BASE_URL', 'message' => 'Enter a valid http(s) Gateway URL.']);
    exit;
}

if (!str_starts_with($endpoint, '/api/v1/')) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'INVALID_ENDPOINT', 'message' => 'Endpoint must start with /api/v1/.']);
    exit;
}

if (!in_array($method, ['GET', 'POST', 'PATCH'], true)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'INVALID_METHOD', 'message' => 'Only GET, POST, and PATCH are supported.']);
    exit;
}

$targetUrl = $baseUrl . $endpoint;
$headers = [
    'Accept: application/json',
    'ngrok-skip-browser-warning: true',
];
if ($token !== '') {
    $headers[] = 'Authorization: Bearer ' . $token;
}

$ch = curl_init($targetUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
curl_setopt($ch, CURLOPT_TIMEOUT, 12);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);

if ($body !== null && in_array($method, ['POST', 'PATCH'], true)) {
    $jsonBody = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
    $headers[] = 'Content-Type: application/json';
}

curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
$responseBody = curl_exec($ch);
$curlErr = curl_error($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($responseBody === false || $httpCode === 0) {
    http_response_code(502);
    echo json_encode([
        'ok' => false,
        'error' => 'GATEWAY_UNREACHABLE',
        'message' => 'Could not reach Raspberry Pi Gateway: ' . ($curlErr !== '' ? $curlErr : 'connection failed'),
    ]);
    exit;
}

http_response_code($httpCode);
echo $responseBody;
