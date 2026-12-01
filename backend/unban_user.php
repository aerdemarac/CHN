<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mailer.php';

$sessionUser = requireRole(['admin'], true);
$input = chnRequireJsonPost();

$targetUserId = (int) ($input['user_id'] ?? 0);
if ($targetUserId <= 0) {
    chnJsonError('INVALID_INPUT', 'A valid user ID is required to unban.', 422);
}

if ($targetUserId === $sessionUser['user_id']) {
    chnJsonError('CANNOT_UNBAN_SELF', 'You cannot modify ban status on your own account.', 400);
}

$targetUser = null;
$wasBanned = false;

try {
    $pdo = chnGetPdo();
    $pdo->beginTransaction();

    $userStmt = $pdo->prepare(
        'SELECT user_id, email, name, surname, is_banned
         FROM `user`
         WHERE user_id = :user_id
         LIMIT 1
         FOR UPDATE'
    );
    $userStmt->execute([':user_id' => $targetUserId]);
    $targetUser = $userStmt->fetch();

    if ($targetUser === false) {
        $pdo->rollBack();
        chnJsonError('USER_NOT_FOUND', 'User account not found.', 404);
    }

    $wasBanned = (int) $targetUser['is_banned'] === 1;
    if ($wasBanned) {
        $updStmt = $pdo->prepare('UPDATE `user` SET is_banned = 0 WHERE user_id = :user_id');
        $updStmt->execute([':user_id' => $targetUserId]);
        chnCreateNotification(
            $pdo,
            $targetUserId,
            'Your CHN account suspension was lifted by an administrator.'
        );
    }

    $pdo->commit();
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    chnLogError('Unban user error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to unban user account.', 500);
}

if ($wasBanned && $targetUser !== null) {
    chnSendNotificationEmail(
        $targetUser,
        'Your CHN account suspension was lifted',
        'An administrator lifted the suspension on your CHN account. You can sign in again.',
        'login.php',
        'Sign in to CHN'
    );
}

chnJsonSuccess(
    ['user_id' => $targetUserId, 'is_banned' => false],
    $wasBanned ? 'User account has been unbanned.' : 'User account is already active.',
    200
);
