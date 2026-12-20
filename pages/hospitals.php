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
    <script src="../js/hospitals.js?v=<?= filemtime($chnProjectRoot . '/js/hospitals.js') ?>" defer></script>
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

        <p class="alert alert--info hospitals-notice" id="hospitals-notice" role="status" tabindex="-1" hidden
           data-messages="<?= chnJsMessages([
               'hospital_created' => 'hospitals.hospital_created',
               'hospital_updated' => 'hospitals.hospital_updated',
               'required' => 'hospitals.field_required',
               'invalid_chars' => 'hospitals.invalid_chars',
               'phone_invalid' => 'hospitals.phone_invalid',
               'request_failed' => 'hospitals.request_failed',
               'add_title' => 'hospitals.add_hospital',
               'edit_title' => 'hospitals.edit_hospital',
               'save_add' => 'hospitals.save_hospital',
               'save_edit' => 'hospitals.update_hospital',
           ]) ?>"></p>

        <div class="hospitals-forms">
            <section class="card" aria-labelledby="hospital-form-title">
                <header class="card__header">
                    <div>
                        <h2 class="card__title" id="hospital-form-title"><?= te('hospitals.add_hospital') ?></h2>
                        <p class="card__subtitle"><?= te('hospitals.public_only_note') ?></p>
                    </div>
                </header>
                <form id="hospital-form" method="post" novalidate
                      data-create-url="../backend/create_hospital.php"
                      data-update-url="../backend/update_hospital.php"
                      data-mode="create">
                    <input type="hidden" name="hospital_id" id="hospital-id" value="">
                    <div class="hospitals-form__grid">
                        <div class="form-group">
                            <label class="form-label" for="hospital-name"><?= te('hospitals.name') ?> *</label>
                            <input class="form-control" id="hospital-name" name="hospital_name" type="text" maxlength="200" required>
                            <p class="form-error" id="hospital-name-error" hidden></p>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="hospital-city"><?= te('hospitals.city') ?> *</label>
                            <input class="form-control" id="hospital-city" name="city" type="text" maxlength="100" required>
                            <p class="form-error" id="hospital-city-error" hidden></p>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="hospital-phone"><?= te('hospitals.phone') ?></label>
                            <input class="form-control" id="hospital-phone" name="phone" type="tel" maxlength="16" inputmode="tel">
                            <p class="form-error" id="hospital-phone-error" hidden></p>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="hospital-address"><?= te('hospitals.address') ?></label>
                            <input class="form-control" id="hospital-address" name="address" type="text" maxlength="255">
                            <p class="form-error" id="hospital-address-error" hidden></p>
                        </div>
                    </div>
                    <div class="card__footer">
                        <button type="button" class="btn btn--outline" id="hospital-cancel" hidden><?= te('hospitals.cancel') ?></button>
                        <button type="submit" class="btn btn--primary" id="hospital-submit"><?= te('hospitals.save_hospital') ?></button>
                    </div>
                </form>
            </section>
        </div>

        <section class="hospitals-directory" aria-labelledby="hospitals-list-title">
            <h2 class="hospitals-directory__title" id="hospitals-list-title"><?= te('hospitals.directory_title') ?> (<?= count($hospitals) ?>)</h2>
            <div class="hospitals-cards">
                <?php foreach ($hospitals as $h): ?>
                    <?php
                    $editJson = json_encode([
                        'hospital_id' => $h['hospital_id'],
                        'hospital_name' => $h['hospital_name'],
                        'city' => $h['city'],
                        'phone' => $h['phone'],
                        'address' => $h['address'],
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    ?>
                    <article class="card hospital-card">
                        <header class="card__header hospital-card__header">
                            <div>
                                <h3 class="card__title"><?= hospitalsEscape($h['hospital_name']) ?></h3>
                                <p class="card__subtitle">
                                    <?= hospitalsEscape($h['city'] !== '' ? $h['city'] : 'Cyprus') ?>
                                </p>
                            </div>
                            <button type="button" class="btn btn--outline btn--sm" data-hospital-edit data-hospital="<?= hospitalsEscape((string) $editJson) ?>">
                                <?= te('hospitals.edit') ?>
                            </button>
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
