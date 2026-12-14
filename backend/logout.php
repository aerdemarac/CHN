<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/twofa.php';

chnStartSession();
chnRequireJsonPost();

$logoutUserId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
if ($logoutUserId > 0) {
    try {
        chnClearUserTwoFactorChallenges(chnGetPdo(), $logoutUserId, 'enable');
    } catch (Throwable $e) {
        chnLogError('Logout 2FA cleanup error: ' . $e->getMessage());
    }
}

chnDestroySession();

$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/backend/logout.php', 2));
$baseUrl = '/' . trim($scriptDir, '/') . '/';
$baseUrl = preg_replace('~/+~', '/', $baseUrl) ?: '/';

chnJsonSuccess(
    ['redirect' => $baseUrl . 'login.php'],
    'Logged out.',
    200
);
