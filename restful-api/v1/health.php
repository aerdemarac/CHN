<?php
declare(strict_types=1);

$pdo->query('SELECT 1');

chnApiJsonSuccess([
    'service' => 'chn-internal-api',
    'version' => 'v1',
    'database' => 'connected',
]);
