<?php
declare(strict_types=1);

$chnProjectRoot = dirname(__DIR__);
require_once $chnProjectRoot . '/backend/auth.php';
require_once $chnProjectRoot . '/backend/db.php';
require_once $chnProjectRoot . '/include/i18n.php';

$sessionUser = requireRole(['admin'], false);
$chnUserRole = 'admin';
$chnPageName = 'api_clients';

function apiClientsEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$allPermissions = [
    'patients:read',
    'patients:write',
    'cases:read',
    'appointments:read',
    'emergencies:read',
    'hospitals:read',
    'departments:write',
    'doctors:read',
    'stats:read',
];

$requesters = [];
$tokens = [];
$logs = [];

try {
    $pdo = chnGetPdo();
    $requesters = $pdo->query(
        'SELECT requester_id, requester_name, organization_name, contact_email, allowed_ip, is_active, created_at
           FROM `requester`
          ORDER BY requester_id DESC'
    )->fetchAll();

    $tokens = $pdo->query(
        'SELECT t.api_auth_id, t.permissions, t.requester_id, t.created_at, t.expires_at, t.revoked_at,
                t.last_used_at, t.is_active, t.rate_limit_per_minute, r.requester_name
           FROM `api_auth_token` t
           LEFT JOIN `requester` r ON r.requester_id = t.requester_id
          ORDER BY t.api_auth_id DESC'
    )->fetchAll();

    $logs = $pdo->query(
        'SELECT l.api_call_id, l.request_method, l.endpoint, l.http_status, l.auth_result, l.client_ip,
                l.requested_at, r.requester_name
           FROM `api_call_log` l
           LEFT JOIN `api_auth_token` t ON t.api_auth_id = l.api_auth_id
           LEFT JOIN `requester` r ON r.requester_id = t.requester_id
          ORDER BY l.api_call_id DESC
          LIMIT 40'
    )->fetchAll();
} catch (Throwable $e) {
    chnLogError('api-clients page load error: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="<?= apiClientsEscape(chnLang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CHN | <?= te('api_clients.page_title') ?></title>
    <link rel="icon" type="image/x-icon" href="../assets/icon.ico">
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime($chnProjectRoot . '/css/style.css') ?>">
    <link rel="stylesheet" href="../css/api-clients.css?v=<?= filemtime($chnProjectRoot . '/css/api-clients.css') ?>">
    <script src="../js/sidebar.js?v=<?= filemtime($chnProjectRoot . '/js/sidebar.js') ?>" defer></script>
    <script src="../js/topbar.js?v=<?= filemtime($chnProjectRoot . '/js/topbar.js') ?>" defer></script>
    <script src="../js/api-clients.js?v=<?= filemtime($chnProjectRoot . '/js/api-clients.js') ?>" defer></script>
</head>
<body>
<?php
require $chnProjectRoot . '/include/left-sidebar.php';
require $chnProjectRoot . '/include/top-bar.php';
?>

<main class="content" id="main-content" tabindex="-1">
    <div class="content__inner api-clients">
        <header class="page-header">
            <div>
                <h1 class="page-header__title"><?= te('api_clients.title') ?></h1>
                <p class="page-header__subtitle"><?= te('api_clients.subtitle') ?></p>
            </div>
            <div class="page-header__actions">
                <button type="button" class="btn btn--danger btn--sm" id="api-clients-clear-btn">
                    <?= te('api_clients.clear_all') ?>
                </button>
            </div>
        </header>

        <p class="alert alert--info api-clients__notice" id="api-clients-notice" role="status" tabindex="-1" hidden
           data-messages="<?= chnJsMessages([
               'add_requester' => 'api_clients.add_requester',
               'edit_requester' => 'api_clients.edit_requester',
               'save_requester' => 'api_clients.save_requester',
               'update_requester' => 'api_clients.update_requester',
               'revoke_confirm' => 'api_clients.revoke_confirm',
               'clear_all_confirm' => 'api_clients.clear_all_confirm',
               'requester_saved' => 'api_clients.requester_saved',
               'token_revoked' => 'api_clients.token_revoked',
               'request_failed' => 'api_clients.request_failed',
               'copied' => 'api_clients.copied',
               'copy_token' => 'api_clients.copy_token',
           ]) ?>"></p>

        <div class="api-clients__forms">
            <section class="card" aria-labelledby="requester-form-title">
                <header class="card__header">
                    <h2 class="card__title" id="requester-form-title"><?= te('api_clients.add_requester') ?></h2>
                </header>
                <form class="api-clients__form" id="requester-form" novalidate>
                    <input type="hidden" id="requester-id" name="requester_id" value="">
                    <div class="form-group">
                        <label class="form-label" for="requester-name"><?= te('api_clients.requester_name') ?></label>
                        <input class="form-control" type="text" id="requester-name" name="requester_name" maxlength="200" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="organization-name"><?= te('api_clients.organization_name') ?></label>
                        <input class="form-control" type="text" id="organization-name" name="organization_name" maxlength="200">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="contact-email"><?= te('api_clients.contact_email') ?></label>
                        <input class="form-control" type="email" id="contact-email" name="contact_email" maxlength="255">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="allowed-ip"><?= te('api_clients.allowed_ip') ?></label>
                        <input class="form-control" type="text" id="allowed-ip" name="allowed_ip" maxlength="45" placeholder="203.0.113.10">
                        <p class="form-hint"><?= te('api_clients.allowed_ip_hint') ?></p>
                    </div>
                    <div class="api-clients__actions">
                        <button class="btn btn--primary" type="submit" id="requester-submit"><?= te('api_clients.save_requester') ?></button>
                        <button class="btn btn--outline" type="button" id="requester-cancel" hidden><?= te('api_clients.cancel_edit') ?></button>
                    </div>
                </form>
            </section>

            <section class="card" aria-labelledby="token-form-title">
                <header class="card__header">
                    <h2 class="card__title" id="token-form-title"><?= te('api_clients.issue_token') ?></h2>
                </header>
                <form class="api-clients__form" id="token-form" novalidate>
                    <div class="form-group">
                        <label class="form-label" for="token-requester-id"><?= te('api_clients.requester') ?></label>
                        <select class="form-control" id="token-requester-id" name="requester_id" required>
                            <option value=""><?= te('api_clients.select_requester') ?></option>
                            <?php foreach ($requesters as $req): ?>
                                <option value="<?= (int) $req['requester_id'] ?>">
                                    <?= apiClientsEscape((string) $req['requester_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <span class="form-label"><?= te('api_clients.permissions') ?></span>
                        <div class="api-clients__perms">
                            <?php foreach ($allPermissions as $perm): ?>
                                <label class="api-clients__perm-item">
                                    <input type="checkbox" name="permissions[]" value="<?= apiClientsEscape($perm) ?>">
                                    <span><?= apiClientsEscape($perm) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="api-clients__row">
                        <div class="form-group">
                            <label class="form-label" for="expires-days"><?= te('api_clients.expires_days') ?></label>
                            <select class="form-control" id="expires-days" name="expires_days">
                                <option value="365"><?= te('api_clients.expires_365') ?></option>
                                <option value="90"><?= te('api_clients.expires_90') ?></option>
                                <option value="0"><?= te('api_clients.expires_never') ?></option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="rate-limit"><?= te('api_clients.rate_limit') ?></label>
                            <input class="form-control" type="number" id="rate-limit" name="rate_limit_per_minute" min="1" max="10000" placeholder="60">
                            <p class="form-hint"><?= te('api_clients.rate_limit_hint') ?></p>
                        </div>
                    </div>

                    <button class="btn btn--primary" type="submit"><?= te('api_clients.generate_token') ?></button>
                </form>
            </section>
        </div>

        <section class="card" aria-labelledby="requesters-table-title">
            <header class="card__header">
                <h2 class="card__title" id="requesters-table-title"><?= te('api_clients.requesters_title') ?></h2>
            </header>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th><?= te('api_clients.col_name') ?></th>
                        <th><?= te('api_clients.col_org') ?></th>
                        <th><?= te('api_clients.col_ip') ?></th>
                        <th><?= te('api_clients.col_status') ?></th>
                        <th><?= te('api_clients.col_actions') ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($requesters)): ?>
                        <tr><td colspan="5"><?= te('api_clients.no_requesters') ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($requesters as $req): ?>
                            <tr>
                                <td><?= apiClientsEscape((string) $req['requester_name']) ?></td>
                                <td><?= apiClientsEscape((string) ($req['organization_name'] ?? '—')) ?></td>
                                <td><code><?= apiClientsEscape((string) ($req['allowed_ip'] ?: 'Any (flexible)')) ?></code></td>
                                <td>
                                    <span class="badge <?= (int) $req['is_active'] === 1 ? 'badge--green' : 'badge--orange' ?>">
                                        <?= (int) $req['is_active'] === 1 ? te('api_clients.status_active') : te('api_clients.status_inactive') ?>
                                    </span>
                                </td>
                                <td class="api-clients__table-actions">
                                    <button type="button" class="btn btn--outline btn--sm js-edit-requester"
                                            data-id="<?= (int) $req['requester_id'] ?>"
                                            data-name="<?= apiClientsEscape((string) $req['requester_name']) ?>"
                                            data-org="<?= apiClientsEscape((string) ($req['organization_name'] ?? '')) ?>"
                                            data-email="<?= apiClientsEscape((string) ($req['contact_email'] ?? '')) ?>"
                                            data-ip="<?= apiClientsEscape((string) ($req['allowed_ip'] ?? '')) ?>">
                                        <?= te('api_clients.edit') ?>
                                    </button>
                                    <button type="button" class="btn btn--outline btn--sm js-toggle-requester"
                                            data-id="<?= (int) $req['requester_id'] ?>">
                                        <?= te('api_clients.toggle_active') ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card" aria-labelledby="tokens-table-title">
            <header class="card__header">
                <h2 class="card__title" id="tokens-table-title"><?= te('api_clients.tokens_title') ?></h2>
            </header>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th><?= te('api_clients.requester') ?></th>
                        <th><?= te('api_clients.col_permissions') ?></th>
                        <th><?= te('api_clients.col_rate_limit') ?></th>
                        <th><?= te('api_clients.col_expires') ?></th>
                        <th><?= te('api_clients.col_last_used') ?></th>
                        <th><?= te('api_clients.col_status') ?></th>
                        <th><?= te('api_clients.col_actions') ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($tokens)): ?>
                        <tr><td colspan="8"><?= te('api_clients.no_tokens') ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($tokens as $tok): ?>
                            <?php
                            $isRevoked = $tok['revoked_at'] !== null;
                            $isExpired = $tok['expires_at'] !== null && strtotime((string) $tok['expires_at']) <= time();
                            $isActive = (int) $tok['is_active'] === 1 && !$isRevoked && !$isExpired;
                            $statusLabel = $isRevoked
                                ? t('api_clients.status_revoked')
                                : ($isExpired ? t('api_clients.status_expired') : ($isActive ? t('api_clients.status_active') : t('api_clients.status_inactive')));
                            ?>
                            <tr>
                                <td>#<?= (int) $tok['api_auth_id'] ?></td>
                                <td><?= apiClientsEscape((string) ($tok['requester_name'] ?? '—')) ?></td>
                                <td>
                                    <div class="api-clients__perm-tags">
                                        <?php foreach (array_filter(explode(',', (string) $tok['permissions'])) as $permTag): ?>
                                            <code class="api-clients__perm-tag"><?= apiClientsEscape($permTag) ?></code>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                                <td class="api-clients__nowrap"><?= (int) ($tok['rate_limit_per_minute'] ?: 60) ?>/min</td>
                                <td class="api-clients__nowrap"><?= apiClientsEscape((string) ($tok['expires_at'] ?? 'Never')) ?></td>
                                <td class="api-clients__nowrap"><?= apiClientsEscape((string) ($tok['last_used_at'] ?? '—')) ?></td>
                                <td>
                                    <span class="badge <?= $isActive ? 'badge--green' : 'badge--orange' ?>">
                                        <?= apiClientsEscape($statusLabel) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($isActive): ?>
                                        <button type="button" class="btn btn--danger btn--sm js-revoke-token"
                                                data-id="<?= (int) $tok['api_auth_id'] ?>">
                                            <?= te('api_clients.revoke') ?>
                                        </button>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card" aria-labelledby="logs-table-title">
            <header class="card__header">
                <h2 class="card__title" id="logs-table-title"><?= te('api_clients.logs_title') ?></h2>
            </header>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th><?= te('api_clients.col_time') ?></th>
                        <th><?= te('api_clients.requester') ?></th>
                        <th><?= te('api_clients.col_method') ?></th>
                        <th><?= te('api_clients.col_endpoint') ?></th>
                        <th><?= te('api_clients.col_http') ?></th>
                        <th><?= te('api_clients.col_result') ?></th>
                        <th><?= te('api_clients.col_client_ip') ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($logs)): ?>
                        <tr><td colspan="7"><?= te('api_clients.no_logs') ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?= apiClientsEscape((string) $log['requested_at']) ?></td>
                                <td><?= apiClientsEscape((string) ($log['requester_name'] ?? 'Unknown')) ?></td>
                                <td><code><?= apiClientsEscape((string) $log['request_method']) ?></code></td>
                                <td><code><?= apiClientsEscape((string) $log['endpoint']) ?></code></td>
                                <td><?= (int) ($log['http_status'] ?? 0) ?></td>
                                <td>
                                    <span class="badge <?= $log['auth_result'] === 'accepted' ? 'badge--green' : 'badge--orange' ?>">
                                        <?= apiClientsEscape((string) $log['auth_result']) ?>
                                    </span>
                                </td>
                                <td><code><?= apiClientsEscape((string) ($log['client_ip'] ?? '—')) ?></code></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <dialog class="api-clients__dialog" id="token-reveal-dialog" aria-labelledby="token-reveal-title">
            <h2 id="token-reveal-title"><?= te('api_clients.token_modal_title') ?></h2>
            <p class="api-clients__dialog-warn"><?= te('api_clients.token_modal_warning') ?></p>
            <pre class="api-clients__token-box" id="token-reveal-value"></pre>
            <div class="api-clients__actions">
                <button type="button" class="btn btn--primary" id="token-copy-btn"><?= te('api_clients.copy_token') ?></button>
                <button type="button" class="btn btn--outline" id="token-close-btn"><?= te('api_clients.close') ?></button>
            </div>
        </dialog>
    </div>
</main>
</body>
</html>
