<?php
declare(strict_types=1);

require_once __DIR__ . '/include/i18n.php';
require_once __DIR__ . '/backend/db.php';
require_once __DIR__ . '/backend/auth.php';

$token = trim((string) ($_GET['token'] ?? ''));
$tokenHash = chnParsePasswordResetToken($token);
$tokenValid = false;
$tokenError = t('reset.invalid_token');

if ($tokenHash !== null) {
    try {
        $pdo = chnGetPdo();
        $stmt = $pdo->prepare(
            'SELECT user_id
             FROM `user`
             WHERE verify_token = :token_hash
               AND verify = 1
               AND is_banned = 0
             LIMIT 1'
        );
        $stmt->execute([':token_hash' => $tokenHash]);
        $tokenValid = $stmt->fetch() !== false;
    } catch (Throwable $e) {
        chnLogError('Reset password page error: ' . $e->getMessage());
        $tokenError = t('auth.server_error');
    }
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(chnLang(), ENT_QUOTES, 'UTF-8') ?>" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= te('reset.page_title') ?> | Cyprus Health-Care Network</title>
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
        <section class="auth-card" aria-labelledby="reset-title">
            <header class="auth-card__header">
                <img class="auth-card__logo" src="assets/logos/chn-logo.png" alt="Cyprus Health-Care Network">
                <h1 class="auth-card__title" id="reset-title"><?= te('reset.title') ?></h1>
                <?php if ($tokenValid): ?>
                    <p class="auth-card__subtitle"><?= te('reset.subtitle') ?></p>
                <?php endif; ?>
            </header>

            <?php if ($tokenValid): ?>
                <div class="auth-notice" id="reset-notice" role="alert" hidden></div>

                <div class="auth-success" id="reset-success" hidden>
                    <h2 class="auth-success__title" id="reset-success-title" tabindex="-1"><?= te('reset.success_title') ?></h2>
                    <p class="auth-success__text"><?= te('reset.success_text') ?></p>
                    <a class="btn btn--primary" href="login.php"><?= te('register.log_in') ?></a>
                </div>

                <form class="auth-form" id="reset-form" action="backend/reset_password.php" method="post" novalidate
                      data-messages="<?= chnJsMessages([
                          'password_required' => 'register.password_required',
                          'password_weak' => 'register.password_weak',
                          'password_confirm_required' => 'register.password_confirm_required',
                          'password_mismatch' => 'register.password_mismatch',
                          'INVALID_TOKEN' => 'reset.invalid_token',
                          'INVALID_PASSWORD' => 'register.password_weak',
                          'PASSWORD_MISMATCH' => 'register.password_mismatch',
                          'server_error' => 'auth.server_error',
                          'network_error' => 'auth.network_error',
                      ]) ?>">
                    <input type="hidden" name="token" value="<?= e($token) ?>">

                    <div class="auth-form__field">
                        <label class="auth-form__label" for="password"><?= te('reset.new_password') ?></label>
                        <div class="auth-form__password">
                            <input class="auth-form__input" type="password" id="password" name="new_password"
                                   autocomplete="new-password" placeholder="********"
                                   aria-describedby="password-hint password-error" required>
                            <button class="auth-form__toggle" type="button"
                                    aria-label="<?= te('auth.show_password') ?>" aria-controls="password" aria-pressed="false"
                                    data-label-show="<?= te('auth.show_password') ?>" data-label-hide="<?= te('auth.hide_password') ?>">
                                <span class="icon icon--eye" aria-hidden="true"></span>
                            </button>
                        </div>
                        <p class="auth-form__hint" id="password-hint"><?= te('register.password_hint') ?></p>
                        <p class="auth-form__error" id="password-error" role="alert"></p>
                    </div>

                    <div class="auth-form__field">
                        <label class="auth-form__label" for="password-confirm"><?= te('register.password_confirm') ?></label>
                        <div class="auth-form__password">
                            <input class="auth-form__input" type="password" id="password-confirm" name="password_confirm"
                                   autocomplete="new-password" placeholder="********" required>
                            <button class="auth-form__toggle" type="button"
                                    aria-label="<?= te('auth.show_password') ?>" aria-controls="password-confirm" aria-pressed="false"
                                    data-label-show="<?= te('auth.show_password') ?>" data-label-hide="<?= te('auth.hide_password') ?>">
                                <span class="icon icon--eye" aria-hidden="true"></span>
                            </button>
                        </div>
                        <p class="auth-form__error" id="password-confirm-error" role="alert"></p>
                    </div>

                    <button class="btn btn--primary" type="submit"><?= te('reset.submit') ?></button>
                </form>

                <p class="auth-card__footer" id="reset-footer">
                    <a class="auth-form__link" href="login.php"><?= te('forgot.back_to_login') ?></a>
                </p>
            <?php else: ?>
                <div class="auth-notice auth-notice--danger" role="alert">
                    <?= e($tokenError) ?>
                </div>
                <p class="auth-card__footer">
                    <a class="auth-form__link" href="forgot-password.php"><?= te('reset.request_new') ?></a>
                    &middot;
                    <a class="auth-form__link" href="login.php"><?= te('register.log_in') ?></a>
                </p>
            <?php endif; ?>
        </section>
    </main>

    <a class="auth__emergency" href="<?= htmlspecialchars('pages/emergency-call.php?' . http_build_query(['lang' => chnLang()]), ENT_QUOTES, 'UTF-8') ?>">
        <span class="icon icon--phone" aria-hidden="true"></span>
        <?= te('common.emergency') ?>
    </a>

    <?php require __DIR__ . '/include/auth-faq.php'; ?>
</body>
</html>
