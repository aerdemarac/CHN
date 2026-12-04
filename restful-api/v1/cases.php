<?php
declare(strict_types=1);

$apiAuthId = (int) $auth['api_auth_id'];

if ($action === 'by_patient') {
    $patCheck = $pdo->prepare('SELECT patient_id FROM `patient` WHERE patient_id = :patient_id LIMIT 1');
    $patCheck->execute([':patient_id' => $patientId]);
    if ($patCheck->fetch() === false) {
        chnApiJsonError('NOT_FOUND', 'Patient not found.', 404, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}/cases', $clientIp);
    }

    $where = ['c.patient_id = :patient_id'];
    $params = [':patient_id' => $patientId];

    if (isset($_GET['state']) && is_string($_GET['state']) && $_GET['state'] !== '') {
        $state = strtolower(trim($_GET['state']));
        if (!in_array($state, ['open', 'closed'], true)) {
            chnApiJsonError('VALIDATION_ERROR', 'Invalid state filter.', 422, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}/cases', $clientIp);
        }
        $where[] = 'c.case_state = :state';
        $params[':state'] = $state;
    }

    if (isset($_GET['tier']) && is_string($_GET['tier']) && $_GET['tier'] !== '') {
        $tier = strtolower(trim($_GET['tier']));
        if (!in_array($tier, ['orange', 'yellow', 'green'], true)) {
            chnApiJsonError('VALIDATION_ERROR', 'Invalid tier filter.', 422, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}/cases', $clientIp);
        }
        $where[] = 'c.tier_color = :tier';
        $params[':tier'] = $tier;
    }

    $whereSql = implode(' AND ', $where);
    $pg = chnApiPagination();

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `case` c WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $sql = "SELECT c.case_id, c.patient_id, c.case_state, c.tier_color, c.case_description,
                   c.created_at, c.closed_at,
                   d.department_id, d.department_name,
                   h.hospital_id, h.hospital_name,
                   CONCAT(du.name, ' ', du.surname) AS doctor_name
              FROM `case` c
              JOIN `department` d ON d.department_id = c.department_id
              JOIN `hospital` h ON h.hospital_id = d.hospital_id
              LEFT JOIN `doctor` doc ON doc.doctor_id = c.doctor_id
              LEFT JOIN `user` du ON du.user_id = doc.user_id
             WHERE {$whereSql}
             ORDER BY c.created_at DESC
             LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $pg['limit'], PDO::PARAM_INT);
    $stmt->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    foreach ($rows as &$r) {
        $r['case_id'] = (int) $r['case_id'];
        $r['patient_id'] = (int) $r['patient_id'];
        $r['department_id'] = (int) $r['department_id'];
        $r['hospital_id'] = (int) $r['hospital_id'];
    }
    unset($r);

    chnApiLogCall($pdo, $apiAuthId, $method, '/api/v1/patients/{id}/cases', 200, 'accepted', $clientIp);
    chnApiJsonSuccess($rows, chnApiMeta($pg['page'], $pg['limit'], $total));
}

if ($action === 'get') {
    $stmt = $pdo->prepare(
        "SELECT c.case_id, c.patient_id, c.case_state, c.tier_color, c.case_description,
                c.created_at, c.closed_at,
                d.department_id, d.department_name,
                h.hospital_id, h.hospital_name,
                CONCAT(du.name, ' ', du.surname) AS doctor_name
           FROM `case` c
           JOIN `department` d ON d.department_id = c.department_id
           JOIN `hospital` h ON h.hospital_id = d.hospital_id
           LEFT JOIN `doctor` doc ON doc.doctor_id = c.doctor_id
           LEFT JOIN `user` du ON du.user_id = doc.user_id
          WHERE c.case_id = :case_id
          LIMIT 1"
    );
    $stmt->execute([':case_id' => $caseId]);
    $caseRow = $stmt->fetch();
    if ($caseRow === false) {
        chnApiJsonError('NOT_FOUND', 'Medical case not found.', 404, $pdo, $apiAuthId, $method, '/api/v1/cases/{id}', $clientIp);
    }

    $diagStmt = $pdo->prepare(
        "SELECT dg.diagnosis_id, dg.diagnosis_text, dg.icd_code, dg.diagnosed_at,
                CONCAT(du.name, ' ', du.surname) AS doctor_name
           FROM `diagnosis` dg
           LEFT JOIN `doctor` doc ON doc.doctor_id = dg.doctor_id
           LEFT JOIN `user` du ON du.user_id = doc.user_id
          WHERE dg.case_id = :case_id
          ORDER BY dg.diagnosed_at DESC"
    );
    $diagStmt->execute([':case_id' => $caseId]);
    $diagnoses = $diagStmt->fetchAll();

    $treatStmt = $pdo->prepare(
        "SELECT tr.treatment_id, tr.treatment_desc, tr.treatment_date, tr.treatment_status, tr.completed_at,
                CONCAT(du.name, ' ', du.surname) AS doctor_name
           FROM `treatment` tr
           LEFT JOIN `doctor` doc ON doc.doctor_id = tr.doctor_id
           LEFT JOIN `user` du ON du.user_id = doc.user_id
          WHERE tr.case_id = :case_id
          ORDER BY tr.treatment_date DESC"
    );
    $treatStmt->execute([':case_id' => $caseId]);
    $treatments = $treatStmt->fetchAll();

    $caseRow['case_id'] = (int) $caseRow['case_id'];
    $caseRow['patient_id'] = (int) $caseRow['patient_id'];
    $caseRow['department_id'] = (int) $caseRow['department_id'];
    $caseRow['hospital_id'] = (int) $caseRow['hospital_id'];
    $caseRow['diagnoses'] = $diagnoses;
    $caseRow['treatments'] = $treatments;

    chnApiLogCall($pdo, $apiAuthId, $method, '/api/v1/cases/{id}', 200, 'accepted', $clientIp);
    chnApiJsonSuccess($caseRow);
}
