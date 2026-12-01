<?php
declare(strict_types=1);

$chnProjectRoot = dirname(__DIR__);
require_once $chnProjectRoot . '/backend/auth.php';
require_once $chnProjectRoot . '/backend/db.php';
require_once $chnProjectRoot . '/include/i18n.php';
require_once $chnProjectRoot . '/include/departments.php';

$sessionUser = requireRole(['patient', 'doctor', 'healthcare_staff', 'admin'], false);
$dashboardRole = $sessionUser['role'];
$userId = $sessionUser['user_id'];

$dashboardRoles = [
    'patient'          => t('role.patient'),
    'doctor'           => t('role.doctor'),
    'healthcare_staff' => t('role.healthcare_staff'),
    'admin'            => t('role.admin'),
];

$dashboardToday = new DateTimeImmutable('today');
$dashboardTodayKey = $dashboardToday->format('Y-m-d');

$dashboardTiers = [
    'orange' => ['label' => t('tier.orange'), 'note' => t('tier.orange_note'), 'order' => 0],
    'yellow' => ['label' => t('tier.yellow'), 'note' => t('tier.yellow_note'), 'order' => 1],
    'green'  => ['label' => t('tier.green'),  'note' => t('tier.green_note'),  'order' => 2],
];

$dashboardAppointmentStatuses = [
    'pending'   => ['label' => t('appointment_status.pending'),   'badge' => 'warning'],
    'confirmed' => ['label' => t('appointment_status.confirmed'), 'badge' => 'success'],
    'cancelled' => ['label' => t('appointment_status.cancelled'), 'badge' => 'danger'],
    'completed' => ['label' => t('appointment_status.completed'), 'badge' => 'neutral'],
];

$dashboardCaseStates = [
    'open'   => ['label' => t('case_state.open'),   'badge' => 'info'],
    'closed' => ['label' => t('case_state.closed'), 'badge' => 'neutral'],
];

function dashboardEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dashboardNumber(int $value): string
{
    return number_format($value, 0, '', t('dashboard.thousands_separator'));
}

