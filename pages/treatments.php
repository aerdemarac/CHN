<?php
declare(strict_types=1);

$chnProjectRoot = dirname(__DIR__);
require_once $chnProjectRoot . '/backend/auth.php';
$sessionUser = requireRole(['patient'], false);

require_once $chnProjectRoot . '/include/i18n.php';
require_once $chnProjectRoot . '/include/departments.php';

$chnUserRole = $sessionUser['role'];
$chnUserName = trim($sessionUser['name'] . ' ' . $sessionUser['surname']);
$chnPageTitle = t('cases.treatments');

function validTreatmentFilterDate(mixed $value): bool
{
    if (!is_string($value) || !preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', $value)) {
        return false;
    }

    [$year, $month, $day] = array_map('intval', explode('-', $value));
    return checkdate($month, $day, $year);
}

$statusLabels = [
    '' => 'cases.all_statuses',
    'active' => 'cases.treatment_active',
    'inactive' => 'cases.treatment_inactive',
];
$requestedStatus = $_GET['status'] ?? '';
$requestedDepartment = $_GET['department'] ?? '';
$requestedStart = $_GET['start_date'] ?? '';
$requestedEnd = $_GET['end_date'] ?? '';

$statusValid = is_string($requestedStatus) && isset($statusLabels[$requestedStatus]);
$startValid = $requestedStart === '' || validTreatmentFilterDate($requestedStart);
$endValid = $requestedEnd === '' || validTreatmentFilterDate($requestedEnd);
$status = $statusValid ? $requestedStatus : '';
$startDate = $startValid ? $requestedStart : '';
$endDate = $endValid ? $requestedEnd : '';
$rangeInvalid = $startDate !== '' && $endDate !== '' && $startDate > $endDate;

