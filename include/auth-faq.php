<?php
declare(strict_types=1);

require_once __DIR__ . '/i18n.php';

$chnFaqLinks = [
    'login' => ['label' => t('register.log_in'), 'href' => 'login.php'],
    'forgot' => ['label' => t('login.forgot'), 'href' => 'forgot-password.php'],
    'emergency' => [
        'label' => t('common.emergency'),
        'href' => 'pages/emergency-call.php?' . http_build_query(['lang' => chnLang()]),
        'danger' => true,
    ],
];

$chnFaqTopics = [
    'banned' => ['emergency'],
    'verify' => ['login'],
    'national_id' => [],
    'register_error' => ['login', 'forgot'],
    'password' => ['forgot'],
    'twofa' => ['login'],
    'roles' => [],
    'locked' => ['forgot'],
    'urgent' => ['emergency'],
    'about_chn' => [],
    'phone' => [],
    'language' => [],
    'portal_features' => ['login'],
    'session_support' => ['forgot'],
];

$chnFaqData = [
    'ui' => [
        'open' => t('faq.open'),
        'tooltip' => t('faq.tooltip'),
        'title' => t('faq.title'),
        'subtitle' => t('faq.subtitle'),
        'close' => t('faq.close'),
        'welcome' => t('faq.welcome'),
        'topics' => t('faq.topics'),
        'searchLabel' => t('faq.search_label'),
        'searchPlaceholder' => t('faq.search_placeholder'),
        'noResults' => t('faq.no_results'),
        'disclaimer' => t('faq.disclaimer'),
    ],
    'items' => [],
];

foreach ($chnFaqTopics as $chnFaqKey => $chnFaqLinkKeys) {
    $chnFaqData['items'][] = [
        'id' => $chnFaqKey,
        'question' => t('faq.' . $chnFaqKey . '.question'),
        'answer' => t('faq.' . $chnFaqKey . '.answer'),
        'keywords' => t('faq.' . $chnFaqKey . '.keywords'),
        'links' => array_map(static fn (string $linkKey): array => $chnFaqLinks[$linkKey], $chnFaqLinkKeys),
    ];
}

$chnFaqRoot = dirname(__DIR__);
?>
<link rel="stylesheet" href="css/auth-faq.css?v=<?= filemtime($chnFaqRoot . '/css/auth-faq.css') ?>">
<div class="auth-faq" id="auth-faq"
     data-faq="<?= htmlspecialchars((string) json_encode($chnFaqData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></div>
<script src="js/auth-faq.js?v=<?= filemtime($chnFaqRoot . '/js/auth-faq.js') ?>" defer></script>
<?php
unset($chnFaqLinks, $chnFaqTopics, $chnFaqData, $chnFaqKey, $chnFaqLinkKeys, $chnFaqRoot);
