<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/twofa.php';

chnStartSession();
chnRequireJsonPost();

$pending = $_SESSION['pending_2fa'] ?? null;
if (!is_array($pending)) {
    chnJsonError('TWOFA_SESSION_EXPIRED', 'Your verification session has expired. Please log in again.', 401);
}

$pendingUserId = (int) ($pending['user_id'] ?? 0);
$rawToken = is_string($pending['token'] ?? null) ? $pending['token'] : '';
if ($pendingUserId <= 0 || preg_match('/^[a-f0-9]{64}$/', $rawToken) !== 1) {
    unset($_SESSION['pending_2fa']);
    chnJsonError('TWOFA_SESSION_EXPIRED', 'Your verification session has expired. Please log in again.', 401);
}

$twofaConfig = chnTwoFactorConfig();
$now = time();
$tokenHash = hash('sha256', $rawToken);

$recipient = null;
$newCode = '';
$challengeId = 0;
$previousState = null;
$resendsRemaining = 0;

try {
    $pdo = chnGetPdo();
    $pdo->beginTransaction();

    $userStmt = $pdo->prepare(
        'SELECT user_id, email, name, surname, verify, is_banned, two_factor_enabled, locked_until
         FROM `user`
         WHERE user_id = :user_id
         LIMIT 1
         FOR UPDATE'
    );
    $userStmt->execute([':user_id' => $pendingUserId]);
    $userRow = $userStmt->fetch();

    if (
        $userRow === false
        || (int) $userRow['verify'] !== 1
        || (int) $userRow['is_banned'] === 1
        || (int) $userRow['two_factor_enabled'] !== 1
        || ($userRow['locked_until'] !== null && strtotime((string) $userRow['locked_until']) > $now)
    ) {
        chnClearUserTwoFactorChallenges($pdo, $pendingUserId, 'login');
        $pdo->commit();
        unset($_SESSION['pending_2fa']);
        chnJsonError('TWOFA_SESSION_EXPIRED', 'Your verification session is no longer valid. Please log in again.', 401);
    }

    $challengeStmt = $pdo->prepare(
        'SELECT challenge_id, code_hash, attempts, resend_count, last_sent_at, expires_at
         FROM `user_2fa_challenge`
         WHERE challenge_token_hash = :token_hash
           AND user_id = :user_id
           AND purpose = :purpose
         LIMIT 1
         FOR UPDATE'
    );
    $challengeStmt->execute([
        ':token_hash' => $tokenHash,
        ':user_id' => $pendingUserId,
        ':purpose' => 'login',
    ]);
    $challenge = $challengeStmt->fetch();

    if ($challenge === false) {
        $pdo->commit();
        unset($_SESSION['pending_2fa']);
        chnJsonError('TWOFA_SESSION_EXPIRED', 'Your verification session has expired. Please log in again.', 401);
    }

    $expiresAt = strtotime((string) $challenge['expires_at']);
    if ($expiresAt === false || $expiresAt <= $now) {
        $delStmt = $pdo->prepare('DELETE FROM `user_2fa_challenge` WHERE challenge_id = :id');
        $delStmt->execute([':id' => (int) $challenge['challenge_id']]);
        $pdo->commit();
        unset($_SESSION['pending_2fa']);
        chnJsonError('CODE_EXPIRED', 'This verification session has expired. Please log in again.', 400);
    }

    $resendCount = (int) $challenge['resend_count'];
    if ($resendCount >= $twofaConfig['max_resends']) {
        $pdo->commit();
        chnJsonError(
            'RESEND_LIMIT_REACHED',
            'Maximum code resend limit reached. Please go back and log in again.',
            429
        );
    }

    $lastSentTs = strtotime((string) $challenge['last_sent_at']);
    if ($lastSentTs !== false) {
        $retryAfter = ($lastSentTs + $twofaConfig['resend_cooldown']) - $now;
        if ($retryAfter > 0) {
            $pdo->commit();
            chnJsonError(
                'RESEND_COOLDOWN',
                "Please wait {$retryAfter} seconds before requesting a new code.",
                429,
                ['retry_after' => $retryAfter]
            );
        }
    }

    $challengeId = (int) $challenge['challenge_id'];
    $previousState = [
        'code_hash' => (string) $challenge['code_hash'],
        'resend_count' => $resendCount,
        'last_sent_at' => (string) $challenge['last_sent_at'],
        'expires_at' => (string) $challenge['expires_at'],
    ];

    $newCode = chnGenerateTwoFactorCode();
    $newCodeHash = chnHashTwoFactorCode($pendingUserId, 'login', $tokenHash, $newCode);
    $newResendCount = $resendCount + 1;
    $resendsRemaining = max(0, $twofaConfig['max_resends'] - $newResendCount);

    // Rotate code and extend expiry WITHOUT resetting failed attempt count.
    $updStmt = $pdo->prepare(
        'UPDATE `user_2fa_challenge`
         SET code_hash = :code_hash,
             resend_count = :resend_count,
             last_sent_at = :last_sent_at,
             expires_at = :expires_at
         WHERE challenge_id = :id'
    );
    $updStmt->execute([
        ':code_hash' => $newCodeHash,
        ':resend_count' => $newResendCount,
        ':last_sent_at' => date('Y-m-d H:i:s', $now),
        ':expires_at' => date('Y-m-d H:i:s', $now + $twofaConfig['ttl']),
        ':id' => $challengeId,
    ]);

    $pdo->commit();
    $recipient = $userRow;
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    chnLogError('2FA resend error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to resend verification code.', 500);
}

$sent = chnSendTwoFactorCodeEmail($recipient, $newCode, 'login', $twofaConfig['ttl']);
if (!$sent) {
    // Restore previous challenge state so an already-delivered code stays usable and resend quota is not burned.
    if ($previousState !== null && $challengeId > 0) {
        try {
            $restore = $pdo->prepare(
                'UPDATE `user_2fa_challenge`
                 SET code_hash = :code_hash,
                     resend_count = :resend_count,
                     last_sent_at = :last_sent_at,
                     expires_at = :expires_at
                 WHERE challenge_id = :id'
            );
            $restore->execute([
                ':code_hash' => $previousState['code_hash'],
                ':resend_count' => $previousState['resend_count'],
                ':last_sent_at' => $previousState['last_sent_at'],
                ':expires_at' => $previousState['expires_at'],
                ':id' => $challengeId,
            ]);
        } catch (Throwable $e) {
            chnLogError('2FA resend rollback error: ' . $e->getMessage());
        }
    }
    chnJsonError(
        'TWOFA_EMAIL_FAILED',
        'Unable to send a new verification code right now. Please try again later.',
        503
    );
}

$_SESSION['pending_2fa']['created_at'] = $now;

chnJsonSuccess(
    [
        'masked_email' => chnMaskEmail((string) $recipient['email']),
        'expires_in' => $twofaConfig['ttl'],
        'resend_cooldown' => $twofaConfig['resend_cooldown'],
        'resends_remaining' => $resendsRemaining,
    ],
    'A new verification code has been sent to your email.',
    200
);
