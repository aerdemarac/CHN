<?php
declare(strict_types=1);

$apiAuthId = (int) $auth['api_auth_id'];
$pg = chnApiPagination();

$total = (int) $pdo->query('SELECT COUNT(*) FROM `hospital`')->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT hospital_id, hospital_name, hospital_type, city, address, phone
       FROM `hospital`
      ORDER BY hospital_name ASC
      LIMIT :limit OFFSET :offset'
);
$stmt->bindValue(':limit', $pg['limit'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();
$hospitals = $stmt->fetchAll();

if (!empty($hospitals)) {
    $ids = array_map(static fn(array $h): int => (int) $h['hospital_id'], $hospitals);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $deptStmt = $pdo->prepare(
        "SELECT department_id, department_name, hospital_id
           FROM `department`
          WHERE hospital_id IN ({$placeholders})
          ORDER BY department_name ASC"
    );
    $deptStmt->execute($ids);
    $byHospital = [];
    foreach ($deptStmt->fetchAll() as $d) {
        $hid = (int) $d['hospital_id'];
        $byHospital[$hid][] = [
            'department_id' => (int) $d['department_id'],
            'department_name' => $d['department_name'],
        ];
    }

    foreach ($hospitals as &$h) {
        $hid = (int) $h['hospital_id'];
        $h['hospital_id'] = $hid;
        $h['departments'] = $byHospital[$hid] ?? [];
    }
    unset($h);
}

chnApiLogCall($pdo, $apiAuthId, $method, '/api/v1/hospitals', 200, 'accepted', $clientIp);
chnApiJsonSuccess($hospitals, chnApiMeta($pg['page'], $pg['limit'], $total));