function dashboardLowerFirst(string $value): string
{
    return mb_strtolower(mb_substr($value, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($value, 1, null, 'UTF-8');
}

function dashboardPage(?string $file): ?string
{
    if ($file === null) {
        return null;
    }

    $pathOnly = strtok($file, '?') ?: $file;
    if (is_file(dirname(__DIR__) . '/' . $pathOnly) || is_file(__DIR__ . '/' . basename($pathOnly))) {
        return $file;
    }

    return null;
}

function dashboardButton(string $label, ?string $file, string $class): string
{
    $page = dashboardPage($file);

    if ($page === null) {
        return '<button type="button" class="' . $class . '" disabled>' . dashboardEscape($label) . '</button>';
    }

    return '<a class="' . $class . '" href="' . dashboardEscape($page) . '">' . dashboardEscape($label) . '</a>';
}

function dashboardRelativeDay(?string $date, DateTimeImmutable $today): string
{
    $parsed = ($date !== null && $date !== '') ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
    if ($parsed === false) {
        return t('dashboard.today');
    }

    $days = (int) $parsed->diff($today)->format('%r%a');

    if ($days === 0) {
        return t('dashboard.today');
    }
    if ($days === 1) {
        return t('dashboard.tomorrow');
    }
    if ($days === -1) {
        return t('dashboard.yesterday');
    }
    if ($days < 0) {
        return tn('dashboard.days_ago', abs($days));
    }

    return tn('dashboard.in_days', $days);
}

function dashboardTierBadge(string $tier, array $tiers): string
{
    if (!isset($tiers[$tier])) {
        return '';
    }

    return '<span class="tier-badge tier-badge--' . dashboardEscape($tier) . '">'
        . dashboardEscape($tiers[$tier]['label'] . ' · ' . $tiers[$tier]['note'])
        . '</span>';
}

function dashboardStatusBadge(string $value, array $statuses): string
{
    $status = $statuses[$value] ?? ['label' => $value, 'badge' => 'neutral'];

    return '<span class="badge badge--' . dashboardEscape($status['badge']) . '">'
        . dashboardEscape($status['label'])
        . '</span>';
}

function dashboardSortCases(array $cases, array $tiers): array
{
    usort($cases, static function (array $a, array $b) use ($tiers): int {
        return [
            $a['case_state'] === 'open' ? 0 : 1,
            $tiers[$a['tier_color']]['order'] ?? 9,
            -((int) $a['case_id']),
        ] <=> [
            $b['case_state'] === 'open' ? 0 : 1,
            $tiers[$b['tier_color']]['order'] ?? 9,
            -((int) $b['case_id']),
        ];
    });

    return $cases;
}

$firstName = trim($sessionUser['name']);
$surname = trim($sessionUser['surname']);
$dashboardGreeting = $dashboardRole === 'doctor'
    ? t('dashboard.doctor_name', ['surname' => $surname !== '' ? $surname : $firstName])
    : ($firstName !== '' ? $firstName : ($dashboardRoles[$dashboardRole] ?? 'CHN'));

$dashboardAppointments = [];
$dashboardUpcoming = [];
$dashboardTodayAppointments = [];
$dashboardCases = [];
$dashboardOpenCaseRows = [];
$dashboardCasesById = [];
$dashboardFeedback = [];
$dashboardEmergencies = [];
$dashboardOpenCases = 0;
$dashboardCompletedVisits = 0;
$dashboardNeedsCare = 0;
$dashboardEmergenciesToday = 0;
$dashboardTierCounts = ['orange' => 0, 'yellow' => 0, 'green' => 0];
$dashboardTierTotal = 0;
$dashboardDepartment = '';
$dashboardHospitalName = null;
$dashboardUserCounts = ['patient' => 0, 'doctor' => 0, 'healthcare_staff' => 0, 'admin' => 0];
$dashboardUserTotal = 0;
$dashboardEstablishmentStaffTotal = 0;
$dashboardOpenComplaints = 0;
$dashboardUserRoleNotes = [
    'patient'          => t('dashboard.self_registered'),
    'doctor'           => t('dashboard.created_by_admins'),
    'healthcare_staff' => t('dashboard.created_by_admins'),
    'admin'            => t('dashboard.created_by_admins'),
];

try {
    $pdo = chnGetPdo();
    $scope = chnGetUserHospitalScope($pdo, $sessionUser);

    if ($dashboardRole === 'patient') {
        $patStmt = $pdo->prepare('SELECT patient_id FROM `patient` WHERE user_id = :user_id LIMIT 1');
        $patStmt->execute([':user_id' => $userId]);
        $patRow = $patStmt->fetch();

        if ($patRow !== false) {
            $patientId = (int) $patRow['patient_id'];

            $apptStmt = $pdo->prepare(
                "SELECT a.appointment_id, a.case_id, a.appointment_date, a.appointment_time, a.appointment_status,
                        CONCAT('Dr. ', du.name, ' ', du.surname) AS doctor_name,
                        dep.department_name
                 FROM `appointment` a
                 INNER JOIN `doctor` d ON d.doctor_id = a.doctor_id
                 INNER JOIN `user` du ON du.user_id = d.user_id
                 INNER JOIN `department` dep ON dep.department_id = a.department_id
                 WHERE a.patient_id = :patient_id
                 ORDER BY a.appointment_date ASC, a.appointment_time ASC"
            );
            $apptStmt->execute([':patient_id' => $patientId]);
            foreach ($apptStmt->fetchAll() as $row) {
                $item = [
                    'appointment_id'     => (int) $row['appointment_id'],
                    'case_id'            => (int) $row['case_id'],
                    'appointment_date'   => (string) $row['appointment_date'],
                    'appointment_time'   => (string) $row['appointment_time'],
                    'appointment_status' => (string) $row['appointment_status'],
                    'doctor_name'        => trim((string) $row['doctor_name']),
                    'department_name'    => chnDepartmentLabel((string) $row['department_name']),
                ];
                $dashboardAppointments[] = $item;
                if ($item['appointment_date'] >= $dashboardTodayKey && in_array($item['appointment_status'], ['pending', 'confirmed'], true)) {
                    $dashboardUpcoming[] = $item;
                }
                if ($item['appointment_status'] === 'completed') {
                    $dashboardCompletedVisits += 1;
                }
            }

            $caseStmt = $pdo->prepare(
                "SELECT c.case_id, c.tier_color, c.case_state, c.case_description,
                        dep.department_name,
                        (SELECT t.treatment_desc FROM `treatment` t
                         WHERE t.case_id = c.case_id
                         ORDER BY t.treatment_date DESC, t.treatment_id DESC LIMIT 1) AS latest_treatment
                 FROM `case` c
                 INNER JOIN `department` dep ON dep.department_id = c.department_id
                 WHERE c.patient_id = :patient_id"
            );
            $caseStmt->execute([':patient_id' => $patientId]);
            $rawCases = [];
            foreach ($caseStmt->fetchAll() as $row) {
                $desc = trim((string) ($row['latest_treatment'] ?? ''));
                if ($desc === '') {
                    $desc = trim((string) ($row['case_description'] ?? ''));
                }
                $rawCases[] = [
                    'case_id'         => (int) $row['case_id'],
                    'department_name' => chnDepartmentLabel((string) $row['department_name']),
                    'tier_color'      => (string) $row['tier_color'],
                    'case_state'      => (string) $row['case_state'],
                    'treatment_desc'  => $desc,
                ];
            }
            $dashboardCases = dashboardSortCases($rawCases, $dashboardTiers);
            $dashboardOpenCases = count(array_filter($dashboardCases, static fn(array $item): bool => $item['case_state'] === 'open'));
        }

        $fbStmt = $pdo->prepare(
            "SELECT f.feedback_id, f.feedback_msg, f.feedback_date, r.response_date
             FROM `feedback` f
             LEFT JOIN `response` r ON r.feedback_id = f.feedback_id
             WHERE f.user_id = :user_id
             ORDER BY f.feedback_date DESC, f.feedback_id DESC
             LIMIT 2"
        );
        $fbStmt->execute([':user_id' => $userId]);
        foreach ($fbStmt->fetchAll() as $row) {
            $dashboardFeedback[] = [
                'feedback_id'   => (int) $row['feedback_id'],
                'feedback_msg'  => (string) $row['feedback_msg'],
                'feedback_date' => (string) $row['feedback_date'],
                'response_date' => $row['response_date'] !== null ? (string) $row['response_date'] : null,
            ];
        }
    } elseif ($dashboardRole === 'doctor') {
        $dashboardDepartment = $scope['department_name'] !== null
            ? chnDepartmentLabel((string) $scope['department_name'])
            : t('role.doctor');

        $docStmt = $pdo->prepare('SELECT doctor_id, department_id FROM `doctor` WHERE user_id = :user_id LIMIT 1');
        $docStmt->execute([':user_id' => $userId]);
        $docRow = $docStmt->fetch();

        if ($docRow !== false) {
            $doctorId = (int) $docRow['doctor_id'];
            $departmentId = (int) $docRow['department_id'];

            $caseStmt = $pdo->prepare(
                "SELECT c.case_id, c.tier_color, c.case_state, c.case_description,
                        CONCAT(pu.name, ' ', pu.surname) AS patient_name,
                        (SELECT t.treatment_desc FROM `treatment` t
                         WHERE t.case_id = c.case_id
                         ORDER BY t.treatment_date DESC, t.treatment_id DESC LIMIT 1) AS latest_treatment
                 FROM `case` c
                 INNER JOIN `patient` p ON p.patient_id = c.patient_id
                 INNER JOIN `user` pu ON pu.user_id = p.user_id
                 WHERE c.department_id = :department_id"
            );
            $caseStmt->execute([':department_id' => $departmentId]);
            $rawCases = [];
            foreach ($caseStmt->fetchAll() as $row) {
                $desc = trim((string) ($row['latest_treatment'] ?? ''));
                if ($desc === '') {
                    $desc = trim((string) ($row['case_description'] ?? ''));
                }
                $rawCases[] = [
                    'case_id'        => (int) $row['case_id'],
                    'patient_name'   => trim((string) $row['patient_name']),
                    'tier_color'     => (string) $row['tier_color'],
                    'case_state'     => (string) $row['case_state'],
                    'treatment_desc' => $desc,
                ];
            }
            $dashboardCases = dashboardSortCases($rawCases, $dashboardTiers);
            $dashboardCasesById = array_column($dashboardCases, null, 'case_id');
            $dashboardOpenCaseRows = array_values(array_filter(
                $dashboardCases,
                static fn(array $item): bool => $item['case_state'] === 'open'
            ));
            $dashboardOpenCases = count($dashboardOpenCaseRows);
            $dashboardNeedsCare = count(array_filter(
                $dashboardOpenCaseRows,
                static fn(array $item): bool => $item['tier_color'] === 'orange'
            ));

            $apptStmt = $pdo->prepare(
                "SELECT a.appointment_id, a.case_id, a.appointment_date, a.appointment_time, a.appointment_status,
                        CONCAT(pu.name, ' ', pu.surname) AS patient_name,
                        c.tier_color
                 FROM `appointment` a
                 INNER JOIN `patient` p ON p.patient_id = a.patient_id
                 INNER JOIN `user` pu ON pu.user_id = p.user_id
                 INNER JOIN `case` c ON c.case_id = a.case_id
                 WHERE a.doctor_id = :doctor_id
                   AND a.appointment_date = CURDATE()
                   AND a.appointment_status <> 'cancelled'
                 ORDER BY a.appointment_time ASC"
            );
            $apptStmt->execute([':doctor_id' => $doctorId]);
            foreach ($apptStmt->fetchAll() as $row) {
                $dashboardTodayAppointments[] = [
                    'appointment_id'     => (int) $row['appointment_id'],
                    'case_id'            => (int) $row['case_id'],
                    'appointment_date'   => (string) $row['appointment_date'],
                    'appointment_time'   => (string) $row['appointment_time'],
                    'appointment_status' => (string) $row['appointment_status'],
                    'patient_name'       => trim((string) $row['patient_name']),
                    'tier_color'         => (string) $row['tier_color'],
                ];
            }
        }
    } elseif ($dashboardRole === 'healthcare_staff') {
        $staffHospitalId = $scope['hospital_id'];
        $dashboardHospitalName = $scope['hospital_name'];

        $emTodayStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM `emergency_log` e
             WHERE ((e.status = 'pending' AND e.hospital_id IS NULL)
                    OR (:hosp_id IS NOT NULL AND e.hospital_id = :hosp_id_match))
               AND COALESCE(e.emergency_date, DATE(e.created_at)) = CURDATE()"
        );
        $emTodayStmt->execute([
            ':hosp_id' => $staffHospitalId,
            ':hosp_id_match' => $staffHospitalId,
        ]);
        $dashboardEmergenciesToday = (int) $emTodayStmt->fetchColumn();

        $emStmt = $pdo->prepare(
            "SELECT e.emergency_id,
                    COALESCE(e.emergency_date, DATE(e.created_at)) AS emergency_date,
                    COALESCE(e.emergency_time, TIME(e.created_at)) AS emergency_time,
                    e.gps_location, e.manual_address, e.anon_name,
                    CONCAT(u.name, ' ', u.surname) AS registered_name,
                    p.full_address AS account_address
             FROM `emergency_log` e
             LEFT JOIN `user` u ON u.user_id = e.user_id
             LEFT JOIN `patient` p ON p.user_id = e.user_id
             WHERE (e.status = 'pending' AND e.hospital_id IS NULL)
                OR (:hosp_id IS NOT NULL AND e.hospital_id = :hosp_id_match)
             ORDER BY COALESCE(e.emergency_date, DATE(e.created_at)) DESC,
                      COALESCE(e.emergency_time, TIME(e.created_at)) DESC,
                      e.emergency_id DESC
             LIMIT 5"
        );
        $emStmt->execute([
            ':hosp_id' => $staffHospitalId,
            ':hosp_id_match' => $staffHospitalId,
        ]);
        foreach ($emStmt->fetchAll() as $row) {
            $regName = trim((string) ($row['registered_name'] ?? ''));
            $anonName = trim((string) ($row['anon_name'] ?? ''));
            $callerName = $regName !== '' ? $regName : ($anonName !== '' ? $anonName : t('emergency.anonymous'));
            $locParts = array_values(array_unique(array_filter([
                trim((string) ($row['gps_location'] ?? '')),
                trim((string) ($row['manual_address'] ?? '')),
                trim((string) ($row['account_address'] ?? '')),
            ], static fn(string $v): bool => $v !== '')));
            $locationText = $locParts !== [] ? implode(' · ', $locParts) : t('emergency.not_available');

            $dashboardEmergencies[] = [
                'emergency_id'       => (int) $row['emergency_id'],
                'patient_name'       => $callerName,
                'emergency_date'     => (string) ($row['emergency_date'] ?? $dashboardTodayKey),
                'emergency_time'     => (string) ($row['emergency_time'] ?? '00:00:00'),
                'emergency_location' => $locationText,
            ];
        }

        $tierStmt = $pdo->prepare(
            "SELECT c.tier_color, COUNT(*) AS cnt
             FROM `case` c
             INNER JOIN `department` dep ON dep.department_id = c.department_id
             WHERE c.case_state = 'open'
               AND (:hosp_id IS NULL OR dep.hospital_id = :hosp_id_match)
             GROUP BY c.tier_color"
        );
        $tierStmt->execute([
            ':hosp_id' => $staffHospitalId,
            ':hosp_id_match' => $staffHospitalId,
        ]);
        foreach ($tierStmt->fetchAll() as $row) {
            $tier = (string) $row['tier_color'];
            if (isset($dashboardTierCounts[$tier])) {
                $dashboardTierCounts[$tier] = (int) $row['cnt'];
            }
        }
        $dashboardTierTotal = array_sum($dashboardTierCounts);

        $apptStmt = $pdo->prepare(
            "SELECT a.appointment_time, a.appointment_status,
                    CONCAT(pu.name, ' ', pu.surname) AS patient_name,
                    CONCAT('Dr. ', du.name, ' ', du.surname) AS doctor_name,
                    dep.department_name
             FROM `appointment` a
             INNER JOIN `patient` p ON p.patient_id = a.patient_id
             INNER JOIN `user` pu ON pu.user_id = p.user_id
             INNER JOIN `doctor` d ON d.doctor_id = a.doctor_id
             INNER JOIN `user` du ON du.user_id = d.user_id
             INNER JOIN `department` dep ON dep.department_id = a.department_id
             WHERE a.appointment_date = CURDATE()
               AND (:hosp_id IS NULL OR dep.hospital_id = :hosp_id_match)
             ORDER BY a.appointment_time ASC"
        );
        $apptStmt->execute([
            ':hosp_id' => $staffHospitalId,
            ':hosp_id_match' => $staffHospitalId,
        ]);
        foreach ($apptStmt->fetchAll() as $row) {
            $dashboardAppointments[] = [
                'appointment_time'   => (string) $row['appointment_time'],
                'patient_name'       => trim((string) $row['patient_name']),
                'doctor_name'        => trim((string) $row['doctor_name']),
                'department_name'    => chnDepartmentLabel((string) $row['department_name']),
                'appointment_status' => (string) $row['appointment_status'],
            ];
        }
    } elseif ($dashboardRole === 'admin') {
        foreach ($pdo->query('SELECT role, COUNT(*) AS cnt FROM `user` GROUP BY role')->fetchAll() as $row) {
            $rKey = (string) $row['role'];
            if (isset($dashboardUserCounts[$rKey])) {
                $dashboardUserCounts[$rKey] = (int) $row['cnt'];
            }
        }
        $dashboardUserTotal = array_sum($dashboardUserCounts);
        $dashboardEstablishmentStaffTotal = $dashboardUserTotal - $dashboardUserCounts['patient'];

        $dashboardOpenComplaints = (int) $pdo->query(
            'SELECT COUNT(*) FROM `feedback` f LEFT JOIN `response` r ON r.feedback_id = f.feedback_id WHERE r.response_id IS NULL'
        )->fetchColumn();

        $fbStmt = $pdo->query(
            "SELECT f.feedback_id, f.feedback_msg, f.feedback_date,
                    CONCAT(u.name, ' ', u.surname) AS user_name,
                    r.response_date
             FROM `feedback` f
             INNER JOIN `user` u ON u.user_id = f.user_id
             LEFT JOIN `response` r ON r.feedback_id = f.feedback_id
             ORDER BY (r.response_id IS NOT NULL) ASC, f.feedback_date DESC, f.feedback_id DESC
             LIMIT 4"
        );
        foreach ($fbStmt->fetchAll() as $row) {
            $dashboardFeedback[] = [
                'feedback_id'   => (int) $row['feedback_id'],
                'user_name'     => trim((string) $row['user_name']),
                'feedback_msg'  => (string) $row['feedback_msg'],
                'feedback_date' => (string) $row['feedback_date'],
                'response_date' => $row['response_date'] !== null ? (string) $row['response_date'] : null,
            ];
        }
    }
} catch (Throwable $e) {
    chnLogError('Dashboard load error: ' . $e->getMessage());
}

$chnPageTitle = t('nav.dashboard');
$chnUserName = trim($sessionUser['name'] . ' ' . $sessionUser['surname']);
$chnUserRole = $dashboardRole;
?>
<!DOCTYPE html>
<html lang="<?= dashboardEscape(chnLang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CHN | <?= te('nav.dashboard') ?></title>
    <link rel="icon" type="image/x-icon" href="../assets/icon.ico">
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime($chnProjectRoot . '/css/style.css') ?>">
    <link rel="stylesheet" href="../css/dashboard.css?v=<?= filemtime($chnProjectRoot . '/css/dashboard.css') ?>">
    <script src="../js/sidebar.js?v=<?= filemtime($chnProjectRoot . '/js/sidebar.js') ?>" defer></script>
    <script src="../js/topbar.js?v=<?= filemtime($chnProjectRoot . '/js/topbar.js') ?>" defer></script>
    <script src="../js/dashboard.js?v=<?= filemtime($chnProjectRoot . '/js/dashboard.js') ?>" defer></script>
</head>
<body>
<?php
require $chnProjectRoot . '/include/left-sidebar.php';
require $chnProjectRoot . '/include/top-bar.php';
?>

<main class="content" id="main-content" tabindex="-1">
    <div class="content__inner dashboard">
        <div class="page-header">
            <div>
                <h1 class="page-header__title"><?= te('dashboard.welcome', ['name' => $dashboardGreeting]) ?></h1>
                <p class="page-header__subtitle">
                    <?= dashboardEscape(chnDate($dashboardToday, 'full')) ?>
                    <?php if ($dashboardRole === 'patient'): ?>
                        · <?= te('dashboard.subtitle_patient') ?>
                    <?php elseif ($dashboardRole === 'doctor'): ?>
                        · <?= dashboardEscape($dashboardDepartment) ?>
                        · <?= dashboardEscape(tn('dashboard.subtitle_doctor', count($dashboardTodayAppointments))) ?>
                    <?php elseif ($dashboardRole === 'healthcare_staff'): ?>
                        · <?= $dashboardHospitalName !== null ? dashboardEscape($dashboardHospitalName) . ' · ' : '' ?><?= te('dashboard.subtitle_staff') ?>
                    <?php elseif ($dashboardRole === 'admin'): ?>
                        · <?= te('dashboard.subtitle_admin') ?>
                    <?php endif; ?>
                </p>
            </div>
            <?php if ($dashboardRole === 'patient'): ?>
                <div class="page-header__actions">
                    <?= dashboardButton(t('dashboard.book_appointment'), 'appointments.php', 'btn btn--primary') ?>
                </div>
            <?php elseif ($dashboardRole === 'doctor'): ?>
                <div class="page-header__actions">
                    <?= dashboardButton(t('dashboard.add_diagnosis'), 'medical-cases.php', 'btn btn--primary') ?>
                </div>
            <?php elseif ($dashboardRole === 'admin'): ?>
                <div class="page-header__actions">
                    <?= dashboardButton(t('dashboard.create_staff_account'), 'user-management.php?form=create', 'btn btn--primary') ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($dashboardRole === 'patient'): ?>
            <section class="grid grid--3" aria-label="<?= te('dashboard.summary') ?>">
                <div class="stat-card">
                    <div class="stat-card__icon">
                        <span class="icon icon--calendar" aria-hidden="true"></span>
                    </div>
                    <div>
                        <p class="stat-card__label"><?= te('dashboard.upcoming_appointments') ?></p>
                        <p class="stat-card__value"><?= count($dashboardUpcoming) ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card__icon stat-card__icon--warning">
                        <span class="icon icon--cases" aria-hidden="true"></span>
                    </div>
                    <div>
                        <p class="stat-card__label"><?= te('dashboard.open_cases') ?></p>
                        <p class="stat-card__value"><?= $dashboardOpenCases ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card__icon stat-card__icon--success">
                        <span class="icon icon--records" aria-hidden="true"></span>
                    </div>
                    <div>
                        <p class="stat-card__label"><?= te('dashboard.completed_visits') ?></p>
                        <p class="stat-card__value"><?= $dashboardCompletedVisits ?></p>
                    </div>
                </div>
            </section>

            <div class="grid grid--2 dashboard-section">
                <section class="card" aria-labelledby="dashboard-appointments-title">
                    <header class="card__header">
                        <div>
                            <h2 class="card__title" id="dashboard-appointments-title"><?= te('dashboard.upcoming_appointments') ?></h2>
                            <p class="card__subtitle"><?= te('dashboard.upcoming_subtitle') ?></p>
                        </div>
                        <?= dashboardButton(t('dashboard.view_all'), 'appointments.php', 'btn btn--outline btn--sm') ?>
                    </header>

                    <?php if ($dashboardUpcoming === []): ?>
                        <div class="empty-state">
                            <p class="empty-state__title"><?= te('dashboard.no_upcoming_title') ?></p>
                            <p class="empty-state__text"><?= te('dashboard.no_upcoming_text') ?></p>
                        </div>
                    <?php else: ?>
                        <ul class="dashboard-list">
                            <?php foreach ($dashboardUpcoming as $dashboardItem): ?>
                                <?php $dashboardWhen = new DateTimeImmutable($dashboardItem['appointment_date'] . ' ' . $dashboardItem['appointment_time']); ?>
                                <li class="dashboard-item dashboard-item--appointment">
                                    <time class="dashboard-date" datetime="<?= dashboardEscape($dashboardWhen->format('Y-m-d\TH:i')) ?>">
                                        <span class="dashboard-date__month"><?= dashboardEscape(chnDate($dashboardWhen, 'month_short')) ?></span>
                                        <span class="dashboard-date__day"><?= dashboardEscape($dashboardWhen->format('j')) ?></span>
                                    </time>
                                    <div class="dashboard-item__body">
                                        <p class="dashboard-item__title"><?= dashboardEscape($dashboardItem['doctor_name']) ?></p>
                                        <p class="dashboard-item__meta">
                                            <?= dashboardEscape($dashboardItem['department_name']) ?>
                                            · <?= dashboardEscape($dashboardWhen->format('H:i')) ?>
                                            · <?= dashboardEscape(dashboardRelativeDay($dashboardItem['appointment_date'], $dashboardToday)) ?>
                                        </p>
                                    </div>
                                    <?= dashboardStatusBadge($dashboardItem['appointment_status'], $dashboardAppointmentStatuses) ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>

                <section class="card" aria-labelledby="dashboard-cases-title">
                    <header class="card__header">
                        <div>
                            <h2 class="card__title" id="dashboard-cases-title"><?= te('dashboard.my_cases') ?></h2>
                            <p class="card__subtitle"><?= te('dashboard.my_cases_subtitle') ?></p>
                        </div>
                        <?= dashboardButton(t('dashboard.medical_cases'), 'medical-cases.php', 'btn btn--outline btn--sm') ?>
                    </header>

                    <?php if ($dashboardCases === []): ?>
                        <div class="empty-state">
                            <p class="empty-state__title"><?= te('dashboard.no_cases_title') ?></p>
                            <p class="empty-state__text"><?= te('dashboard.no_cases_text') ?></p>
                        </div>
                    <?php else: ?>
                        <ul class="dashboard-list">
                            <?php foreach ($dashboardCases as $dashboardItem): ?>
                                <li class="dashboard-item dashboard-item--wrap">
                                    <div class="dashboard-item__body">
                                        <p class="dashboard-item__title">
                                            <?= dashboardEscape($dashboardItem['department_name']) ?>
                                            <span class="dashboard-item__id">#<?= (int) $dashboardItem['case_id'] ?></span>
                                        </p>
                                        <p class="dashboard-item__meta"><?= dashboardEscape($dashboardItem['treatment_desc']) ?></p>
                                    </div>
                                    <div class="dashboard-item__tags">
                                        <?= dashboardTierBadge($dashboardItem['tier_color'], $dashboardTiers) ?>
                                        <?= dashboardStatusBadge($dashboardItem['case_state'], $dashboardCaseStates) ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            </div>

            <section class="card dashboard-section" aria-labelledby="dashboard-feedback-title">
                <header class="card__header">
                    <div>
                        <h2 class="card__title" id="dashboard-feedback-title"><?= te('dashboard.my_feedback') ?></h2>
                        <p class="card__subtitle"><?= te('dashboard.my_feedback_subtitle') ?></p>
                    </div>
                    <?= dashboardButton(t('dashboard.view_all'), 'feedback.php', 'btn btn--outline btn--sm') ?>
                </header>

                <?php if ($dashboardFeedback === []): ?>
                    <div class="empty-state">
                        <p class="empty-state__title"><?= te('dashboard.no_feedback_sent_title') ?></p>
                        <p class="empty-state__text"><?= te('dashboard.no_feedback_sent_text') ?></p>
                    </div>
                <?php else: ?>
                    <ul class="dashboard-list">
                        <?php foreach ($dashboardFeedback as $dashboardItem): ?>
                            <li class="dashboard-item dashboard-item--wrap">
                                <div class="dashboard-item__body">
                                    <p class="dashboard-item__title">
                                        <?= dashboardEscape($dashboardItem['feedback_msg']) ?>
                                    </p>
                                    <p class="dashboard-item__meta">
                                        #<?= (int) $dashboardItem['feedback_id'] ?>
                                        · <?= te('dashboard.sent_when', ['when' => dashboardLowerFirst(dashboardRelativeDay($dashboardItem['feedback_date'], $dashboardToday))]) ?>
                                        <?php if ($dashboardItem['response_date'] !== null): ?>
                                            · <?= te('dashboard.answered_when', ['when' => dashboardLowerFirst(dashboardRelativeDay($dashboardItem['response_date'], $dashboardToday))]) ?>
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <div class="dashboard-item__tags">
                                    <?php if ($dashboardItem['response_date'] === null): ?>
                                        <span class="badge badge--warning"><?= te('dashboard.feedback_open') ?></span>
                                    <?php else: ?>
                                        <span class="badge badge--success"><?= te('dashboard.feedback_answered') ?></span>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        <?php elseif ($dashboardRole === 'doctor'): ?>
            <section class="grid grid--3" aria-label="<?= te('dashboard.summary') ?>">
                <div class="stat-card">
                    <div class="stat-card__icon">
                        <span class="icon icon--calendar" aria-hidden="true"></span>
                    </div>
                    <div>
                        <p class="stat-card__label"><?= te('dashboard.appointments_today') ?></p>
                        <p class="stat-card__value"><?= count($dashboardTodayAppointments) ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card__icon stat-card__icon--primary">
                        <span class="icon icon--cases" aria-hidden="true"></span>
                    </div>
                    <div>
                        <p class="stat-card__label"><?= te('dashboard.open_cases_in', ['department' => $dashboardDepartment]) ?></p>
                        <p class="stat-card__value"><?= $dashboardOpenCases ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card__icon stat-card__icon--warning">
                        <span class="icon icon--records" aria-hidden="true"></span>
                    </div>
                    <div>
                        <p class="stat-card__label"><?= te('dashboard.orange_needs_care') ?></p>
                        <p class="stat-card__value"><?= $dashboardNeedsCare ?></p>
                    </div>
                </div>
            </section>

            <div class="dashboard-split dashboard-section">
                <section class="card" aria-labelledby="dashboard-today-title">
                    <header class="card__header">
                        <div>
                            <h2 class="card__title" id="dashboard-today-title"><?= te('dashboard.todays_appointments') ?></h2>
                            <p class="card__subtitle">
                                <?= dashboardEscape(chnDate($dashboardToday, 'weekday_day_month')) ?>
                                · <?= dashboardEscape(tn('dashboard.appointments_total', count($dashboardTodayAppointments))) ?>
                            </p>
                        </div>
                        <?= dashboardButton(t('dashboard.view_all'), 'appointments.php', 'btn btn--outline btn--sm') ?>
                    </header>

                    <?php if ($dashboardTodayAppointments === []): ?>
                        <div class="empty-state">
                            <p class="empty-state__title"><?= te('dashboard.no_appointments_today_title') ?></p>
                            <p class="empty-state__text"><?= te('dashboard.no_appointments_today_text') ?></p>
                        </div>
                    <?php else: ?>
                        <ul class="dashboard-list dashboard-list--scroll-5">
                            <?php foreach ($dashboardTodayAppointments as $dashboardItem): ?>
                                <?php $dashboardWhen = new DateTimeImmutable($dashboardItem['appointment_date'] . ' ' . $dashboardItem['appointment_time']); ?>
                                <li class="dashboard-item dashboard-item--appointment">
                                    <time class="dashboard-date dashboard-date--time" datetime="<?= dashboardEscape($dashboardWhen->format('Y-m-d\TH:i')) ?>">
                                        <?= dashboardEscape($dashboardWhen->format('H:i')) ?>
                                    </time>
                                    <div class="dashboard-item__body">
                                        <p class="dashboard-item__title"><?= dashboardEscape($dashboardItem['patient_name'] !== '' ? $dashboardItem['patient_name'] : t('dashboard.unknown_patient')) ?></p>
                                        <div class="dashboard-item__meta dashboard-item__meta--row">
                                            <span><?= te('dashboard.case_number', ['id' => (int) $dashboardItem['case_id']]) ?></span>
                                            <?= dashboardTierBadge($dashboardItem['tier_color'], $dashboardTiers) ?>
                                        </div>
                                    </div>
                                    <?= dashboardStatusBadge($dashboardItem['appointment_status'], $dashboardAppointmentStatuses) ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>

                <section class="card" aria-labelledby="dashboard-department-title">
                    <header class="card__header">
                        <div>
                            <h2 class="card__title" id="dashboard-department-title"><?= te('dashboard.open_cases') ?></h2>
                            <p class="card__subtitle"><?= te('dashboard.department_cases_subtitle', ['department' => $dashboardDepartment]) ?></p>
                        </div>
                        <div class="dashboard-filters">
                            <input type="search" class="form-control dashboard-filters__search" id="dashboard-case-search"
                                   placeholder="<?= te('dashboard.search_cases') ?>" aria-label="<?= te('dashboard.search_cases') ?>" autocomplete="off">
                            <select class="form-control dashboard-filters__select" id="dashboard-case-tier" aria-label="<?= te('dashboard.filter_tier') ?>">
                                <option value=""><?= te('dashboard.all_tiers') ?></option>
                                <?php foreach ($dashboardTiers as $dashboardTierKey => $dashboardTierItem): ?>
                                    <option value="<?= dashboardEscape($dashboardTierKey) ?>"><?= dashboardEscape($dashboardTierItem['label']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </header>

                    <?php if ($dashboardOpenCaseRows === []): ?>
                        <div class="empty-state">
                            <p class="empty-state__title"><?= te('dashboard.no_open_cases_title') ?></p>
                            <p class="empty-state__text"><?= te('dashboard.no_open_cases_text') ?></p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive dashboard-table dashboard-table--scroll-5">
                            <table class="table" id="dashboard-cases-table">
                                <thead>
                                    <tr>
                                        <th scope="col"><?= te('dashboard.col_patient') ?></th>
                                        <th scope="col"><?= te('dashboard.col_tier') ?></th>
                                        <th scope="col"><?= te('dashboard.col_latest_treatment') ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($dashboardOpenCaseRows as $dashboardItem): ?>
                                        <tr data-tier="<?= dashboardEscape($dashboardItem['tier_color']) ?>">
                                            <td>
                                                <span class="dashboard-table__name"><?= dashboardEscape($dashboardItem['patient_name']) ?></span>
                                                <span class="dashboard-table__sub"><?= te('dashboard.case_number', ['id' => (int) $dashboardItem['case_id']]) ?></span>
                                            </td>
                                            <td><?= dashboardTierBadge($dashboardItem['tier_color'], $dashboardTiers) ?></td>
                                            <td class="dashboard-table__text"><?= dashboardEscape($dashboardItem['treatment_desc']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="dashboard-filters__empty" id="dashboard-cases-empty" role="status" hidden><?= te('dashboard.no_cases_match') ?></p>
                    <?php endif; ?>
                </section>
            </div>
        <?php elseif ($dashboardRole === 'healthcare_staff'): ?>
            <section class="grid grid--3" aria-label="<?= te('dashboard.summary') ?>">
                <div class="stat-card">
                    <div class="stat-card__icon stat-card__icon--danger">
                        <span class="icon icon--alert" aria-hidden="true"></span>
                    </div>
                    <div>
                        <p class="stat-card__label"><?= te('dashboard.emergency_alerts_today') ?></p>
                        <p class="stat-card__value"><?= $dashboardEmergenciesToday ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card__icon">
                        <span class="icon icon--calendar" aria-hidden="true"></span>
                    </div>
                    <div>
                        <p class="stat-card__label"><?= te('dashboard.appointments_today') ?></p>
                        <p class="stat-card__value"><?= count($dashboardAppointments) ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card__icon stat-card__icon--warning">
                        <span class="icon icon--cases" aria-hidden="true"></span>
                    </div>
                    <div>
                        <p class="stat-card__label"><?= te('dashboard.orange_needs_care') ?></p>
                        <p class="stat-card__value"><?= (int) $dashboardTierCounts['orange'] ?></p>
                    </div>
                </div>
            </section>

            <div class="grid grid--2 dashboard-section">
                <section class="card" aria-labelledby="dashboard-emergency-title">
                    <header class="card__header">
                        <div>
                            <h2 class="card__title" id="dashboard-emergency-title"><?= te('dashboard.emergency_alerts') ?></h2>
                            <p class="card__subtitle"><?= te('dashboard.emergency_subtitle') ?></p>
                        </div>
                        <?= dashboardButton(t('dashboard.view_all'), 'emergency-audit.php', 'btn btn--outline btn--sm') ?>
                    </header>

                    <?php if ($dashboardEmergencies === []): ?>
                        <div class="empty-state">
                            <p class="empty-state__title"><?= te('dashboard.no_emergencies_title') ?></p>
                            <p class="empty-state__text"><?= te('dashboard.no_emergencies_text') ?></p>
                        </div>
                    <?php else: ?>
                        <ul class="dashboard-list">
                            <?php foreach ($dashboardEmergencies as $dashboardItem): ?>
                                <?php $dashboardWhen = new DateTimeImmutable($dashboardItem['emergency_date'] . ' ' . $dashboardItem['emergency_time']); ?>
                                <li class="dashboard-item dashboard-item--appointment">
                                    <time class="dashboard-date dashboard-date--time dashboard-date--danger" datetime="<?= dashboardEscape($dashboardWhen->format('Y-m-d\TH:i')) ?>">
                                        <?= dashboardEscape($dashboardWhen->format('H:i')) ?>
                                    </time>
                                    <div class="dashboard-item__body">
                                        <p class="dashboard-item__title"><?= dashboardEscape($dashboardItem['patient_name']) ?> <span class="dashboard-item__id">#<?= (int) $dashboardItem['emergency_id'] ?></span></p>
                                        <p class="dashboard-item__meta">
                                            <?= dashboardEscape($dashboardItem['emergency_location']) ?>
                                            · <?= dashboardEscape(dashboardRelativeDay($dashboardItem['emergency_date'], $dashboardToday)) ?>
                                        </p>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>

                <section class="card" aria-labelledby="dashboard-tiers-title">
                    <header class="card__header">
                        <div>
                            <h2 class="card__title" id="dashboard-tiers-title"><?= te('dashboard.cases_by_tier') ?></h2>
                            <p class="card__subtitle"><?= dashboardEscape(tn('dashboard.cases_by_tier_subtitle', (int) $dashboardTierTotal)) ?></p>
                        </div>
                        <?= dashboardButton(t('dashboard.medical_cases'), 'medical-cases.php', 'btn btn--outline btn--sm') ?>
                    </header>

                    <ul class="dashboard-list">
                        <?php foreach ($dashboardTiers as $dashboardTierKey => $dashboardTierItem): ?>
                            <?php $dashboardTierCount = (int) ($dashboardTierCounts[$dashboardTierKey] ?? 0); ?>
                            <li class="dashboard-item dashboard-tier">
                                <?= dashboardTierBadge($dashboardTierKey, $dashboardTiers) ?>
                                <span class="dashboard-count"><?= $dashboardTierCount ?></span>
                                <progress class="dashboard-bar dashboard-bar--<?= dashboardEscape($dashboardTierKey) ?>"
                                          max="<?= max(1, (int) $dashboardTierTotal) ?>" value="<?= $dashboardTierCount ?>"
                                          aria-label="<?= dashboardEscape(tn('dashboard.tier_progress', (int) $dashboardTierTotal, ['tier' => $dashboardTierItem['label'], 'value' => $dashboardTierCount])) ?>"></progress>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            </div>

            <section class="card dashboard-section" aria-labelledby="dashboard-schedule-title">
                <header class="card__header">
                    <div>
                        <h2 class="card__title" id="dashboard-schedule-title"><?= te('dashboard.todays_appointments') ?></h2>
                        <p class="card__subtitle"><?= te('dashboard.schedule_subtitle', ['date' => chnDate($dashboardToday, 'weekday_day_month')]) ?></p>
                    </div>
                    <?= dashboardButton(t('dashboard.view_all'), 'appointments.php', 'btn btn--outline btn--sm') ?>
                </header>

                <?php if ($dashboardAppointments === []): ?>
                    <div class="empty-state">
                        <p class="empty-state__title"><?= te('dashboard.no_appointments_today_title') ?></p>
                        <p class="empty-state__text"><?= te('dashboard.no_appointments_today_text') ?></p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive dashboard-table">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col"><?= te('dashboard.col_time') ?></th>
                                    <th scope="col"><?= te('dashboard.col_patient') ?></th>
                                    <th scope="col"><?= te('dashboard.col_doctor') ?></th>
                                    <th scope="col"><?= te('dashboard.col_department') ?></th>
                                    <th scope="col"><?= te('dashboard.col_status') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dashboardAppointments as $dashboardItem): ?>
                                    <tr>
                                        <td class="dashboard-table__time"><?= dashboardEscape(substr($dashboardItem['appointment_time'], 0, 5)) ?></td>
                                        <td class="dashboard-table__strong"><?= dashboardEscape($dashboardItem['patient_name']) ?></td>
                                        <td><?= dashboardEscape($dashboardItem['doctor_name']) ?></td>
                                        <td><?= dashboardEscape($dashboardItem['department_name']) ?></td>
                                        <td><?= dashboardStatusBadge($dashboardItem['appointment_status'], $dashboardAppointmentStatuses) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php elseif ($dashboardRole === 'admin'): ?>
            <section class="grid grid--3" aria-label="<?= te('dashboard.summary') ?>">
                <div class="stat-card">
                    <div class="stat-card__icon stat-card__icon--primary">
                        <span class="icon icon--people" aria-hidden="true"></span>
                    </div>
                    <div>
                        <p class="stat-card__label"><?= te('dashboard.registered_users') ?></p>
                        <p class="stat-card__value"><?= dashboardEscape(dashboardNumber($dashboardUserTotal)) ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card__icon stat-card__icon--warning">
                        <span class="icon icon--feedback" aria-hidden="true"></span>
                    </div>
                    <div>
                        <p class="stat-card__label"><?= te('dashboard.open_complaints') ?></p>
                        <p class="stat-card__value"><?= $dashboardOpenComplaints ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card__icon">
                        <span class="icon icon--badge" aria-hidden="true"></span>
                    </div>
                    <div>
                        <p class="stat-card__label"><?= te('dashboard.establishment_staff') ?></p>
                        <p class="stat-card__value"><?= dashboardEscape(dashboardNumber($dashboardEstablishmentStaffTotal)) ?></p>
                    </div>
                </div>
            </section>

            <div class="dashboard-split dashboard-section">
                <section class="card" aria-labelledby="dashboard-users-title">
                    <header class="card__header">
                        <div>
                            <h2 class="card__title" id="dashboard-users-title"><?= te('dashboard.users_by_role') ?></h2>
                            <p class="card__subtitle"><?= te('dashboard.users_by_role_subtitle') ?></p>
                        </div>
                        <?= dashboardButton(t('dashboard.view_all'), 'user-management.php', 'btn btn--outline btn--sm') ?>
                    </header>

                    <ul class="dashboard-list">
                        <?php foreach ($dashboardRoles as $dashboardRoleKey => $dashboardRoleLabel): ?>
                            <li class="dashboard-item">
                                <div class="dashboard-item__body">
                                    <p class="dashboard-item__title"><?= dashboardEscape($dashboardRoleLabel) ?></p>
                                    <p class="dashboard-item__meta"><?= dashboardEscape($dashboardUserRoleNotes[$dashboardRoleKey]) ?></p>
                                </div>
                                <span class="dashboard-count"><?= dashboardEscape(dashboardNumber((int) ($dashboardUserCounts[$dashboardRoleKey] ?? 0))) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>

                <section class="card" aria-labelledby="dashboard-feedback-title">
                    <header class="card__header">
                        <div>
                            <h2 class="card__title" id="dashboard-feedback-title"><?= te('dashboard.complaints_feedback') ?></h2>
                            <p class="card__subtitle"><?= te('dashboard.complaints_subtitle') ?></p>
                        </div>
                        <?= dashboardButton(t('dashboard.all_feedback'), 'feedback.php', 'btn btn--outline btn--sm') ?>
                    </header>

                    <?php if ($dashboardFeedback === []): ?>
                        <div class="empty-state">
                            <p class="empty-state__title"><?= te('dashboard.no_feedback_title') ?></p>
                            <p class="empty-state__text"><?= te('dashboard.no_feedback_text') ?></p>
                        </div>
                    <?php else: ?>
                        <ul class="dashboard-list">
                            <?php foreach ($dashboardFeedback as $dashboardItem): ?>
                                <?php $dashboardIsOpen = $dashboardItem['response_date'] === null; ?>
                                <li class="dashboard-item dashboard-item--wrap">
                                    <div class="dashboard-item__body">
                                        <p class="dashboard-item__title">
                                            <?= dashboardEscape($dashboardItem['user_name']) ?>
                                            <span class="dashboard-item__id">#<?= (int) $dashboardItem['feedback_id'] ?> · <?= dashboardEscape(dashboardRelativeDay($dashboardItem['feedback_date'], $dashboardToday)) ?></span>
                                        </p>
                                        <p class="dashboard-item__meta"><?= dashboardEscape($dashboardItem['feedback_msg']) ?></p>
                                    </div>
                                    <div class="dashboard-item__tags">
                                        <?php if ($dashboardIsOpen): ?>
                                            <span class="badge badge--warning"><?= te('dashboard.feedback_open') ?></span>
                                            <?= dashboardButton(t('dashboard.respond'), 'feedback.php?view=pending', 'btn btn--outline btn--sm') ?>
                                        <?php else: ?>
                                            <span class="badge badge--success"><?= te('dashboard.feedback_answered') ?></span>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            </div>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
