<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/twofa.php';

$input = chnRequireJsonPost();

$token = trim((string) ($input['token'] ?? ''));
$newPassword = is_string($input['new_password'] ?? null) ? $input['new_password'] : '';
$passwordConfirm = is_string($input['password_confirm'] ?? null) ? $input['password_confirm'] : '';

$tokenHash = chnParsePasswordResetToken($token);
if ($tokenHash === null) {
    chnJsonError('INVALID_TOKEN', 'This password reset link is invalid, expired, or has already been used.', 400);
}

if (!chnIsValidPassword($newPassword)) {
    chnJsonError('INVALID_PASSWORD', 'Password must be at least 8 characters with a letter and a number.', 422);
}

if ($newPassword !== $passwordConfirm) {
    chnJsonError('PASSWORD_MISMATCH', 'Passwords must match.', 422);
}

$passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);

try {
    $pdo = chnGetPdo();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'SELECT user_id, email, name, surname
         FROM `user`
         WHERE verify_token = :token_hash
           AND verify = 1
           AND is_banned = 0
         LIMIT 1
         FOR UPDATE'
    );
    $stmt->execute([':token_hash' => $tokenHash]);
    $user = $stmt->fetch();

    if ($user === false) {
        $pdo->rollBack();
        chnJsonError('INVALID_TOKEN', 'This password reset link is invalid or has already been used.', 400);
    }

    $upd = $pdo->prepare(
        'UPDATE `user`
         SET password = :password,
             verify_token = NULL,
             failed_attempts = 0,
             locked_until = NULL
         WHERE user_id = :user_id AND verify = 1'
    );
    $upd->execute([
        ':password' => $passwordHash,
        ':user_id' => (int) $user['user_id'],
    ]);

    chnClearUserTwoFactorChallenges($pdo, (int) $user['user_id']);
    chnCreateNotification($pdo, (int) $user['user_id'], 'Your CHN password was changed.');
    $pdo->commit();
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    chnLogError('Reset password error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to reset password.', 500);
}

chnSendNotificationEmail(
    $user,
    'Your CHN password was changed',
    'The password for your CHN account was changed. If you did not make this change, contact CHN support.',
    'login.php',
    'Log in to CHN'
);

chnJsonSuccess([], 'Password reset successfully.', 200);
