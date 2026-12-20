<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/include/departments.php';

$apiAuthId = (int) $auth['api_auth_id'];

if ($method !== 'POST') {
    chnApiJsonError('METHOD_NOT_ALLOWED', 'Only POST is supported on this endpoint.', 405, $pdo, $apiAuthId, $method, '/api/v1/departments', $clientIp);
}

$input = chnApiJsonBody($rawBody);
$hospitalId = (int) ($input['hospital_id'] ?? 0);
$departmentRaw = chnInputString($input, 'department_key');
if ($departmentRaw === '') {
    $departmentRaw = chnInputString($input, 'department_name');
}

if ($hospitalId <= 0) {
    chnApiJsonError('VALIDATION_ERROR', 'Valid hospital_id is required.', 422, $pdo, $apiAuthId, $method, '/api/v1/departments', $clientIp);
}

$departmentKey = chnDepartmentKey($departmentRaw);
$departmentName = $departmentKey !== null ? chnDepartmentCanonicalName($departmentKey) : null;
if ($departmentName === null) {
    chnApiJsonError('VALIDATION_ERROR', 'Invalid standardized department_key or department_name.', 422, $pdo, $apiAuthId, $method, '/api/v1/departments', $clientIp);
}

$hospStmt = $pdo->prepare('SELECT hospital_id, hospital_name FROM `hospital` WHERE hospital_id = :id LIMIT 1');
$hospStmt->execute([':id' => $hospitalId]);
$hospital = $hospStmt->fetch();
if ($hospital === false) {
    chnApiJsonError('NOT_FOUND', 'Hospital not found.', 404, $pdo, $apiAuthId, $method, '/api/v1/departments', $clientIp);
}

$dupStmt = $pdo->prepare(
    'SELECT department_id FROM `department` WHERE hospital_id = :hospital_id AND department_name = :department_name LIMIT 1'
);
$dupStmt->execute([
    ':hospital_id' => $hospitalId,
    ':department_name' => $departmentName,
]);
if ($dupStmt->fetch() !== false) {
    chnApiJsonError('CONFLICT', 'This department already exists in the selected hospital.', 409, $pdo, $apiAuthId, $method, '/api/v1/departments', $clientIp);
}

$insertStmt = $pdo->prepare(
    'INSERT INTO `department` (department_name, hospital_id) VALUES (:department_name, :hospital_id)'
);
$insertStmt->execute([
    ':department_name' => $departmentName,
    ':hospital_id' => $hospitalId,
]);
$departmentId = (int) $pdo->lastInsertId();

chnApiLogCall($pdo, $apiAuthId, $method, '/api/v1/departments', 201, 'accepted', $clientIp);
chnApiJsonSuccess([
    'department_id' => $departmentId,
    'hospital_id' => $hospitalId,
    'hospital_name' => (string) $hospital['hospital_name'],
    'department_key' => $departmentKey,
    'department_name' => $departmentName,
], null, 201);
