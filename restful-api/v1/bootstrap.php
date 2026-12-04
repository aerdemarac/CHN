<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/db.php';
require_once __DIR__ . '/../../backend/validation.php';

/**
 * Return the normalized UTC ISO-8601 timestamp for API responses.
 */
function chnApiTimestamp(): string
{
    return gmdate('Y-m-d\TH:i:s\Z');
}

/**
 * Send a standardized successful API JSON response and exit.
 */
function chnApiJsonSuccess(mixed $data, ?array $meta = null, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    $payload = ['ok' => true, 'data' => $data];
    if ($meta !== null) {
        $payload['meta'] = $meta;
    }
    $payload['timestamp'] = chnApiTimestamp();
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Write an audit row into api_call_log (without raw tokens, auth headers, or PII).
 */
function chnApiLogCall(
    PDO $pdo,
    ?int $apiAuthId,
    string $method,
    string $endpoint,
    int $httpStatus,
    string $authResult,
    ?string $clientIp
): void {
    $allowedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];
    $safeMethod = in_array($method, $allowedMethods, true) ? $method : 'GET';
    $safeResult = $authResult === 'accepted' ? 'accepted' : 'rejected';
    $safeEndpoint = substr($endpoint, 0, 255);
    $safeIp = ($clientIp !== null && filter_var($clientIp, FILTER_VALIDATE_IP) !== false) ? $clientIp : null;

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO `api_call_log` (api_auth_id, request_method, endpoint, http_status, auth_result, client_ip)
             VALUES (:api_auth_id, :request_method, :endpoint, :http_status, :auth_result, :client_ip)'
        );
        $stmt->execute([
            ':api_auth_id' => $apiAuthId,
            ':request_method' => $safeMethod,
            ':endpoint' => $safeEndpoint,
            ':http_status' => $httpStatus,
            ':auth_result' => $safeResult,
            ':client_ip' => $safeIp,
        ]);
    } catch (Throwable $e) {
        error_log('CHN API call log error: ' . $e->getMessage());
    }
}

/**
 * Send a standardized API error response, optionally logging rejected calls, and exit.
 */
