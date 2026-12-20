<?php
declare(strict_types=1);

$chnProjectRoot = dirname(__DIR__);
require_once $chnProjectRoot . '/backend/auth.php';
require_once $chnProjectRoot . '/backend/db.php';
require_once $chnProjectRoot . '/include/i18n.php';

$sessionUser = requireRole(['admin'], false);

function hospitalsEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$hospitals = [];
try {
    $pdo = chnGetPdo();
    $hospRows = $pdo->query(
        'SELECT hospital_id, hospital_name, hospital_type, city, address, phone
         FROM `hospital`
         ORDER BY hospital_name ASC'
    )->fetchAll();

    foreach ($hospRows as $row) {
        $hospitals[] = [
            'hospital_id' => (int) $row['hospital_id'],
            'hospital_name' => (string) $row['hospital_name'],
            'hospital_type' => (string) $row['hospital_type'],
            'city' => (string) ($row['city'] ?? ''),
            'address' => (string) ($row['address'] ?? ''),
            'phone' => (string) ($row['phone'] ?? ''),
        ];
    }
} catch (Throwable $e) {
    chnLogError('Hospitals page load error: ' . $e->getMessage());
}

$chnPageTitle = t('hospitals.page_title');
$chnUserName = trim($sessionUser['name'] . ' ' . $sessionUser['surname']);
$chnUserRole = 'admin';
?>
<!DOCTYPE html>
<html lang="<?= hospitalsEscape(chnLang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CHN | <?= te('hospitals.page_title') ?></title>
    <link rel="icon" type="image/x-icon" href="../assets/icon.ico">
    <link rel="stylesheet" href="../css/style.css?v=<?= filemtime($chnProjectRoot . '/css/style.css') ?>">
    <link rel="stylesheet" href="../css/hospitals.css?v=<?= filemtime($chnProjectRoot . '/css/hospitals.css') ?>">
    <script src="../js/sidebar.js?v=<?= filemtime($chnProjectRoot . '/js/sidebar.js') ?>" defer></script>
    <script src="../js/topbar.js?v=<?= filemtime($chnProjectRoot . '/js/topbar.js') ?>" defer></script>
</head>
<body>
<?php
require $chnProjectRoot . '/include/left-sidebar.php';
require $chnProjectRoot . '/include/top-bar.php';
?>

<main class="content" id="main-content" tabindex="-1">
    <div class="content__inner hospitals">
        <header class="page-header">
            <div>
                <h1 class="page-header__title"><?= te('hospitals.title') ?></h1>
                <p class="page-header__subtitle"><?= te('hospitals.subtitle') ?></p>
            </div>
        </header>

        <section class="hospitals-directory" aria-labelledby="hospitals-list-title">
            <h2 class="hospitals-directory__title" id="hospitals-list-title"><?= te('hospitals.directory_title') ?> (<?= count($hospitals) ?>)</h2>
            <div class="hospitals-cards">
                <?php foreach ($hospitals as $h): ?>
                    <article class="card hospital-card">
                        <header class="card__header hospital-card__header">
                            <div>
                                <h3 class="card__title"><?= hospitalsEscape($h['hospital_name']) ?></h3>
                                <p class="card__subtitle">
                                    <?= hospitalsEscape($h['city'] !== '' ? $h['city'] : 'Cyprus') ?>
                                </p>
                            </div>
                        </header>
                        <div class="hospital-card__details">
                            <?php if ($h['phone'] !== ''): ?>
                                <p class="hospital-card__meta"><strong><?= te('hospitals.phone') ?>:</strong> <?= hospitalsEscape($h['phone']) ?></p>
                            <?php endif; ?>
                            <?php if ($h['address'] !== ''): ?>
                                <p class="hospital-card__address"><strong><?= te('hospitals.address') ?>:</strong> <?= hospitalsEscape($h['address']) ?></p>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
</main>
</body>
</html>
