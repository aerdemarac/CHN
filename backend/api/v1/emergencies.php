<?php
declare(strict_types=1);

$apiAuthId = (int) $auth['api_auth_id'];
$where = ['1=1'];
$params = [];

if (isset($_GET['status']) && is_string($_GET['status']) && $_GET['status'] !== '') {
    $status = strtolower(trim($_GET['status']));
    if (!in_array($status, ['pending', 'in_progress', 'resolved', 'fraud'], true)) {
        chnApiJsonError('VALIDATION_ERROR', 'Invalid status filter.', 422, $pdo, $apiAuthId, $method, '/api/v1/emergencies', $clientIp);
    }
    $where[] = 'e.status = :status';
    $params[':status'] = $status;
}

if (isset($_GET['hospital_id']) && is_string($_GET['hospital_id']) && $_GET['hospital_id'] !== '') {
    if (!ctype_digit($_GET['hospital_id'])) {
        chnApiJsonError('VALIDATION_ERROR', 'Invalid hospital_id.', 422, $pdo, $apiAuthId, $method, '/api/v1/emergencies', $clientIp);
    }
    $where[] = 'e.hospital_id = :hospital_id';
    $params[':hospital_id'] = (int) $_GET['hospital_id'];
}

if (isset($_GET['from']) && is_string($_GET['from']) && $_GET['from'] !== '') {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'])) {
        chnApiJsonError('VALIDATION_ERROR', 'Invalid from date (YYYY-MM-DD).', 422, $pdo, $apiAuthId, $method, '/api/v1/emergencies', $clientIp);
    }
    $where[] = 'e.created_at >= :from_dt';
    $params[':from_dt'] = $_GET['from'] . ' 00:00:00';
}

if (isset($_GET['to']) && is_string($_GET['to']) && $_GET['to'] !== '') {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'])) {
        chnApiJsonError('VALIDATION_ERROR', 'Invalid to date (YYYY-MM-DD).', 422, $pdo, $apiAuthId, $method, '/api/v1/emergencies', $clientIp);
    }
    $where[] = 'e.created_at <= :to_dt';
    $params[':to_dt'] = $_GET['to'] . ' 23:59:59';
}

$whereSql = implode(' AND ', $where);
$pg = chnApiPagination();

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM `emergency_log` e WHERE {$whereSql}");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();

// Intentionally excludes e.ip_address for privacy/KVKK compliance.
$sql = "SELECT e.emergency_id, e.user_id, e.hospital_id, h.hospital_name,
               e.emergency_date, e.emergency_time, e.gps_location, e.manual_address,
               e.emergency_type, e.status, e.handled_at, e.created_at
          FROM `emergency_log` e
          LEFT JOIN `hospital` h ON h.hospital_id = e.hospital_id
         WHERE {$whereSql}
         ORDER BY e.created_at DESC
         LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $pg['limit'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

foreach ($rows as &$r) {
    $r['emergency_id'] = (int) $r['emergency_id'];
    $r['user_id'] = $r['user_id'] !== null ? (int) $r['user_id'] : null;
    $r['hospital_id'] = $r['hospital_id'] !== null ? (int) $r['hospital_id'] : null;
}
unset($r);

chnApiLogCall($pdo, $apiAuthId, $method, '/api/v1/emergencies', 200, 'accepted', $clientIp);
chnApiJsonSuccess($rows, chnApiMeta($pg['page'], $pg['limit'], $total));
