<?php
declare(strict_types=1);

$chnProjectRoot = dirname(__DIR__);
require_once $chnProjectRoot . '/backend/auth.php';
require_once $chnProjectRoot . '/backend/db.php';
require_once $chnProjectRoot . '/include/i18n.php';

$sessionUser = requireRole(['patient', 'doctor', 'healthcare_staff', 'admin'], false);
$role = $sessionUser['role'];
$userId = $sessionUser['user_id'];
$isAdmin = $role === 'admin';

$chnUserRole = $role;
$chnUserName = trim($sessionUser['name'] . ' ' . $sessionUser['surname']);
$chnPageTitle = t('feedback.page_title');

$roleLabels = [
    'patient' => t('role.patient'),
    'doctor' => t('role.doctor'),
    'healthcare_staff' => t('role.healthcare_staff'),
    'admin' => t('role.admin'),
];

$roleFormLabels = [
    'patient' => [
        'subtitle' => t('feedback.patient_subtitle'),
        'form' => t('feedback.patient_form'),
        'history' => t('feedback.patient_history'),
    ],
    'doctor' => [
        'subtitle' => t('feedback.doctor_subtitle'),
        'form' => t('feedback.doctor_form'),
        'history' => t('feedback.doctor_history'),
    ],
    'healthcare_staff' => [
        'subtitle' => t('feedback.staff_subtitle'),
        'form' => t('feedback.staff_form'),
        'history' => t('feedback.staff_history'),
    ],
    'admin' => [
        'subtitle' => t('feedback.admin_subtitle'),
        'form' => '',
        'history' => t('feedback.admin_history'),
    ],
];
$view = $roleFormLabels[$role];

function fbEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fbDate(?string $value): string
{
    if ($value === null || $value === '') {
        return t('feedback.not_available');
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date ? chnDate($date, 'medium') : t('feedback.not_available');
}

$responseView = isset($_GET['view']) && is_string($_GET['view'])
    && in_array($_GET['view'], ['pending', 'answered'], true)
    ? $_GET['view']
    : '';
$searchQuery = $isAdmin && isset($_GET['q']) && is_string($_GET['q'])
    ? mb_substr(trim($_GET['q']), 0, 100)
    : '';

$entries = [];
$totalCount = 0;
$pendingCount = 0;
$answeredCount = 0;

try {
    $pdo = chnGetPdo();

    $baseFrom = 'FROM `feedback` f
                 INNER JOIN `user` u ON u.user_id = f.user_id
                 LEFT JOIN `response` r ON r.feedback_id = f.feedback_id';
    $whereParts = [];
    $params = [];

    if (!$isAdmin) {
        $whereParts[] = 'f.user_id = :user_id';
        $params[':user_id'] = $userId;
    } elseif ($searchQuery !== '') {
        $whereParts[] = "(f.feedback_msg LIKE :q_msg
                          OR CONCAT(u.name, ' ', u.surname) LIKE :q_name
                          OR u.email LIKE :q_email
                          OR CAST(f.feedback_id AS CHAR) LIKE :q_id)";
        $like = '%' . $searchQuery . '%';
        $params[':q_msg'] = $like;
        $params[':q_name'] = $like;
        $params[':q_email'] = $like;
        $params[':q_id'] = ltrim($searchQuery, '#') . '%';
    }

    $baseWhere = $whereParts !== [] ? (' WHERE ' . implode(' AND ', $whereParts)) : '';

    $countStmt = $pdo->prepare(
        "SELECT COUNT(*) AS total_count,
                SUM(CASE WHEN r.response_id IS NULL THEN 1 ELSE 0 END) AS pending_count,
                SUM(CASE WHEN r.response_id IS NOT NULL THEN 1 ELSE 0 END) AS answered_count
         {$baseFrom}{$baseWhere}"
    );
    $countStmt->execute($params);
    $countsRow = $countStmt->fetch();
    if ($countsRow !== false) {
        $totalCount = (int) $countsRow['total_count'];
        $pendingCount = (int) ($countsRow['pending_count'] ?? 0);
        $answeredCount = (int) ($countsRow['answered_count'] ?? 0);
    }

    $listWhereParts = $whereParts;
    if ($responseView === 'pending') {
        $listWhereParts[] = 'r.response_id IS NULL';
    } elseif ($responseView === 'answered') {
        $listWhereParts[] = 'r.response_id IS NOT NULL';
    }
    $listWhere = $listWhereParts !== [] ? (' WHERE ' . implode(' AND ', $listWhereParts)) : '';

    $orderSql = $isAdmin
        ? 'ORDER BY (r.response_id IS NOT NULL) ASC, f.feedback_date DESC, f.feedback_id DESC'
        : 'ORDER BY f.feedback_date DESC, f.feedback_id DESC';

    $listStmt = $pdo->prepare(
        "SELECT f.feedback_id, f.user_id, f.feedback_msg, f.feedback_date,
                u.name AS sender_first_name, u.surname AS sender_last_name,
                u.email AS sender_email, u.role AS sender_role,
                r.response_id, r.response_msg, r.response_date
         {$baseFrom}{$listWhere}
         {$orderSql}"
    );
    $listStmt->execute($params);
    $entries = $listStmt->fetchAll();
} catch (Throwable $e) {
    chnLogError('Feedback page load error: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="<?= fbEscape(chnLang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= te('feedback.page_title') ?> | CHN</title>
    <link rel="icon" type="image/x-icon" href="../assets/icon.ico">
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime($chnProjectRoot . '/css/style.css') ?>">
    <link rel="stylesheet" href="../css/feedback.css?v=<?= filemtime($chnProjectRoot . '/css/feedback.css') ?>">
    <script src="../js/sidebar.js?v=<?= filemtime($chnProjectRoot . '/js/sidebar.js') ?>" defer></script>
    <script src="../js/topbar.js?v=<?= filemtime($chnProjectRoot . '/js/topbar.js') ?>" defer></script>
    <script src="../js/feedback.js?v=<?= filemtime($chnProjectRoot . '/js/feedback.js') ?>" defer></script>
</head>
<body>
<?php require $chnProjectRoot . '/include/left-sidebar.php'; ?>
<?php require $chnProjectRoot . '/include/top-bar.php'; ?>

<main class="content feedback" id="main-content" tabindex="-1"
      data-is-admin="<?= $isAdmin ? 'true' : 'false' ?>"
      data-current-view="<?= fbEscape($responseView) ?>"
      data-total-count="<?= $totalCount ?>"
      data-messages="<?= chnJsMessages([
          'required' => 'feedback.message_required',
          'tooLong' => 'feedback.message_too_long',
          'invalidChars' => 'feedback.message_invalid_chars',
          'counter' => 'feedback.counter',
          'submitted' => 'feedback.submitted',
          'submitFailed' => 'feedback.submit_failed',
          'responseRequired' => 'feedback.response_required',
          'responseTooLong' => 'feedback.response_too_long',
          'responseSaved' => 'feedback.response_saved',
          'responseFailed' => 'feedback.response_failed',
          'statusPending' => 'feedback.status_pending',
          'statusAnswered' => 'feedback.status_answered',
          'feedbackDate' => 'feedback.feedback_date',
          'responseTitle' => 'feedback.response_title',
          'responseDate' => 'feedback.response_date',
          'noResponse' => 'feedback.no_response',
          'countOne' => 'feedback.count_single',
          'countOther' => 'feedback.count_multi',
      ]) ?>">
