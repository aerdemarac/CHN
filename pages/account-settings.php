<?php
declare(strict_types=1);

$chnProjectRoot = dirname(__DIR__);
require_once $chnProjectRoot . '/backend/auth.php';
require_once $chnProjectRoot . '/backend/db.php';
require_once $chnProjectRoot . '/backend/twofa.php';
require_once $chnProjectRoot . '/include/i18n.php';

$sessionUser = requireRole(['patient', 'doctor', 'healthcare_staff', 'admin'], false);
$accountRole = $sessionUser['role'];

try {
    $pdo = chnGetPdo();
    $stmt = $pdo->prepare(
        'SELECT u.user_id, u.email, u.role, u.name, u.surname, u.gender,
                u.birth_date, u.nationality, u.phone, u.two_factor_enabled,
                u.two_factor_enabled_at, p.full_address
         FROM `user` u
         LEFT JOIN `patient` p ON p.user_id = u.user_id
         WHERE u.user_id = :user_id
         LIMIT 1'
    );
    $stmt->execute([':user_id' => $sessionUser['user_id']]);
    $dbUser = $stmt->fetch();
} catch (Throwable $e) {
    chnLogError('Account settings load error: ' . $e->getMessage());
    $dbUser = false;
}

if ($dbUser === false) {
    chnDestroySession();
    header('Location: ../login.php');
    exit;
}

$account = [
    'name' => (string) ($dbUser['name'] ?? ''),
    'surname' => (string) ($dbUser['surname'] ?? ''),
    'email' => (string) ($dbUser['email'] ?? ''),
    'phone' => (string) ($dbUser['phone'] ?? ''),
    'birth_date' => (string) ($dbUser['birth_date'] ?? ''),
    'nationality' => (string) ($dbUser['nationality'] ?? ''),
    'gender' => $dbUser['gender'] !== null && $dbUser['gender'] !== '' ? (string) $dbUser['gender'] : 'not_specified',
    'full_address' => (string) ($dbUser['full_address'] ?? ''),
];

$accountCanManageSettings = $accountRole === 'admin';
$accountIsPatient = $accountRole === 'patient';
$accountReadOnlyFields = $accountCanManageSettings ? [] : ['name', 'surname', 'email', 'birth_date', 'nationality'];
$accountGenderOptions = ['female' => t('account.gender_female'), 'male' => t('account.gender_male')];
$accountGenderSupported = isset($accountGenderOptions[$account['gender']]);
$accountGenderValueLabels = $accountGenderOptions + ['not_specified' => t('account.gender_not_specified')];
$accountCountries = require $chnProjectRoot . '/lib/countries.php';
$accountPinnedCountries = ['XN', 'TR'];
$accountNationalityName = $accountCountries[$account['nationality']] ?? $account['nationality'];

$twofaEnabled = (int) ($dbUser['two_factor_enabled'] ?? 0) === 1;
$twofaEnabledDate = '';
if ($twofaEnabled && !empty($dbUser['two_factor_enabled_at'])) {
    try {
        $twofaEnabledDate = chnDate(new DateTimeImmutable((string) $dbUser['two_factor_enabled_at']), 'medium');
    } catch (Throwable) {
        $twofaEnabledDate = '';
    }
}
$twofaMaskedEmail = chnMaskEmail($account['email']);

function accountEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function accountMaskPhone(string $phone): string
{
    $trimmed = trim($phone);
    if ($trimmed === '') {
        return '';
    }
    $hasPlus = str_starts_with($trimmed, '+');
    $digits = preg_replace('/\D/', '', $trimmed) ?? '';
    $len = strlen($digits);
    if ($len <= 4) {
        return ($hasPlus ? '+' : '') . str_repeat('*', $len);
    }
    $prefix = ($hasPlus ? '+' : '') . substr($digits, 0, min(3, $len - 2));
    $suffix = substr($digits, -2);
    $maskedCount = max(2, $len - min(3, $len - 2) - 2);
    return $prefix . ' ' . trim(chunk_split(str_repeat('*', $maskedCount), 3, ' ')) . ' ' . $suffix;
}

