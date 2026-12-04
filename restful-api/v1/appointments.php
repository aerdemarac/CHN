<?php
declare(strict_types=1);

$apiAuthId = (int) $auth['api_auth_id'];

$patCheck = $pdo->prepare('SELECT patient_id FROM `patient` WHERE patient_id = :patient_id LIMIT 1');
$patCheck->execute([':patient_id' => $patientId]);
if ($patCheck->fetch() === false) {
    chnApiJsonError('NOT_FOUND', 'Patient not found.', 404, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}/appointments', $clientIp);
}

$pg = chnApiPagination();

$countStmt = $pdo->prepare('SELECT COUNT(*) FROM `appointment` WHERE patient_id = :patient_id');
$countStmt->execute([':patient_id' => $patientId]);
$total = (int) $countStmt->fetchColumn();

$sql = "SELECT a.appointment_id, a.case_id, a.patient_id, a.appointment_date, a.appointment_time,
               a.appointment_status,
               d.department_id, d.department_name,
               h.hospital_id, h.hospital_name,
               CONCAT(du.name, ' ', du.surname) AS doctor_name
          FROM `appointment` a
          JOIN `department` d ON d.department_id = a.department_id
          JOIN `hospital` h ON h.hospital_id = d.hospital_id
          JOIN `doctor` doc ON doc.doctor_id = a.doctor_id
          JOIN `user` du ON du.user_id = doc.user_id
         WHERE a.patient_id = :patient_id
         ORDER BY a.appointment_date DESC, a.appointment_time DESC
         LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
$stmt->bindValue(':patient_id', $patientId, PDO::PARAM_INT);
$stmt->bindValue(':limit', $pg['limit'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

foreach ($rows as &$r) {
    $r['appointment_id'] = (int) $r['appointment_id'];
    $r['case_id'] = (int) $r['case_id'];
    $r['patient_id'] = (int) $r['patient_id'];
    $r['department_id'] = (int) $r['department_id'];
    $r['hospital_id'] = (int) $r['hospital_id'];
}
unset($r);

chnApiLogCall($pdo, $apiAuthId, $method, '/api/v1/patients/{id}/appointments', 200, 'accepted', $clientIp);
chnApiJsonSuccess($rows, chnApiMeta($pg['page'], $pg['limit'], $total));
