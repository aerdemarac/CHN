<?php
declare(strict_types=1);

require_once __DIR__ . '/i18n.php';

$chnTermsTag = ($chnTermsHeading ?? 'h2') === 'h3' ? 'h3' : 'h2';
$chnTermsText = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$chnTermsSections = chnLookup('terms.sections');
?>
<p class="terms__version"><?= te('terms.version', ['version' => '1.0', 'date' => chnDate(new DateTimeImmutable('2026-12-21'), 'medium')]) ?></p>
<p class="terms__intro"><?= te('terms.intro') ?></p>
<?php foreach (is_array($chnTermsSections) ? $chnTermsSections : [] as $chnTermsIndex => $chnTermsSection): ?>
    <section class="terms__section">
        <<?= $chnTermsTag ?> class="terms__heading"><?= $chnTermsIndex + 1 ?>. <?= $chnTermsText($chnTermsSection['title']) ?></<?= $chnTermsTag ?>>
        <?php foreach ($chnTermsSection['items'] as $chnTermsItemIndex => $chnTermsItem): ?>
            <?php $chnTermsItem = is_array($chnTermsItem) ? $chnTermsItem : ['text' => $chnTermsItem]; ?>
            <div class="terms__item">
                <span class="terms__number"><?= ($chnTermsIndex + 1) . '.' . ($chnTermsItemIndex + 1) ?></span>
                <div class="terms__text">
                    <p><?php if (isset($chnTermsItem['strong'])): ?><strong><?= $chnTermsText($chnTermsItem['strong']) ?></strong> <?php endif; ?><?= $chnTermsText($chnTermsItem['text']) ?></p>
                    <?php if (isset($chnTermsItem['list'])): ?>
                        <ul>
                            <?php foreach ($chnTermsItem['list'] as $chnTermsListItem): ?>
                                <li><?= $chnTermsText($chnTermsListItem) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if (isset($chnTermsItem['after'])): ?>
                        <p><?= $chnTermsText($chnTermsItem['after']) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </section>
<?php endforeach; ?>
<?php
unset($chnTermsTag, $chnTermsHeading, $chnTermsText, $chnTermsSections, $chnTermsIndex, $chnTermsSection, $chnTermsItemIndex, $chnTermsItem, $chnTermsListItem);
