<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/mailer.php';

chnStartSession();
$input = chnRequireJsonPost();

$email = strtolower(chnInputString($input, 'email'));
if (!chnIsValidEmail($email)) {
    chnJsonError('INVALID_INPUT', 'Please enter a valid email address.', 422);
}

$now = time();
$lastSent = (int) ($_SESSION['password_reset_last'][$email] ?? 0);
if ($lastSent > 0 && ($now - $lastSent) < 60) {
    session_write_close();
    chnJsonSuccess(
        [],
        'If an eligible account exists for this email, a one-time password reset link has been sent.',
        200
    );
}

$_SESSION['password_reset_last'][$email] = $now;
session_write_close();

$recipient = null;
$rawToken = null;

try {
    $pdo = chnGetPdo();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'SELECT user_id, email, name, surname, verify, is_banned
         FROM `user`
         WHERE email = :email
         LIMIT 1
         FOR UPDATE'
    );
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if ($user !== false && (int) $user['verify'] === 1 && (int) $user['is_banned'] === 0) {
        $tokenPair = chnCreatePasswordResetToken(1800);
        $rawToken = $tokenPair['url_token'];

        $upd = $pdo->prepare(
            'UPDATE `user`
             SET verify_token = :reset_token
             WHERE user_id = :user_id AND verify = 1'
        );
        $upd->execute([
            ':reset_token' => $tokenPair['db_hash'],
            ':user_id' => (int) $user['user_id'],
        ]);
        $recipient = $user;
    }

    $pdo->commit();
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    chnLogError('Request password reset error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to process password reset request.', 500);
}

if ($recipient !== null && $rawToken !== null) {
    chnSendNotificationEmail(
        $recipient,
        'Reset your CHN password',
        'We received a request to reset your CHN password. Click the button below to set a new password. This link can be used once and expires in 30 minutes.',
        'reset-password.php?' . http_build_query(['token' => $rawToken]),
        'Reset my password',
        "If you didn't request a password reset, you can safely ignore this email. Your password will remain unchanged."
    );
}

chnJsonSuccess(
    [],
    'If an eligible account exists for this email, a one-time password reset link has been sent.',
    200
);