ob_start();
$chnPageTitle = t('account.page_title');
$chnUserName = trim($account['name'] . ' ' . $account['surname']);
$chnUserRole = $accountRole;
require $chnProjectRoot . '/include/left-sidebar.php';
require $chnProjectRoot . '/include/top-bar.php';
$accountShell = ob_get_clean();

$updateEndpoint = $chnBaseUrl . 'backend/update_account_settings.php';
$passwordEndpoint = $chnBaseUrl . 'backend/change_password.php';
$twofaEndpoint = $chnBaseUrl . 'backend/toggle_2fa.php';
?>
<!doctype html>
<html lang="<?= accountEscape(chnLang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= te('account.page_title') ?> | CHN</title>
    <link rel="icon" type="image/x-icon" href="../assets/icon.ico">
    <link rel="stylesheet" href="<?= accountEscape($chnBaseUrl . 'css/style.css?v=' . filemtime($chnProjectRoot . '/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= accountEscape($chnBaseUrl . 'css/account-settings.css?v=' . filemtime($chnProjectRoot . '/css/account-settings.css')) ?>">
    <script src="<?= accountEscape($chnBaseUrl . 'js/sidebar.js?v=' . filemtime($chnProjectRoot . '/js/sidebar.js')) ?>" defer></script>
    <script src="<?= accountEscape($chnBaseUrl . 'js/topbar.js?v=' . filemtime($chnProjectRoot . '/js/topbar.js')) ?>" defer></script>
    <script src="<?= accountEscape($chnBaseUrl . 'js/account-settings.js?v=' . filemtime($chnProjectRoot . '/js/account-settings.js')) ?>" defer></script>