$departments = [];
$department = '';
$filterErrors = [];
$treatments = [];
$loadFailed = false;
try {
    $pdo = chnGetPdo();
    $params = [':user_id' => $sessionUser['user_id']];
    $departmentStmt = $pdo->prepare(
        'SELECT DISTINCT dep.department_id, dep.department_name
         FROM `department` dep
         INNER JOIN `case` c ON c.department_id = dep.department_id
         INNER JOIN `patient` p ON p.patient_id = c.patient_id
         INNER JOIN `treatment` t ON t.case_id = c.case_id
         WHERE p.user_id = :user_id
         ORDER BY dep.department_name, dep.department_id'
    );
    $departmentStmt->execute($params);
    foreach ($departmentStmt->fetchAll() as $row) {
        $departments[$row['department_id']] = chnDepartmentLabel($row['department_name']);
    }

    if (!$statusValid) {
        $filterErrors['status'] = 'treatments.invalid_status';
    }
    if (!$startValid) {
        $filterErrors['start-date'] = 'treatments.invalid_date';
    }
    if (!$endValid || $rangeInvalid) {
        $filterErrors['end-date'] = $rangeInvalid ? 'treatments.invalid_range' : 'treatments.invalid_date';
    }
    if (is_string($requestedDepartment) && ($requestedDepartment === '' || isset($departments[$requestedDepartment]))) {
        $department = $requestedDepartment;
    } else {
        $filterErrors['department'] = 'treatments.invalid_department';
    }

    if (!$filterErrors) {
        $conditions = ['p.user_id = :user_id'];
        if ($status !== '') {
            $conditions[] = 't.treatment_status = :status';
            $params[':status'] = $status;
        }
        if ($startDate !== '') {
            $conditions[] = 't.treatment_date >= :start_date';
            $params[':start_date'] = $startDate . ' 00:00:00';
        }
        if ($endDate !== '') {
            $conditions[] = 't.treatment_date <= :end_date';
            $params[':end_date'] = $endDate . ' 23:59:59';
        }
        if ($department !== '') {
            $conditions[] = 'dep.department_id = :department';
            $params[':department'] = (int) $department;
        }

        $stmt = $pdo->prepare(
            "SELECT t.treatment_desc, t.treatment_status, t.treatment_date, t.completed_at,
                    c.case_id, dep.department_name, h.hospital_name,
                    CONCAT(u.name, ' ', u.surname) AS doctor_name
             FROM `treatment` t
             INNER JOIN `case` c ON c.case_id = t.case_id
             INNER JOIN `patient` p ON p.patient_id = c.patient_id
             INNER JOIN `department` dep ON dep.department_id = c.department_id
             INNER JOIN `hospital` h ON h.hospital_id = dep.hospital_id
             LEFT JOIN `doctor` d ON d.doctor_id = t.doctor_id
             LEFT JOIN `user` u ON u.user_id = d.user_id
             WHERE " . implode(' AND ', $conditions) . "
             ORDER BY t.treatment_status ASC, t.treatment_date DESC, t.treatment_id DESC"
        );
        $stmt->execute($params);
        $treatments = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    chnLogError('Patient treatments load error: ' . $e->getMessage());
    http_response_code(500);
    $loadFailed = true;
}
$hasFilters = $status !== '' || $startDate !== '' || $endDate !== '' || $department !== '';
?>
<!DOCTYPE html>
<html lang="<?= e(chnLang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($chnPageTitle) ?> | CHN</title>
    <link rel="icon" type="image/x-icon" href="../assets/icon.ico">
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime($chnProjectRoot . '/css/style.css') ?>">
    <link rel="stylesheet" href="../css/treatments.css?v=<?= filemtime($chnProjectRoot . '/css/treatments.css') ?>">
    <script src="../js/sidebar.js?v=<?= filemtime($chnProjectRoot . '/js/sidebar.js') ?>" defer></script>
    <script src="../js/topbar.js?v=<?= filemtime($chnProjectRoot . '/js/topbar.js') ?>" defer></script>
</head>
<body>
<?php require $chnProjectRoot . '/include/left-sidebar.php'; ?>
<?php require $chnProjectRoot . '/include/top-bar.php'; ?>
<main class="content" id="main-content" tabindex="-1">
    <div class="content__inner">
        <header class="page-header">
            <div>
                <h1 class="page-header__title"><?= e($chnPageTitle) ?></h1>
                <p class="page-header__subtitle"><?= te('treatments.subtitle') ?></p>
            </div>
        </header>

        <?php if (!$loadFailed): ?>
        <form class="card treatment-filters" method="get" action="treatments.php" aria-label="<?= te('treatments.filters') ?>">
            <div class="treatment-filters__fields">
                <div>
                    <label class="form-label" for="treatment-status"><?= te('treatments.status') ?></label>
                    <select class="form-control" id="treatment-status" name="status"
                        <?= isset($filterErrors['status']) ? 'aria-invalid="true" aria-describedby="treatment-status-error"' : '' ?>>
                        <?php foreach ($statusLabels as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= te($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="treatment-start-date"><?= te('treatments.start_date') ?></label>
                    <input class="form-control" type="date" id="treatment-start-date" name="start_date"
                        min="1000-01-01" max="9999-12-31" value="<?= e($startDate) ?>"
                        <?= isset($filterErrors['start-date']) ? 'aria-invalid="true" aria-describedby="treatment-start-date-error"' : '' ?>>
                </div>
                <div>
                    <label class="form-label" for="treatment-end-date"><?= te('treatments.end_date') ?></label>
                    <input class="form-control" type="date" id="treatment-end-date" name="end_date"
                        min="1000-01-01" max="9999-12-31" value="<?= e($endDate) ?>"
                        <?= isset($filterErrors['end-date']) ? 'aria-invalid="true" aria-describedby="treatment-end-date-error"' : '' ?>>
                </div>
                <div>
                    <label class="form-label" for="treatment-department"><?= te('cases.department') ?></label>
                    <select class="form-control" id="treatment-department" name="department"
                        <?= isset($filterErrors['department']) ? 'aria-invalid="true" aria-describedby="treatment-department-error"' : '' ?>>
                        <option value=""><?= te('cases.all_departments') ?></option>
                        <?php foreach ($departments as $id => $label): ?>
                        <option value="<?= e($id) ?>" <?= $department === (string) $id ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <?php foreach ($filterErrors as $field => $message): ?>
            <p class="form-error" id="treatment-<?= e($field) ?>-error" role="alert"><?= te($message) ?></p>
            <?php endforeach; ?>
            <div class="treatment-filters__actions">
                <button class="btn btn--primary" type="submit"><?= te('cases.apply_filters') ?></button>
                <a class="btn btn--outline" href="treatments.php"><?= te('treatments.clear_filters') ?></a>
            </div>
        </form>
        <?php endif; ?>

        <?php if ($loadFailed): ?>
        <p class="alert alert--danger"><?= te('treatments.load_error') ?></p>
        <?php elseif (!$filterErrors && !$treatments): ?>
        <section class="card" aria-labelledby="treatments-empty">
            <h2 class="card__title" id="treatments-empty"><?= te($hasFilters ? 'treatments.no_matches' : 'treatments.empty') ?></h2>
        </section>
        <?php else: ?>
        <?php foreach ($treatments as $treatment): ?>
        <?php
            $caseId = (int) $treatment['case_id'];
            $isActive = $treatment['treatment_status'] === 'active';
            $doctorName = trim((string) $treatment['doctor_name']);
            $treatmentDate = $treatment['treatment_date'] === null ? false
                : DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $treatment['treatment_date']);
            $completedAt = $treatment['completed_at'] === null ? false
                : DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $treatment['completed_at']);
        ?>
        <article class="card treatment">
            <div class="card__header">
                <h2 class="card__title treatment__description"><?= e($treatment['treatment_desc']) ?></h2>
                <span class="badge <?= $isActive ? 'badge--warning' : 'badge--success' ?>"><?= te($isActive ? 'cases.treatment_active' : 'cases.treatment_inactive') ?></span>
            </div>
            <dl class="treatment__details">
                <div>
                    <dt><?= te('cases.col_case_id') ?></dt>
                    <dd><a href="medical-cases.php?case=<?= $caseId ?>#case-details"><?= te('cases.case_heading', ['id' => '#' . $caseId]) ?></a></dd>
                </div>
                <div>
                    <dt><?= te('treatments.date') ?></dt>
                    <dd>
                        <?php if ($treatmentDate): ?>
                        <time datetime="<?= e($treatmentDate->format('Y-m-d\TH:i:s')) ?>"><?= e(chnDate($treatmentDate, 'medium_time')) ?></time>
                        <?php else: ?>
                        <?= te('cases.not_available') ?>
                        <?php endif; ?>
                    </dd>
                </div>
                <?php if ($completedAt): ?>
                <div>
                    <dt><?= te('treatments.completed_at') ?></dt>
                    <dd><time datetime="<?= e($completedAt->format('Y-m-d\TH:i:s')) ?>"><?= e(chnDate($completedAt, 'medium_time')) ?></time></dd>
                </div>
                <?php endif; ?>
                <div>
                    <dt><?= te('cases.responsible_doctor') ?></dt>
                    <dd><?= $doctorName !== '' ? e($doctorName) : te('cases.doctor_unavailable') ?></dd>
                </div>
                <div>
                    <dt><?= te('cases.hospital') ?></dt>
                    <dd><?= e($treatment['hospital_name']) ?></dd>
                </div>
                <div>
                    <dt><?= te('cases.department') ?></dt>
                    <dd><?= e(chnDepartmentLabel($treatment['department_name'])) ?></dd>
                </div>
            </dl>
        </article>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
