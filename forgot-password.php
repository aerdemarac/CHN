<?php
require_once __DIR__ . '/include/i18n.php';
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(chnLang(), ENT_QUOTES, 'UTF-8') ?>" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= te('forgot.page_title') ?> | Cyprus Health-Care Network</title>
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
        <section class="auth-card" aria-labelledby="forgot-title">
            <header class="auth-card__header">
                <img class="auth-card__logo" src="assets/logos/chn-logo.png" alt="Cyprus Health-Care Network">
                <h1 class="auth-card__title" id="forgot-title"><?= te('forgot.title') ?></h1>
                <p class="auth-card__subtitle"><?= te('forgot.subtitle') ?></p>
            </header>

            <div class="auth-notice" id="forgot-notice" role="alert" hidden></div>

            <div class="auth-success" id="forgot-success" hidden>
                <h2 class="auth-success__title" id="forgot-success-title" tabindex="-1"><?= te('forgot.success_title') ?></h2>
                <p class="auth-success__text"><?= te('forgot.success_text') ?></p>
                <a class="btn btn--primary" href="login.php"><?= te('register.log_in') ?></a>
            </div>

            <form class="auth-form" id="forgot-form" action="backend/request_password_reset.php" method="post" novalidate
                  data-messages="<?= chnJsMessages([
                      'email_required' => 'auth.email_required',
                      'email_invalid' => 'auth.email_invalid',
                      'INVALID_INPUT' => 'auth.email_invalid',
                      'server_error' => 'auth.server_error',
                      'network_error' => 'auth.network_error',
                  ]) ?>">
                <div class="auth-form__field">
                    <label class="auth-form__label" for="email"><?= te('auth.email') ?></label>
                    <input class="auth-form__input" type="email" id="email" name="email"
                           autocomplete="email" maxlength="254" placeholder="name@example.com" required>
                    <p class="auth-form__error" id="email-error" role="alert"></p>
                </div>

                <button class="btn btn--primary" type="submit"><?= te('forgot.submit') ?></button>
            </form>

            <p class="auth-card__footer" id="forgot-footer">
                <a class="auth-form__link" href="login.php"><?= te('forgot.back_to_login') ?></a>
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

