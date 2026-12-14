<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/twofa.php';

$sessionUser = requireRole(['patient', 'doctor', 'healthcare_staff', 'admin'], true);
$input = chnRequireJsonPost();

$currentPassword = is_string($input['current_password'] ?? null) ? $input['current_password'] : '';
$newPassword = is_string($input['new_password'] ?? null) ? $input['new_password'] : '';
$passwordConfirm = is_string($input['password_confirm'] ?? null) ? $input['password_confirm'] : '';

if ($currentPassword === '') {
    chnJsonError(
        'CURRENT_PASSWORD_REQUIRED',
        'Please enter your current password.',
        422
    );
}

if (!chnIsValidPassword($newPassword)) {
    chnJsonError(
        'INVALID_PASSWORD',
        'Password must be at least 8 characters and include both a letter and a number.',
        422
    );
}

if ($newPassword !== $passwordConfirm) {
    chnJsonError('PASSWORD_MISMATCH', 'Passwords must match.', 422);
}

$passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);

try {
    $pdo = chnGetPdo();
    $pdo->beginTransaction();

    $accountStmt = $pdo->prepare('SELECT email, name, surname, password FROM `user` WHERE user_id = :user_id FOR UPDATE');
    $accountStmt->execute([':user_id' => $sessionUser['user_id']]);
    $account = $accountStmt->fetch();
    if ($account === false) {
        $pdo->rollBack();
        chnJsonError('UNAUTHORIZED', 'Authentication is required.', 401);
    }

    if (!password_verify($currentPassword, (string) $account['password'])) {
        $pdo->rollBack();
        chnJsonError('INVALID_CURRENT_PASSWORD', 'Current password is incorrect.', 403);
    }

    if (password_verify($newPassword, (string) $account['password'])) {
        $pdo->rollBack();
        chnJsonError('PASSWORD_UNCHANGED', 'New password must be different from your current password.', 422);
    }

    $stmt = $pdo->prepare('UPDATE `user` SET password = :password WHERE user_id = :user_id');
    $stmt->execute([
        ':password' => $passwordHash,
        ':user_id' => $sessionUser['user_id'],
    ]);
    chnClearUserTwoFactorChallenges($pdo, $sessionUser['user_id']);
    chnCreateNotification($pdo, $sessionUser['user_id'], 'Your CHN password was changed.');
    $pdo->commit();
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    chnLogError('Password change error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to update password.', 500);
}

unset($_SESSION['twofa_enable_token']);
session_regenerate_id(true);

chnSendNotificationEmail(
    $account,
    'Your CHN password was changed',
    'The password for your CHN account was changed. If you did not make this change, contact CHN support.'
);

chnJsonSuccess([], 'Password updated.', 200);
