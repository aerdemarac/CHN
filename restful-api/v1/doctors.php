<?php
declare(strict_types=1);

$apiAuthId = (int) $auth['api_auth_id'];
$where = ['u.is_banned = 0'];
$params = [];

if (isset($_GET['hospital_id']) && is_string($_GET['hospital_id']) && $_GET['hospital_id'] !== '') {
    if (!ctype_digit($_GET['hospital_id'])) {
        chnApiJsonError('VALIDATION_ERROR', 'Invalid hospital_id.', 422, $pdo, $apiAuthId, $method, '/api/v1/doctors', $clientIp);
    }
    $where[] = 'h.hospital_id = :hospital_id';
    $params[':hospital_id'] = (int) $_GET['hospital_id'];
}

if (isset($_GET['department_id']) && is_string($_GET['department_id']) && $_GET['department_id'] !== '') {
    if (!ctype_digit($_GET['department_id'])) {
        chnApiJsonError('VALIDATION_ERROR', 'Invalid department_id.', 422, $pdo, $apiAuthId, $method, '/api/v1/doctors', $clientIp);
    }
    $where[] = 'd.department_id = :department_id';
    $params[':department_id'] = (int) $_GET['department_id'];
}

$whereSql = implode(' AND ', $where);
$pg = chnApiPagination();

$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
       FROM `doctor` doc
       JOIN `user` u ON u.user_id = doc.user_id
       JOIN `department` d ON d.department_id = doc.department_id
       JOIN `hospital` h ON h.hospital_id = d.hospital_id
      WHERE {$whereSql}"
);
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();

// Excludes personal email, phone, and national_id for privacy.
$sql = "SELECT doc.doctor_id, u.name, u.surname,
               d.department_id, d.department_name,
               h.hospital_id, h.hospital_name
          FROM `doctor` doc
          JOIN `user` u ON u.user_id = doc.user_id
          JOIN `department` d ON d.department_id = doc.department_id
          JOIN `hospital` h ON h.hospital_id = d.hospital_id
         WHERE {$whereSql}
         ORDER BY h.hospital_name ASC, d.department_name ASC, u.surname ASC, u.name ASC
         LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v, PDO::PARAM_INT);
}
$stmt->bindValue(':limit', $pg['limit'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

foreach ($rows as &$r) {
    $r['doctor_id'] = (int) $r['doctor_id'];
    $r['department_id'] = (int) $r['department_id'];
    $r['hospital_id'] = (int) $r['hospital_id'];
}
unset($r);

chnApiLogCall($pdo, $apiAuthId, $method, '/api/v1/doctors', 200, 'accepted', $clientIp);
chnApiJsonSuccess($rows, chnApiMeta($pg['page'], $pg['limit'], $total));