</head>
<body>
<?= $accountShell ?>
<main class="content account-settings" id="main-content" tabindex="-1">
<div class="content__inner">
    <header class="page-header">
        <div>
            <h1 class="page-header__title"><?= te('account.page_title') ?></h1>
            <p class="page-header__subtitle"><?= te('account.subtitle') ?></p>
        </div>
    </header>

    <form id="account-form" method="post" action="<?= accountEscape($updateEndpoint) ?>"
          data-update-url="<?= accountEscape($updateEndpoint) ?>"
          novalidate onsubmit="return false"
          data-messages="<?= chnJsMessages([
              'unsaved' => 'account.unsaved',
              'noUnsaved' => 'account.no_unsaved',
              'required' => 'account.field_required',
              'maxChars' => 'account.max_chars',
              'email' => 'account.email_invalid',
              'emailExists' => 'account.email_exists',
              'phone' => 'account.phone_invalid',
              'nationality' => 'account.nationality_invalid',
              'birthDate' => 'account.birth_date_hint',
              'addressInvalid' => 'account.address_invalid',
              'invalidChars' => 'account.invalid_chars',
              'review' => 'account.review_fields',
              'validated' => 'account.validated',
              'saveError' => 'account.save_error',
              'cancelled' => 'account.cancelled',
              'passwordShort' => 'account.password_short',
              'passwordMismatch' => 'account.password_mismatch',
              'passwordPassed' => 'account.password_passed',
              'passwordError' => 'account.password_error',
              'passwordCurrentRequired' => 'account.password_current_required',
              'passwordCurrentInvalid' => 'account.password_current_invalid',
              'passwordSame' => 'account.password_same',
          ]) ?>">
        <section class="card account-settings__section" aria-labelledby="personal-title">
            <header class="card__header">
                <div>
                    <h2 class="card__title" id="personal-title"><?= te('account.personal_title') ?></h2>
                    <p class="card__subtitle"><?= $accountCanManageSettings ? te('account.personal_subtitle_admin') : te('account.personal_subtitle_user') ?></p>
                </div>
            </header>
            <div class="account-settings__grid">
                <?php
                $personalFields = [
                    'name' => [t('register.first_name'), 'text', 'given-name'],
                    'surname' => [t('register.last_name'), 'text', 'family-name'],
                    'email' => [t('auth.email'), 'email', 'email'],
                    'phone' => [t('register.phone'), 'tel', 'tel'],
                    'birth_date' => [t('register.birth_date'), 'date', 'bday'],
                    'nationality' => [t('register.nationality'), 'text', 'country'],
                ];
                foreach ($personalFields as $field => $config):
                    $accountReadOnly = in_array($field, $accountReadOnlyFields, true);
                    $isRequired = $accountCanManageSettings && in_array($field, ['name', 'surname', 'email'], true);
                ?>
                <div class="account-settings__field">
                    <label class="form-label" for="account-<?= $field ?>"><?= accountEscape($config[0]) ?><?= $isRequired ? ' *' : '' ?></label>
                    <?php if ($field === 'nationality' && !$accountReadOnly): ?>
                    <select class="form-control" id="account-nationality" name="nationality" autocomplete="country"
                            aria-describedby="account-nationality-help account-nationality-error">
                        <option value=""><?= te('register.nationality_placeholder') ?></option>
                        <?php if ($account['nationality'] !== '' && !isset($accountCountries[$account['nationality']])): ?>
                            <option value="<?= accountEscape($account['nationality']) ?>" selected><?= accountEscape($account['nationality']) ?></option>
                        <?php endif; ?>
                        <?php foreach ($accountPinnedCountries as $accountCode): ?>
                            <?php if (isset($accountCountries[$accountCode])): ?>
                                <option value="<?= accountEscape($accountCode) ?>" <?= $account['nationality'] === $accountCode ? 'selected' : '' ?>><?= accountEscape($accountCountries[$accountCode]) ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php foreach ($accountCountries as $accountCode => $accountCountry): ?>
                            <?php if (in_array($accountCode, $accountPinnedCountries, true)) continue; ?>
                            <option value="<?= accountEscape($accountCode) ?>" <?= $account['nationality'] === $accountCode ? 'selected' : '' ?>><?= accountEscape($accountCountry) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php elseif ($field === 'email' || ($field === 'phone' && $account['phone'] !== '')): ?>
                    <?php
                        $maskedValue = $field === 'email'
                            ? chnMaskEmail($account['email'])
                            : accountMaskPhone($account['phone']);
                        $showAria = t('account.show_value', ['field' => $config[0]]);
                        $hideAria = t('account.hide_value', ['field' => $config[0]]);
                    ?>
                    <div class="account-settings__secret" data-secret-field="<?= $field ?>">
                        <span class="form-control account-settings__masked" id="account-<?= $field ?>-masked"><?= accountEscape($maskedValue) ?></span>
                        <input class="form-control" id="account-<?= $field ?>" name="<?= $field ?>" type="<?= $config[1] ?>"
                               autocomplete="<?= $config[2] ?>" hidden
                               <?= $accountReadOnly ? 'readonly aria-readonly="true"' : '' ?>
                               value="<?= accountEscape($account[$field]) ?>"
                               <?= $isRequired ? 'required' : '' ?>
                               <?= $field === 'phone' ? 'maxlength="16" inputmode="tel"' : 'maxlength="255"' ?>
                               aria-describedby="account-<?= $field ?>-help account-<?= $field ?>-error">
                        <button class="btn btn--outline account-settings__reveal" type="button"
                                data-secret-toggle
                                aria-controls="account-<?= $field ?>"
                                aria-pressed="false"
                                aria-label="<?= accountEscape($showAria) ?>"
                                data-label-show="<?= accountEscape($showAria) ?>"
                                data-label-hide="<?= accountEscape($hideAria) ?>">
                            <span class="account-settings__eye-icon account-settings__eye-icon--show" aria-hidden="true"></span>
                        </button>
                    </div>
                    <?php else: ?>
                    <input class="form-control" id="account-<?= $field ?>" name="<?= $field ?>" type="<?= $config[1] ?>"
                           autocomplete="<?= $config[2] ?>"
                           <?= $accountReadOnly ? 'readonly aria-readonly="true"' : '' ?>
                           value="<?= accountEscape($field === 'nationality' ? $accountNationalityName : $account[$field]) ?>"
                           <?= $isRequired ? 'required' : '' ?>
                           <?= $field === 'phone' ? 'maxlength="16" inputmode="tel"' : (in_array($field, ['name', 'surname', 'email'], true) ? 'maxlength="255"' : '') ?>
                           aria-describedby="account-<?= $field ?>-help account-<?= $field ?>-error">
                    <?php endif; ?>
                    <p class="form-hint" id="account-<?= $field ?>-help" <?= $accountReadOnly ? 'hidden' : '' ?>><?php if ($accountReadOnly): ?><?php elseif ($field === 'phone'): ?><?= te('account.phone_hint') ?><?php elseif ($field === 'nationality'): ?><?= te('account.nationality_hint') ?><?php elseif ($field === 'birth_date'): ?><?= te('account.birth_date_hint') ?><?php elseif ($field === 'email'): ?><?= te('account.email_hint') ?><?php else: ?><?= te('account.name_hint') ?><?php endif; ?></p>
                    <p class="form-error" id="account-<?= $field ?>-error"></p>
                </div>
                <?php endforeach; ?>

                <div class="account-settings__field">
                    <label class="form-label" for="account-gender"><?= te('account.gender') ?></label>
                    <select class="form-control" id="account-gender" name="gender" <?= !$accountCanManageSettings ? 'disabled aria-disabled="true"' : '' ?> aria-describedby="account-gender-help">
                        <?php if (!$accountGenderSupported): ?>
                            <option value="" selected disabled><?= $accountCanManageSettings ? te('account.gender_choose') : te('account.gender_not_specified') ?></option>
                        <?php endif; ?>
                        <?php foreach ($accountGenderOptions as $value => $label): ?>
                            <option value="<?= accountEscape($value) ?>" <?= $account['gender'] === $value ? 'selected' : '' ?>><?= accountEscape($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="form-hint" id="account-gender-help"><?php if (!$accountGenderSupported && $account['gender'] !== ''): ?><?= te('account.gender_current', ['value' => $accountGenderValueLabels[$account['gender']] ?? $account['gender']]) ?> <?php endif; ?><?php if ($accountCanManageSettings): ?><?= te('account.gender_keep') ?><?php endif; ?></p>
                </div>

                <?php if ($accountIsPatient): ?>
                <div class="account-settings__field">
                    <label class="form-label" for="account-full_address"><?= te('account.address') ?></label>
                    <input class="form-control" id="account-full_address" name="full_address" type="text"
                           autocomplete="street-address" maxlength="255"
                           value="<?= accountEscape($account['full_address']) ?>"
                           aria-describedby="account-full_address-help account-full_address-error">
                    <p class="form-hint" id="account-full_address-help"><?= te('account.address_hint') ?></p>
                    <p class="form-error" id="account-full_address-error"></p>
                </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="card account-settings__section" aria-labelledby="preferences-title">
            <header class="card__header">
                <div>
                    <h2 class="card__title" id="preferences-title"><?= te('account.preferences_title') ?></h2>
                    <p class="card__subtitle"><?= te('account.preferences_subtitle') ?></p>
                </div>
            </header>
            <div class="account-settings__grid">
                <div class="account-settings__field">
                    <label class="form-label" for="account-language"><?= te('account.language') ?></label>
                    <select class="form-control" id="account-language" name="preferred_language">
                        <?php foreach ($chnLanguages as $code => $language): ?>
                            <option value="<?= accountEscape($code) ?>" <?= $code === chnLang() ? 'selected' : '' ?>><?= accountEscape($language['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="form-hint"><?= te('account.language_hint') ?></p>
                </div>
            </div>
        </section>

        <div class="card account-settings__actions">
            <div class="account-settings__buttons">
                <button class="btn btn--primary" id="account-save" type="button"><?= te('account.save') ?></button>
                <button class="btn btn--outline" type="reset"><?= te('account.cancel_changes') ?></button>
            </div>
            <p class="account-settings__result" id="account-result" role="status" aria-live="polite"></p>
            <p class="form-hint" id="account-unsaved" aria-live="polite"><?= te('account.no_unsaved') ?></p>
            <noscript><p class="form-hint"><?= te('account.noscript') ?></p></noscript>
        </div>
    </form>

    <section class="card account-settings__section" aria-labelledby="security-title">
        <header class="card__header">
            <div>
                <h2 class="card__title" id="security-title"><?= te('account.security_title') ?></h2>
                <p class="card__subtitle"><?= te('account.security_subtitle') ?></p>
            </div>
        </header>
        <p><?= te('account.password_intro') ?></p>
        <button class="btn btn--outline" id="password-open" type="button"><?= te('account.change_password_button') ?></button>
        <dialog class="account-settings__password" id="password-dialog" aria-labelledby="password-title" aria-describedby="password-help">
            <h2 class="card__title" id="password-title"><?= te('account.change_password') ?></h2>
            <p id="password-help"><?= te('account.password_help') ?></p>
            <form id="password-form" method="post" action="<?= accountEscape($passwordEndpoint) ?>"
                  data-password-url="<?= accountEscape($passwordEndpoint) ?>"
                  onsubmit="return false" novalidate>
                <label class="form-label" for="password-current"><?= te('account.password_current') ?></label>
                <input class="form-control" id="password-current" name="current_password" type="password" autocomplete="current-password" maxlength="255" required aria-describedby="password-current-error">
                <p class="form-error" id="password-current-error"></p>
                <label class="form-label" for="password-new"><?= te('account.password_new') ?></label>
                <input class="form-control" id="password-new" name="new_password" type="password" autocomplete="new-password" minlength="8" maxlength="255" required aria-describedby="password-new-error">
                <p class="form-error" id="password-new-error"></p>
                <label class="form-label" for="password-confirm"><?= te('account.password_confirm') ?></label>
                <input class="form-control" id="password-confirm" name="password_confirm" type="password" autocomplete="new-password" maxlength="255" required aria-describedby="password-confirm-error">
                <p class="form-error" id="password-confirm-error"></p>
                <div class="account-settings__buttons">
                    <button class="btn btn--primary" id="password-check" type="button"><?= te('account.password_check') ?></button>
                    <button class="btn btn--outline" id="password-cancel" type="button"><?= te('account.cancel') ?></button>
                </div>
                <p class="account-settings__result" id="password-result" role="status" aria-live="polite"></p>
            </form>
        </dialog>

        <hr class="account-settings__divider">

        <div class="account-settings__twofa" id="twofa-section"
             data-twofa-url="<?= accountEscape($twofaEndpoint) ?>"
             data-enabled="<?= $twofaEnabled ? 'true' : 'false' ?>"
             data-masked-email="<?= accountEscape($twofaMaskedEmail) ?>"
             data-messages="<?= chnJsMessages([
                 'statusOn' => 'account.twofa_status_on',
                 'statusOff' => 'account.twofa_status_off',
                 'enableButton' => 'account.twofa_enable_button',
                 'disableButton' => 'account.twofa_disable_button',
                 'enabledSince' => 'account.twofa_enabled_since',
                 'passwordRequired' => 'account.password_current_required',
                 'passwordInvalid' => 'account.password_current_invalid',
                 'codeRequired' => 'account.twofa_code_required',
                 'codeInvalid' => 'account.twofa_code_invalid',
                 'codeIncorrect' => 'account.twofa_code_incorrect',
                 'codeIncorrectRemaining' => 'account.twofa_code_incorrect_remaining',
                 'codeExpired' => 'account.twofa_code_expired',
                 'tooManyAttempts' => 'account.twofa_too_many_attempts',
                 'sessionExpired' => 'account.twofa_session_expired',
                 'resendCooldown' => 'account.twofa_resend_cooldown',
                 'resendLimit' => 'account.twofa_resend_limit',
                 'emailFailed' => 'account.twofa_email_failed',
                 'resendLabel' => 'account.twofa_resend',
                 'resendWait' => 'account.twofa_resend_wait',
                 'resendSent' => 'account.twofa_resend_sent',
                 'step2Intro' => 'account.twofa_enable_step2_help',
                 'enabledSuccess' => 'account.twofa_enabled_success',
                 'disabledSuccess' => 'account.twofa_disabled_success',
                 'genericError' => 'account.twofa_error',
             ]) ?>">
            <div class="account-settings__twofa-head">
                <h3 class="account-settings__twofa-title"><?= te('account.twofa_title') ?></h3>
                <span class="account-settings__badge <?= $twofaEnabled ? 'account-settings__badge--on' : 'account-settings__badge--off' ?>"
                      id="twofa-status-badge" role="status" aria-live="polite"><?= $twofaEnabled ? te('account.twofa_status_on') : te('account.twofa_status_off') ?></span>
            </div>
            <p class="account-settings__twofa-desc"><?= te('account.twofa_desc', ['email' => $twofaMaskedEmail]) ?></p>
            <p class="form-hint account-settings__twofa-meta" id="twofa-enabled-meta" <?= $twofaEnabled && $twofaEnabledDate !== '' ? '' : 'hidden' ?>><?= $twofaEnabled && $twofaEnabledDate !== '' ? te('account.twofa_enabled_since', ['date' => $twofaEnabledDate]) : '' ?></p>
            <div class="account-settings__buttons">
                <button class="btn <?= $twofaEnabled ? 'btn--outline' : 'btn--primary' ?>" id="twofa-toggle-btn" type="button"><?= $twofaEnabled ? te('account.twofa_disable_button') : te('account.twofa_enable_button') ?></button>
            </div>
        </div>

        <dialog class="account-settings__password" id="twofa-enable-dialog" aria-labelledby="twofa-enable-title" aria-describedby="twofa-enable-desc">
            <h2 class="card__title" id="twofa-enable-title"><?= te('account.twofa_enable_title') ?></h2>
            <p id="twofa-enable-desc"><?= te('account.twofa_enable_step1_help', ['email' => $twofaMaskedEmail]) ?></p>

            <form id="twofa-enable-step1" method="post" onsubmit="return false" novalidate>
                <label class="form-label" for="twofa-enable-password"><?= te('account.password_current') ?></label>
                <input class="form-control" id="twofa-enable-password" name="current_password" type="password"
                       autocomplete="current-password" maxlength="255" required aria-describedby="twofa-enable-password-error">
                <p class="form-error" id="twofa-enable-password-error"></p>
                <div class="account-settings__buttons">
                    <button class="btn btn--primary" id="twofa-send-code" type="button"><?= te('account.twofa_send_code') ?></button>
                    <button class="btn btn--outline" id="twofa-enable-cancel1" type="button"><?= te('account.cancel') ?></button>
                </div>
            </form>

            <form id="twofa-enable-step2" method="post" onsubmit="return false" novalidate hidden>
                <p class="form-hint account-settings__twofa-step2-intro" id="twofa-step2-intro"></p>
                <label class="form-label" for="twofa-enable-code"><?= te('account.twofa_code_label') ?></label>
                <input class="form-control account-settings__otp" id="twofa-enable-code" name="code" type="text"
                       inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code"
                       placeholder="000000" required aria-describedby="twofa-enable-code-hint twofa-enable-code-error">
                <p class="form-hint" id="twofa-enable-code-hint"><?= te('account.twofa_code_hint') ?></p>
                <p class="form-error" id="twofa-enable-code-error"></p>
                <div class="account-settings__buttons">
                    <button class="btn btn--primary" id="twofa-confirm-enable" type="button"><?= te('account.twofa_confirm_enable') ?></button>
                    <button class="btn btn--outline" id="twofa-resend-enable" type="button"><?= te('account.twofa_resend') ?></button>
                    <button class="btn btn--outline" id="twofa-enable-cancel2" type="button"><?= te('account.cancel') ?></button>
                </div>
            </form>

            <p class="account-settings__result" id="twofa-enable-result" role="status" aria-live="polite"></p>
        </dialog>

        <dialog class="account-settings__password" id="twofa-disable-dialog" aria-labelledby="twofa-disable-title" aria-describedby="twofa-disable-desc">
            <h2 class="card__title" id="twofa-disable-title"><?= te('account.twofa_disable_title') ?></h2>
            <p id="twofa-disable-desc"><?= te('account.twofa_disable_help') ?></p>
            <form id="twofa-disable-form" method="post" onsubmit="return false" novalidate>
                <label class="form-label" for="twofa-disable-password"><?= te('account.password_current') ?></label>
                <input class="form-control" id="twofa-disable-password" name="current_password" type="password"
                       autocomplete="current-password" maxlength="255" required aria-describedby="twofa-disable-password-error">
                <p class="form-error" id="twofa-disable-password-error"></p>
                <div class="account-settings__buttons">
                    <button class="btn btn--danger" id="twofa-confirm-disable" type="button"><?= te('account.twofa_confirm_disable') ?></button>
                    <button class="btn btn--outline" id="twofa-disable-cancel" type="button"><?= te('account.cancel') ?></button>
                </div>
                <p class="account-settings__result" id="twofa-disable-result" role="status" aria-live="polite"></p>
            </form>
        </dialog>
    </section>
</div>
</main>
</body>
</html>