function chnApiJsonError(
    string $error,
    string $message,
    int $status = 400,
    ?PDO $pdo = null,
    ?int $apiAuthId = null,
    string $method = '',
    string $endpoint = '',
    ?string $clientIp = null
): never {
    if ($pdo instanceof PDO && $endpoint !== '') {
        chnApiLogCall($pdo, $apiAuthId, $method, $endpoint, $status, 'rejected', $clientIp);
    }

    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode([
        'ok' => false,
        'error' => $error,
        'message' => $message,
        'timestamp' => chnApiTimestamp(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Read a request header case-insensitively across Apache/FastCGI environments.
 */
function chnApiHeader(string $name): string
{
    $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
    if (isset($_SERVER[$serverKey]) && is_string($_SERVER[$serverKey])) {
        return trim($_SERVER[$serverKey]);
    }
    if ($name === 'Authorization' && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']) && is_string($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        return trim($_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
    }
    if (function_exists('getallheaders')) {
        $headers = getallheaders();
        if (is_array($headers)) {
            foreach ($headers as $k => $v) {
                if (strcasecmp((string) $k, $name) === 0 && is_string($v)) {
                    return trim($v);
                }
            }
        }
    }
    return '';
}

/**
 * Verify that the request originates from the trusted Raspberry Pi gateway with a valid HMAC signature.
 *
 * @return array{client_ip: ?string}
 */
function chnApiVerifyGateway(string $method, string $routePath, string $rawBody): array
{
    loadChnEnv();

    $allowedGatewayIp = trim((string) (getenv('ALLOWED_GATEWAY_IP') ?: ''));
    $remoteAddr = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($allowedGatewayIp !== '' && $remoteAddr !== $allowedGatewayIp) {
        chnApiJsonError('FORBIDDEN_GATEWAY', 'Request did not originate from the authorized gateway.', 403);
    }

    $expectedKey = (string) (getenv('INTERNAL_API_KEY') ?: '');
    $hmacSecret = (string) (getenv('INTERNAL_HMAC_SECRET') ?: '');
    if ($expectedKey === '' || $hmacSecret === '') {
        chnApiJsonError('GATEWAY_NOT_CONFIGURED', 'Internal gateway credentials are not configured.', 500);
    }

    $providedKey = chnApiHeader('X-Internal-Key');
    if ($providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
        chnApiJsonError('INVALID_GATEWAY_KEY', 'Invalid internal gateway key.', 401);
    }

    $timestampStr = chnApiHeader('X-Timestamp');
    $tolerance = max(5, (int) (getenv('INTERNAL_HMAC_TOLERANCE_SECONDS') ?: 30));
    if ($timestampStr === '' || !ctype_digit($timestampStr) || abs(time() - (int) $timestampStr) > $tolerance) {
        chnApiJsonError('EXPIRED_TIMESTAMP', 'Gateway request timestamp is missing or expired.', 401);
    }

    $clientIpHeader = chnApiHeader('X-Client-IP');
    $clientIp = ($clientIpHeader !== '' && filter_var($clientIpHeader, FILTER_VALIDATE_IP) !== false)
        ? $clientIpHeader
        : null;

    $providedSig = strtolower(chnApiHeader('X-Signature'));
    $canonical = $method . "\n" . $routePath . "\n" . $timestampStr . "\n" . $clientIpHeader . "\n" . $rawBody;
    $expectedSig = hash_hmac('sha256', $canonical, $hmacSecret);
    if ($providedSig === '' || !hash_equals($expectedSig, $providedSig)) {
        chnApiJsonError('INVALID_SIGNATURE', 'Invalid gateway HMAC signature.', 401);
    }

    return ['client_ip' => $clientIp];
}

/**
 * Authenticate the external requester's Bearer token, allowed_ip, and required SET permission.
 */
function chnApiAuthenticate(
    PDO $pdo,
    string $requiredPermission,
    string $method,
    string $routeTemplate,
    ?string $clientIp
): array {
    $authHeader = chnApiHeader('Authorization');
    if (!preg_match('/^Bearer\s+([A-Za-z0-9_.\-]+)$/', $authHeader, $matches)) {
        chnApiJsonError(
            'MISSING_TOKEN',
            'Authorization Bearer token is required.',
            401,
            $pdo,
            null,
            $method,
            $routeTemplate,
            $clientIp
        );
    }

    $rawToken = $matches[1];
    $tokenHash = hash('sha256', $rawToken);

    $stmt = $pdo->prepare(
        'SELECT t.api_auth_id, t.permissions, t.requester_id, t.valid_from, t.expires_at,
                t.revoked_at, t.is_active, t.rate_limit_per_minute,
                r.requester_name, r.organization_name, r.allowed_ip, r.is_active AS requester_active
           FROM `api_auth_token` t
           JOIN `requester` r ON r.requester_id = t.requester_id
          WHERE t.token = :token_hash
          LIMIT 1'
    );
    $stmt->execute([':token_hash' => $tokenHash]);
    $authRow = $stmt->fetch();

    if ($authRow === false) {
        chnApiJsonError(
            'INVALID_TOKEN',
            'The provided API token is invalid.',
            401,
            $pdo,
            null,
            $method,
            $routeTemplate,
            $clientIp
        );
    }

    $apiAuthId = (int) $authRow['api_auth_id'];
    $now = time();
    $validFromTs = strtotime((string) $authRow['valid_from']);
    $expiresAtTs = $authRow['expires_at'] !== null ? strtotime((string) $authRow['expires_at']) : null;

    if ((int) $authRow['is_active'] !== 1
        || (int) $authRow['requester_active'] !== 1
        || $authRow['revoked_at'] !== null
        || ($validFromTs !== false && $validFromTs > $now)
        || ($expiresAtTs !== null && $expiresAtTs <= $now)
    ) {
        chnApiJsonError(
            'INVALID_TOKEN',
            'The API token is inactive, revoked, or expired.',
            401,
            $pdo,
            $apiAuthId,
            $method,
            $routeTemplate,
            $clientIp
        );
    }

    $allowedIp = trim((string) ($authRow['allowed_ip'] ?? ''));
    if ($allowedIp !== '' && ($clientIp === null || $clientIp !== $allowedIp)) {
        chnApiJsonError(
            'IP_NOT_ALLOWED',
            'Client IP is not authorized for this requester.',
            403,
            $pdo,
            $apiAuthId,
            $method,
            $routeTemplate,
            $clientIp
        );
    }

    $permissions = array_filter(explode(',', (string) $authRow['permissions']), static fn(string $p): bool => $p !== '');
    if ($requiredPermission !== '' && !in_array($requiredPermission, $permissions, true)) {
        chnApiJsonError(
            'INSUFFICIENT_PERMISSION',
            'This token does not have the required permission: ' . $requiredPermission . '.',
            403,
            $pdo,
            $apiAuthId,
            $method,
            $routeTemplate,
            $clientIp
        );
    }

    $touchStmt = $pdo->prepare('UPDATE `api_auth_token` SET last_used_at = NOW() WHERE api_auth_id = :id');
    $touchStmt->execute([':id' => $apiAuthId]);

    return $authRow;
}

/**
 * Parse and clamp pagination query parameters (default limit=20, max limit=50).
 *
 * @return array{page: int, limit: int, offset: int}
 */
function chnApiPagination(): array
{
    $page = isset($_GET['page']) && ctype_digit((string) $_GET['page']) ? max(1, (int) $_GET['page']) : 1;
    $limit = isset($_GET['limit']) && ctype_digit((string) $_GET['limit']) ? (int) $_GET['limit'] : 20;
    $limit = max(1, min(50, $limit));
    return [
        'page' => $page,
        'limit' => $limit,
        'offset' => ($page - 1) * $limit,
    ];
}

/**
 * Build standard pagination meta object.
 */
function chnApiMeta(int $page, int $limit, int $total): array
{
    return [
        'page' => $page,
        'limit' => $limit,
        'total' => $total,
        'total_pages' => $total > 0 ? (int) ceil($total / $limit) : 0,
    ];
}

/**
 * Decode JSON request body safely.
 */
function chnApiJsonBody(string $rawBody): array
{
    if (trim($rawBody) === '') {
        return [];
    }
    $decoded = json_decode($rawBody, true);
    return is_array($decoded) ? $decoded : [];
}