<div class="content__inner">
    <header class="page-header">
        <div>
            <h1 class="page-header__title"><?= te('feedback.page_title') ?></h1>
            <p class="page-header__subtitle"><?= fbEscape($view['subtitle']) ?></p>
        </div>
    </header>

    <?php if (!$isAdmin): ?>
    <section class="card" aria-labelledby="feedback-form-title">
        <header class="card__header">
            <div>
                <h2 class="card__title" id="feedback-form-title"><?= fbEscape($view['form']) ?></h2>
                <p class="card__subtitle">
                    <?= te('feedback.form_subtitle') ?>
                    <?php if ($role === 'patient'): ?>
                        <strong><?= te('feedback.patient_privacy_warning') ?></strong>
                    <?php endif; ?>
                </p>
            </div>
        </header>
        <form id="feedback-form" method="post" action="../backend/create_feedback.php" novalidate
              aria-describedby="feedback-form-help">
            <p class="feedback__help" id="feedback-form-help"><?= te('feedback.form_help') ?></p>
            <div class="form-group">
                <label class="form-label" for="feedback-message"><?= te('feedback.message_label') ?> <span class="feedback__muted"><?= te('feedback.required') ?></span></label>
                <textarea class="form-control" id="feedback-message" name="feedback_msg" rows="4" maxlength="255" required
                          aria-describedby="feedback-message-help feedback-counter feedback-error"
                          placeholder="<?= te('feedback.message_placeholder') ?>"></textarea>
                <div class="feedback__input-meta">
                    <p class="form-hint" id="feedback-message-help"><?= te('feedback.message_hint') ?></p>
                    <span class="feedback__counter" id="feedback-counter"><?= te('feedback.counter', ['count' => 0]) ?></span>
                </div>
                <p class="form-error" id="feedback-error" aria-live="polite"></p>
            </div>
            <div class="feedback__form-actions">
                <button class="btn btn--primary" id="feedback-submit" type="submit"><?= te('feedback.submit') ?></button>
                <button class="btn btn--outline" type="reset"><?= te('feedback.clear') ?></button>
            </div>
            <p class="alert feedback__result" id="feedback-result" role="status" aria-live="polite" hidden></p>
            <noscript><p class="form-hint"><?= te('feedback.noscript') ?></p></noscript>
        </form>
    </section>
    <?php else: ?>
    <section class="feedback__summary" aria-label="<?= te('feedback.overview_label') ?>">
        <div class="card">
            <p class="feedback__metric-label"><?= te('feedback.total_label') ?></p>
            <p class="feedback__metric" id="metric-total"><?= $totalCount ?></p>
        </div>
        <div class="card">
            <p class="feedback__metric-label"><?= te('feedback.status_pending') ?></p>
            <p class="feedback__metric" id="metric-pending"><?= $pendingCount ?></p>
        </div>
        <div class="card">
            <p class="feedback__metric-label"><?= te('feedback.status_answered') ?></p>
            <p class="feedback__metric" id="metric-answered"><?= $answeredCount ?></p>
        </div>
    </section>
    <?php endif; ?>

    <section class="card feedback__history" aria-labelledby="feedback-history-title">
        <header class="card__header">
            <div>
                <h2 class="card__title" id="feedback-history-title"><?= fbEscape($view['history']) ?></h2>
                <p class="card__subtitle"><?= $isAdmin ? te('feedback.history_admin_subtitle') : te('feedback.history_own_subtitle') ?></p>
            </div>
        </header>

        <p class="alert alert--success feedback__admin-notice" id="feedback-admin-notice" role="status" aria-live="polite" hidden></p>

        <form class="feedback__toolbar" method="get" action="feedback.php" aria-label="<?= te('feedback.filter_label') ?>">
            <?php if ($isAdmin): ?>
            <div>
                <label class="form-label" for="feedback-search"><?= te('feedback.search_label') ?></label>
                <input class="form-control" type="search" id="feedback-search" name="q" maxlength="100"
                       value="<?= fbEscape($searchQuery) ?>" placeholder="<?= te('feedback.search_placeholder') ?>">
            </div>
            <?php endif; ?>
            <div>
                <label class="form-label" for="feedback-view"><?= te('feedback.filter_response') ?></label>
                <select class="form-control" id="feedback-view" name="view">
                    <option value=""><?= te('feedback.filter_all') ?></option>
                    <option value="pending" <?= $responseView === 'pending' ? 'selected' : '' ?>><?= te('feedback.status_pending') ?></option>
                    <option value="answered" <?= $responseView === 'answered' ? 'selected' : '' ?>><?= te('feedback.status_answered') ?></option>
                </select>
            </div>
            <button class="btn btn--outline" type="submit"><?= te('feedback.apply_filter') ?></button>
            <?php if ($responseView !== '' || $searchQuery !== ''): ?>
            <a class="btn btn--outline" href="feedback.php#feedback-history-title"><?= te('feedback.reset_filter') ?></a>
            <?php endif; ?>
        </form>

        <p class="card__subtitle feedback__count" id="feedback-count"><?= fbEscape(tn('feedback.count', $totalCount, ['shown' => count($entries)])) ?></p>

        <ol class="feedback__entries" id="feedback-entries"<?= $entries === [] ? ' hidden' : '' ?>>
            <?php foreach ($entries as $entry):
                $fbId = (int) $entry['feedback_id'];
                $hasResponse = $entry['response_id'] !== null;
                $senderName = trim((string) $entry['sender_first_name'] . ' ' . (string) $entry['sender_last_name']);
                $senderRoleLabel = $roleLabels[(string) $entry['sender_role']] ?? (string) $entry['sender_role'];
            ?>
            <li data-feedback-id="<?= $fbId ?>" data-status="<?= $hasResponse ? 'answered' : 'pending' ?>">
                <article class="feedback__entry" aria-labelledby="feedback-entry-<?= $fbId ?>">
                    <header class="feedback__entry-header">
                        <div>
                            <h3 class="feedback__entry-title" id="feedback-entry-<?= $fbId ?>">
                                #<?= $fbId ?>
                                <?php if ($isAdmin): ?>
                                    · <?= fbEscape($senderName) ?>
                                    <span class="badge badge--neutral feedback__role-badge"><?= fbEscape($senderRoleLabel) ?></span>
                                <?php endif; ?>
                            </h3>
                            <p class="card__subtitle">
                                <?= te('feedback.feedback_date') ?>
                                <time datetime="<?= fbEscape($entry['feedback_date']) ?>"><?= fbEscape(fbDate($entry['feedback_date'])) ?></time>
                                <?php if ($isAdmin): ?> · <?= fbEscape($entry['sender_email']) ?><?php endif; ?>
                            </p>
                        </div>
                        <span class="badge <?= $hasResponse ? 'badge--success' : 'badge--warning' ?>" data-role="status-badge">
                            <?= $hasResponse ? te('feedback.status_answered') : te('feedback.status_pending') ?>
                        </span>
                    </header>

                    <p class="feedback__message"><?= fbEscape($entry['feedback_msg']) ?></p>

                    <div class="feedback__response" data-role="response-box">
                        <?php if ($hasResponse): ?>
                            <h4 class="feedback__response-title"><?= te('feedback.response_title') ?></h4>
                            <p class="card__subtitle"><?= te('feedback.response_date') ?> <time datetime="<?= fbEscape($entry['response_date']) ?>"><?= fbEscape(fbDate($entry['response_date'])) ?></time></p>
                            <p class="feedback__message"><?= fbEscape($entry['response_msg']) ?></p>
                        <?php elseif (!$isAdmin): ?>
                            <p class="feedback__pending"><?= te('feedback.no_response') ?></p>
                        <?php else: ?>
                            <div class="feedback__reply-trigger-wrap">
                                <p class="feedback__pending"><?= te('feedback.no_response_admin') ?></p>
                                <button type="button" class="btn btn--outline feedback__respond-toggle" aria-expanded="false" aria-controls="feedback-reply-form-<?= $fbId ?>">
                                    <?= te('feedback.respond_btn') ?>
                                </button>
                            </div>
                            <form class="feedback__reply-form" id="feedback-reply-form-<?= $fbId ?>" data-respond-form data-feedback-id="<?= $fbId ?>" method="post" action="../backend/respond_feedback.php" novalidate hidden>
                                <div class="form-group">
                                    <label class="form-label" for="feedback-reply-input-<?= $fbId ?>"><?= te('feedback.your_response') ?></label>
                                    <textarea class="form-control" id="feedback-reply-input-<?= $fbId ?>" name="response_msg" rows="3" maxlength="255" required
                                              placeholder="<?= te('feedback.response_placeholder') ?>"
                                              aria-describedby="feedback-reply-hint-<?= $fbId ?> feedback-reply-error-<?= $fbId ?>"></textarea>
                                    <div class="feedback__input-meta">
                                        <p class="form-hint" id="feedback-reply-hint-<?= $fbId ?>"><?= te('feedback.response_readonly_hint') ?></p>
                                        <span class="feedback__counter" data-role="reply-counter"><?= te('feedback.counter', ['count' => 0]) ?></span>
                                    </div>
                                    <p class="form-error" id="feedback-reply-error-<?= $fbId ?>" data-role="reply-error" role="alert"></p>
                                </div>
                                <div class="feedback__form-actions">
                                    <button type="submit" class="btn btn--primary" data-role="reply-submit"><?= te('feedback.send_response') ?></button>
                                    <button type="button" class="btn btn--outline feedback__reply-cancel"><?= te('feedback.cancel') ?></button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            </li>
            <?php endforeach; ?>
        </ol>

        <div class="empty-state" id="feedback-empty"<?= $entries !== [] ? ' hidden' : '' ?>>
            <h3 class="empty-state__title"><?= ($totalCount > 0 || $searchQuery !== '' || $responseView !== '') ? te('feedback.empty_filtered_title') : te('feedback.empty_title') ?></h3>
            <p class="empty-state__text"><?= ($totalCount > 0 || $searchQuery !== '' || $responseView !== '') ? te('feedback.empty_filtered_text') : te('feedback.empty_text') ?></p>
            <?php if ($responseView !== '' || $searchQuery !== ''): ?>
            <a class="btn btn--outline" href="feedback.php#feedback-history-title"><?= te('feedback.show_all') ?></a>
            <?php endif; ?>
        </div>
    </section>
</div>
</main>
</body>
</html>
