<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$rawBody = (string) file_get_contents('php://input');

$requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$scriptDir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
if ($scriptDir !== '' && str_starts_with($requestPath, $scriptDir)) {
    $routePath = substr($requestPath, strlen($scriptDir));
} else {
    $routePath = $requestPath;
}
if ($routePath === '/index.php' && isset($_GET['route']) && is_string($_GET['route'])) {
    $routePath = '/' . ltrim($_GET['route'], '/');
}
$routePath = '/' . trim($routePath, '/');
if ($routePath === '//') {
    $routePath = '/';
}

$gateway = chnApiVerifyGateway($method, $routePath, $rawBody);
$clientIp = $gateway['client_ip'];

try {
    $pdo = chnGetPdo();
} catch (Throwable $e) {
    chnApiJsonError('DB_UNAVAILABLE', 'Database connection failed.', 503);
}

// Route table
if ($method === 'GET' && $routePath === '/health') {
    require __DIR__ . '/health.php';
    exit;
}

if ($method === 'POST' && $routePath === '/patients/lookup') {
    $auth = chnApiAuthenticate($pdo, 'patients:read', $method, '/api/v1/patients/lookup', $clientIp);
    $action = 'lookup';
    require __DIR__ . '/patients.php';
    exit;
}

if (preg_match('#^/patients/(\d+)$#', $routePath, $m)) {
    $patientId = (int) $m[1];
    if ($method === 'GET') {
        $auth = chnApiAuthenticate($pdo, 'patients:read', $method, '/api/v1/patients/{id}', $clientIp);
        $action = 'get';
        require __DIR__ . '/patients.php';
        exit;
    }
    if ($method === 'PATCH') {
        $auth = chnApiAuthenticate($pdo, 'patients:write', $method, '/api/v1/patients/{id}', $clientIp);
        $action = 'patch';
        require __DIR__ . '/patients.php';
        exit;
    }
}

if ($method === 'GET' && preg_match('#^/patients/(\d+)/cases$#', $routePath, $m)) {
    $patientId = (int) $m[1];
    $auth = chnApiAuthenticate($pdo, 'cases:read', $method, '/api/v1/patients/{id}/cases', $clientIp);
    $action = 'by_patient';
    require __DIR__ . '/cases.php';
    exit;
}

if ($method === 'GET' && preg_match('#^/cases/(\d+)$#', $routePath, $m)) {
    $caseId = (int) $m[1];
    $auth = chnApiAuthenticate($pdo, 'cases:read', $method, '/api/v1/cases/{id}', $clientIp);
    $action = 'get';
    require __DIR__ . '/cases.php';
    exit;
}

if ($method === 'GET' && preg_match('#^/patients/(\d+)/appointments$#', $routePath, $m)) {
    $patientId = (int) $m[1];
    $auth = chnApiAuthenticate($pdo, 'appointments:read', $method, '/api/v1/patients/{id}/appointments', $clientIp);
    require __DIR__ . '/appointments.php';
    exit;
}

if ($method === 'GET' && $routePath === '/emergencies') {
    $auth = chnApiAuthenticate($pdo, 'emergencies:read', $method, '/api/v1/emergencies', $clientIp);
    require __DIR__ . '/emergencies.php';
    exit;
}

if ($method === 'GET' && $routePath === '/hospitals') {
    $auth = chnApiAuthenticate($pdo, 'hospitals:read', $method, '/api/v1/hospitals', $clientIp);
    require __DIR__ . '/hospitals.php';
    exit;
}

if ($method === 'POST' && $routePath === '/departments') {
    $auth = chnApiAuthenticate($pdo, 'departments:write', $method, '/api/v1/departments', $clientIp);
    require __DIR__ . '/departments.php';
    exit;
}

if ($method === 'GET' && $routePath === '/doctors') {
    $auth = chnApiAuthenticate($pdo, 'doctors:read', $method, '/api/v1/doctors', $clientIp);
    require __DIR__ . '/doctors.php';
    exit;
}

if ($method === 'GET' && $routePath === '/stats/overview') {
    $auth = chnApiAuthenticate($pdo, 'stats:read', $method, '/api/v1/stats/overview', $clientIp);
    require __DIR__ . '/stats.php';
    exit;
}

chnApiJsonError('NOT_FOUND', 'API endpoint not found.', 404);
