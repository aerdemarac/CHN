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
$lastSent = (int) ($_SESSION['resend_verify_last'][$email] ?? 0);
if ($lastSent > 0 && ($now - $lastSent) < 60) {
    session_write_close();
    chnJsonSuccess(
        [],
        'If an unverified account exists for this email, a new verification link has been sent.',
        200
    );
}

$_SESSION['resend_verify_last'][$email] = $now;
session_write_close();

$recipient = null;
$verifyToken = null;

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

    if ($user !== false && (int) $user['verify'] === 0 && (int) $user['is_banned'] === 0) {
        $verifyToken = bin2hex(random_bytes(32));
        $upd = $pdo->prepare(
            'UPDATE `user`
             SET verify_token = :verify_token
             WHERE user_id = :user_id AND verify = 0'
        );
        $upd->execute([
            ':verify_token' => $verifyToken,
            ':user_id' => (int) $user['user_id'],
        ]);
        $recipient = $user;
    }

    $pdo->commit();
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    chnLogError('Resend verification error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to resend verification email.', 500);
}

if ($recipient !== null && $verifyToken !== null) {
    chnSendNotificationEmail(
        $recipient,
        'Verify your CHN account',
        'Thanks for registering. Confirm your email address to activate your CHN account and sign in.',
        'verify-acc.php?' . http_build_query(['token' => $verifyToken]),
        'Verify my email',
        "If you didn't create a CHN account, you can ignore this email. Keep your verification link private."
    );
}

chnJsonSuccess(
    [],
    'If an unverified account exists for this email, a new verification link has been sent.',
    200
);
