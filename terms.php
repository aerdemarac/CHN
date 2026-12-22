<?php
declare(strict_types=1);

require_once __DIR__ . '/include/i18n.php';
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(chnLang(), ENT_QUOTES, 'UTF-8') ?>" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= te('terms.page_title') ?> | Cyprus Health-Care Network</title>
    <link rel="icon" type="image/x-icon" href="assets/icon.ico">
    <link rel="preload" href="assets/fonts/InterVariable.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="css/auth.css?v=<?= filemtime(__DIR__ . '/css/auth.css') ?>">
    <link rel="stylesheet" href="css/terms.css?v=<?= filemtime(__DIR__ . '/css/terms.css') ?>">
</head>
<body class="terms-page">

    <header class="terms-page__bar">
        <img class="terms-page__logo" src="assets/logos/chn-logo.png" alt="Cyprus Health-Care Network">
        <?php require __DIR__ . '/include/auth-language.php'; ?>
    </header>

    <main class="terms-page__card">
        <h1 class="terms-page__title"><?= te('terms.title') ?></h1>
        <div class="terms">
            <?php require __DIR__ . '/include/terms-content.php'; ?>
        </div>
        <p class="terms-page__back">
            <a class="auth-form__link" href="register.php"><?= te('terms.back') ?></a>
        </p>
    </main>

</body>
</html>
