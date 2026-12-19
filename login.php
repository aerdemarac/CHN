<?php
declare(strict_types=1);

require_once __DIR__ . '/backend/auth.php';
require_once __DIR__ . '/backend/db.php';
require_once __DIR__ . '/backend/twofa.php';
require_once __DIR__ . '/include/i18n.php';

chnStartSession();

$pendingTwofa = null;
if (!empty($_SESSION['pending_2fa_user_id'])) {
    try {
        $pendingTwofa = chnGetPendingLoginTwoFactor(chnGetPdo());
    } catch (Throwable $e) {
        chnLogError('Login page pending 2FA check error: ' . $e->getMessage());
        $pendingTwofa = null;
    }
}
$isTwofaActive = $pendingTwofa !== null;
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(chnLang(), ENT_QUOTES, 'UTF-8') ?>" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= te('login.page_title') ?> | Cyprus Health-Care Network</title>
    <link rel="icon" type="image/x-icon" href="assets/icon.ico">
    <link rel="preload" href="assets/fonts/InterVariable.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="css/auth.css?v=<?= filemtime(__DIR__ . '/css/auth.css') ?>">
    <script src="js/auth.js?v=<?= filemtime(__DIR__ . '/js/auth.js') ?>" defer></script>
</head>
<body class="auth">

    <div class="auth__corner">
        <div class="auth__badge">
            <img src="assets/logos/chn-logo.png" alt="CHN">
        </div>
        <?php require __DIR__ . '/include/auth-language.php'; ?>
    </div>

    <main class="auth__main">
        <section class="auth-card" aria-labelledby="login-title">
            <header class="auth-card__header">
                <img class="auth-card__logo" src="assets/logos/chn-logo.png" alt="Cyprus Health-Care Network">
                <h1 class="auth-card__title" id="login-title"
                    data-default-title="<?= te('login.title') ?>"
                    data-twofa-title="<?= te('twofa.title') ?>"><?= $isTwofaActive ? te('twofa.title') : te('login.title') ?></h1>
                <p class="auth-card__subtitle" id="login-subtitle"
                   data-default-subtitle="<?= te('login.subtitle') ?>"
                   data-twofa-subtitle="<?= te('twofa.subtitle') ?>"><?= $isTwofaActive
                    ? te('twofa.subtitle', ['email' => $pendingTwofa['masked_email']])
                    : te('login.subtitle') ?></p>
            </header>

            <div class="auth-notice" id="login-notice" role="alert" hidden></div>
            <div class="auth-notice__actions" id="login-resend-wrap" hidden>
                <button class="auth-form__link" type="button" id="login-resend-btn"
                        data-endpoint="backend/resend_verification.php"><?= te('login.resend_verification') ?></button>
            </div>

            <form class="auth-form" id="login-form" action="backend/login.php" method="post" novalidate
                  <?= $isTwofaActive ? 'hidden' : '' ?>
                  data-messages="<?= chnJsMessages([
                      'email_required' => 'auth.email_required',
                      'email_invalid' => 'auth.email_invalid',
                      'password_required' => 'login.password_required',
                      'ACCOUNT_NOT_VERIFIED' => 'login.not_verified',
                      'ACCOUNT_LOCKED' => 'login.account_locked',
                      'ACCOUNT_BANNED' => 'login.account_banned',
                      'INVALID_CREDENTIALS' => 'login.invalid_credentials',
                      'INVALID_INPUT' => 'auth.email_invalid',
                      'TWOFA_RATE_LIMITED' => 'twofa.rate_limited',
                      'TWOFA_EMAIL_FAILED' => 'twofa.email_failed',
                      'resend_sent' => 'login.resend_sent',
                      'server_error' => 'auth.server_error',
                      'network_error' => 'auth.network_error',
                  ]) ?>">
                <div class="auth-form__field">
                    <label class="auth-form__label" for="email"><?= te('auth.email') ?></label>
                    <input class="auth-form__input" type="email" id="email" name="email"
                           autocomplete="email" placeholder="name@example.com" required>
                    <p class="auth-form__error" id="email-error" role="alert"></p>
                </div>

                <div class="auth-form__field">
                    <label class="auth-form__label" for="password"><?= te('auth.password') ?></label>
                    <div class="auth-form__password">
                        <input class="auth-form__input" type="password" id="password" name="password"
                               autocomplete="current-password" placeholder="********" required>
                        <button class="auth-form__toggle" type="button" id="password-toggle"
                                aria-label="<?= te('auth.show_password') ?>" aria-controls="password" aria-pressed="false"
                                data-label-show="<?= te('auth.show_password') ?>" data-label-hide="<?= te('auth.hide_password') ?>">
                            <span class="icon icon--eye" aria-hidden="true"></span>
                        </button>
                    </div>
                    <p class="auth-form__error" id="password-error" role="alert"></p>
                </div>

                <div class="auth-form__row">
                    <a class="auth-form__link" href="forgot-password.php"><?= te('login.forgot') ?></a>
                </div>

                <button class="btn btn--primary" type="submit"><?= te('login.submit') ?></button>
            </form>

            <form class="auth-form" id="twofa-form" action="backend/verify_2fa.php" method="post" novalidate
                  <?= $isTwofaActive ? '' : 'hidden' ?>
                  data-active="<?= $isTwofaActive ? 'true' : 'false' ?>"
                  data-masked-email="<?= htmlspecialchars((string) ($pendingTwofa['masked_email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                  data-resend-cooldown="<?= (int) ($pendingTwofa['resend_cooldown'] ?? 0) ?>"
                  data-resends-remaining="<?= (int) ($pendingTwofa['resends_remaining'] ?? 0) ?>"
                  data-resend-endpoint="backend/verify_2fa.php"
                  data-cancel-endpoint="backend/verify_2fa.php"
                  data-messages="<?= chnJsMessages([
                      'code_required' => 'twofa.code_required',
                      'code_invalid' => 'twofa.code_invalid',
                      'INVALID_CODE_FORMAT' => 'twofa.code_invalid',
                      'INVALID_CODE' => 'twofa.incorrect_code',
                      'INVALID_CODE_REMAINING' => 'twofa.incorrect_code_remaining',
                      'CODE_EXPIRED' => 'twofa.code_expired',
                      'TWOFA_SESSION_EXPIRED' => 'twofa.session_expired',
                      'ACCOUNT_LOCKED' => 'twofa.account_locked',
                      'ACCOUNT_BANNED' => 'login.account_banned',
                      'ACCOUNT_NOT_VERIFIED' => 'login.not_verified',
                      'RESEND_COOLDOWN' => 'twofa.resend_cooldown_error',
                      'RESEND_LIMIT_REACHED' => 'twofa.resend_limit',
                      'TWOFA_EMAIL_FAILED' => 'twofa.email_failed',
                      'resend_label' => 'twofa.resend',
                      'resend_wait' => 'twofa.resend_wait',
                      'resend_sent' => 'twofa.resend_sent',
                      'server_error' => 'auth.server_error',
                      'network_error' => 'auth.network_error',
                  ]) ?>">
                <div class="auth-form__field">
                    <label class="auth-form__label" for="twofa-code"><?= te('twofa.code_label') ?></label>
                    <input class="auth-form__input auth-form__otp" type="text" id="twofa-code" name="code"
                           inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code"
                           placeholder="000000" required aria-describedby="twofa-code-hint twofa-code-error">
                    <p class="auth-form__hint" id="twofa-code-hint"><?= te('twofa.code_hint') ?></p>
                    <p class="auth-form__error" id="twofa-code-error" role="alert"></p>
                </div>

                <button class="btn btn--primary" type="submit"><?= te('twofa.submit') ?></button>

                <div class="auth-form__row auth-form__row--between">
                    <button class="auth-form__link" type="button" id="twofa-resend-btn"><?= te('twofa.resend') ?></button>
                    <button class="auth-form__link" type="button" id="twofa-cancel-btn"><?= te('twofa.back_to_login') ?></button>
                </div>
            </form>

            <p class="auth-card__footer" id="login-footer" <?= $isTwofaActive ? 'hidden' : '' ?>>
                <?= te('login.no_account') ?>
                <a class="auth-form__link" href="register.php"><?= te('login.register') ?></a>
            </p>
        </section>
    </main>

    <a class="auth__emergency" href="<?= htmlspecialchars('pages/emergency-call.php?' . http_build_query(['lang' => chnLang()]), ENT_QUOTES, 'UTF-8') ?>">
        <span class="icon icon--phone" aria-hidden="true"></span>
        <?= te('common.emergency') ?>
    </a>

    <?php require __DIR__ . '/include/auth-faq.php'; ?>
</body>
</html>
