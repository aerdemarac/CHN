<?php
declare(strict_types=1);

$apiAuthId = (int) $auth['api_auth_id'];

$from = isset($_GET['from']) && is_string($_GET['from']) ? trim($_GET['from']) : '';
$to = isset($_GET['to']) && is_string($_GET['to']) ? trim($_GET['to']) : '';
$hospitalId = isset($_GET['hospital_id']) && is_string($_GET['hospital_id']) ? trim($_GET['hospital_id']) : '';

if ($from !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    chnApiJsonError('VALIDATION_ERROR', 'Invalid from date (YYYY-MM-DD).', 422, $pdo, $apiAuthId, $method, '/api/v1/stats/overview', $clientIp);
}
if ($to !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    chnApiJsonError('VALIDATION_ERROR', 'Invalid to date (YYYY-MM-DD).', 422, $pdo, $apiAuthId, $method, '/api/v1/stats/overview', $clientIp);
}
if ($hospitalId !== '' && !ctype_digit($hospitalId)) {
    chnApiJsonError('VALIDATION_ERROR', 'Invalid hospital_id.', 422, $pdo, $apiAuthId, $method, '/api/v1/stats/overview', $clientIp);
}

$hospFilter = $hospitalId !== '' ? (int) $hospitalId : null;

// 1. Cases by state & tier
$caseWhere = ['1=1'];
$caseParams = [];
if ($from !== '') {
    $caseWhere[] = 'c.created_at >= :from_dt';
    $caseParams[':from_dt'] = $from . ' 00:00:00';
}
if ($to !== '') {
    $caseWhere[] = 'c.created_at <= :to_dt';
    $caseParams[':to_dt'] = $to . ' 23:59:59';
}
if ($hospFilter !== null) {
    $caseWhere[] = 'd.hospital_id = :hospital_id';
    $caseParams[':hospital_id'] = $hospFilter;
}
$caseStmt = $pdo->prepare(
    'SELECT c.case_state, c.tier_color, COUNT(*) AS cnt
       FROM `case` c
       JOIN `department` d ON d.department_id = c.department_id
      WHERE ' . implode(' AND ', $caseWhere) . '
      GROUP BY c.case_state, c.tier_color'
);
$caseStmt->execute($caseParams);
$caseStats = [];
foreach ($caseStmt->fetchAll() as $row) {
    $caseStats[] = [
        'case_state' => $row['case_state'],
        'tier_color' => $row['tier_color'],
        'count' => (int) $row['cnt'],
    ];
}

// 2. Emergencies by type & status
$emgWhere = ['1=1'];
$emgParams = [];
if ($from !== '') {
    $emgWhere[] = 'created_at >= :from_dt';
    $emgParams[':from_dt'] = $from . ' 00:00:00';
}
if ($to !== '') {
    $emgWhere[] = 'created_at <= :to_dt';
    $emgParams[':to_dt'] = $to . ' 23:59:59';
}
if ($hospFilter !== null) {
    $emgWhere[] = 'hospital_id = :hospital_id';
    $emgParams[':hospital_id'] = $hospFilter;
}
$emgStmt = $pdo->prepare(
    'SELECT emergency_type, status, COUNT(*) AS cnt
       FROM `emergency_log`
      WHERE ' . implode(' AND ', $emgWhere) . '
      GROUP BY emergency_type, status'
);
$emgStmt->execute($emgParams);
$emgStats = [];
foreach ($emgStmt->fetchAll() as $row) {
    $emgStats[] = [
        'emergency_type' => $row['emergency_type'],
        'status' => $row['status'],
        'count' => (int) $row['cnt'],
    ];
}

// 3. Appointments by status
$appWhere = ['1=1'];
$appParams = [];
if ($from !== '') {
    $appWhere[] = 'a.appointment_date >= :from_d';
    $appParams[':from_d'] = $from;
}
if ($to !== '') {
    $appWhere[] = 'a.appointment_date <= :to_d';
    $appParams[':to_d'] = $to;
}
if ($hospFilter !== null) {
    $appWhere[] = 'd.hospital_id = :hospital_id';
    $appParams[':hospital_id'] = $hospFilter;
}
$appStmt = $pdo->prepare(
    'SELECT a.appointment_status, COUNT(*) AS cnt
       FROM `appointment` a
       JOIN `department` d ON d.department_id = a.department_id
      WHERE ' . implode(' AND ', $appWhere) . '
      GROUP BY a.appointment_status'
);
$appStmt->execute($appParams);
$appStats = [];
foreach ($appStmt->fetchAll() as $row) {
    $appStats[] = [
        'appointment_status' => $row['appointment_status'],
        'count' => (int) $row['cnt'],
    ];
}

// 4. Top ICD-10 diagnoses (anonymized aggregate)
$diagWhere = ['dg.icd_code IS NOT NULL', "dg.icd_code <> ''"];
$diagParams = [];
if ($from !== '') {
    $diagWhere[] = 'dg.diagnosed_at >= :from_dt';
    $diagParams[':from_dt'] = $from . ' 00:00:00';
}
if ($to !== '') {
    $diagWhere[] = 'dg.diagnosed_at <= :to_dt';
    $diagParams[':to_dt'] = $to . ' 23:59:59';
}
if ($hospFilter !== null) {
    $diagWhere[] = 'd.hospital_id = :hospital_id';
    $diagParams[':hospital_id'] = $hospFilter;
}
$diagStmt = $pdo->prepare(
    'SELECT dg.icd_code, COUNT(*) AS cnt
       FROM `diagnosis` dg
       JOIN `case` c ON c.case_id = dg.case_id
       JOIN `department` d ON d.department_id = c.department_id
      WHERE ' . implode(' AND ', $diagWhere) . '
      GROUP BY dg.icd_code
      ORDER BY cnt DESC
      LIMIT 10'
);
$diagStmt->execute($diagParams);
$diagStats = [];
foreach ($diagStmt->fetchAll() as $row) {
    $diagStats[] = [
        'icd_code' => $row['icd_code'],
        'count' => (int) $row['cnt'],
    ];
}

chnApiLogCall($pdo, $apiAuthId, $method, '/api/v1/stats/overview', 200, 'accepted', $clientIp);
chnApiJsonSuccess([
    'filters' => [
        'from' => $from !== '' ? $from : null,
        'to' => $to !== '' ? $to : null,
        'hospital_id' => $hospFilter,
    ],
    'cases' => $caseStats,
    'emergencies' => $emgStats,
    'appointments' => $appStats,
    'top_icd_codes' => $diagStats,
]);
