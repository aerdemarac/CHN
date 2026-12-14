<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/twofa.php';

chnStartSession();
$input = chnRequireJsonPost();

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

$code = chnInputString($input, 'code');
if (!chnIsValidTwoFactorCodeFormat($code)) {
    chnJsonError('INVALID_CODE_FORMAT', 'Please enter a valid 6-digit verification code.', 422);
}

loadChnEnv();
$maxLoginAttempts = (int) (getenv('LOGIN_MAX_ATTEMPTS') ?: 5);
$lockoutSeconds = (int) (getenv('LOGIN_LOCKOUT_TIME') ?: 900);
$twofaConfig = chnTwoFactorConfig();
$now = time();
$tokenHash = hash('sha256', $rawToken);

$user = null;

try {
    $pdo = chnGetPdo();
    $pdo->beginTransaction();

    $userStmt = $pdo->prepare(
        'SELECT user_id, email, role, name, surname, verify, is_banned,
                two_factor_enabled, failed_attempts, locked_until
         FROM `user`
         WHERE user_id = :user_id
         LIMIT 1
         FOR UPDATE'
    );
    $userStmt->execute([':user_id' => $pendingUserId]);
    $userRow = $userStmt->fetch();

    if ($userRow === false) {
        $pdo->commit();
        unset($_SESSION['pending_2fa']);
        chnJsonError('TWOFA_SESSION_EXPIRED', 'Your verification session has expired. Please log in again.', 401);
    }

    if ((int) $userRow['is_banned'] === 1) {
        chnClearUserTwoFactorChallenges($pdo, $pendingUserId, 'login');
        $pdo->commit();
        unset($_SESSION['pending_2fa']);
        chnJsonError(
            'ACCOUNT_BANNED',
            'This account has been suspended by an administrator. Check your inbox to see the reason.',
            403
        );
    }

    if ((int) $userRow['verify'] !== 1) {
        chnClearUserTwoFactorChallenges($pdo, $pendingUserId, 'login');
        $pdo->commit();
        unset($_SESSION['pending_2fa']);
        chnJsonError('ACCOUNT_NOT_VERIFIED', 'This account is not verified.', 403);
    }

    if ($userRow['locked_until'] !== null && strtotime((string) $userRow['locked_until']) > $now) {
        chnClearUserTwoFactorChallenges($pdo, $pendingUserId, 'login');
        $pdo->commit();
        unset($_SESSION['pending_2fa']);
        chnJsonError('ACCOUNT_LOCKED', 'Too many failed login attempts. Please try again in 15 minutes.', 429);
    }

    if ((int) $userRow['two_factor_enabled'] !== 1) {
        chnClearUserTwoFactorChallenges($pdo, $pendingUserId, 'login');
        $pdo->commit();
        unset($_SESSION['pending_2fa']);
        chnJsonError('TWOFA_SESSION_EXPIRED', 'Two-factor authentication is no longer enabled. Please log in again.', 401);
    }

    $challengeStmt = $pdo->prepare(
        'SELECT challenge_id, code_hash, attempts, expires_at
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
        chnJsonError('CODE_EXPIRED', 'This verification code has expired. Please log in again to get a new code.', 400);
    }

    $expectedHash = chnHashTwoFactorCode($pendingUserId, 'login', $tokenHash, $code);
    if (!hash_equals((string) $challenge['code_hash'], $expectedHash)) {
        $attempts = (int) $challenge['attempts'] + 1;
        $remaining = max(0, $twofaConfig['max_attempts'] - $attempts);

        if ($attempts >= $twofaConfig['max_attempts']) {
            $delStmt = $pdo->prepare('DELETE FROM `user_2fa_challenge` WHERE challenge_id = :id');
            $delStmt->execute([':id' => (int) $challenge['challenge_id']]);

            $lockStmt = $pdo->prepare(
                'UPDATE `user`
                 SET failed_attempts = :failed_attempts, locked_until = :locked_until
                 WHERE user_id = :user_id'
            );
            $lockStmt->execute([
                ':failed_attempts' => max($maxLoginAttempts, (int) $userRow['failed_attempts'] + 1),
                ':locked_until' => date('Y-m-d H:i:s', $now + $lockoutSeconds),
                ':user_id' => $pendingUserId,
            ]);

            $pdo->commit();
            unset($_SESSION['pending_2fa']);
            chnJsonError(
                'ACCOUNT_LOCKED',
                'Too many failed verification attempts. Please try again in 15 minutes.',
                429
            );
        }

        $updAttempt = $pdo->prepare(
            'UPDATE `user_2fa_challenge` SET attempts = :attempts WHERE challenge_id = :id'
        );
        $updAttempt->execute([
            ':attempts' => $attempts,
            ':id' => (int) $challenge['challenge_id'],
        ]);

        $pdo->commit();
        chnJsonError(
            'INVALID_CODE',
            'Incorrect verification code. Please check your email and try again.',
            401,
            ['attempts_remaining' => $remaining]
        );
    }

    // Valid OTP: hard-delete challenge and reset failed_attempts atomically.
    chnClearUserTwoFactorChallenges($pdo, $pendingUserId, 'login');

    $resetStmt = $pdo->prepare(
        'UPDATE `user` SET failed_attempts = 0, locked_until = NULL WHERE user_id = :user_id'
    );
    $resetStmt->execute([':user_id' => $pendingUserId]);

    $pdo->commit();
    $user = $userRow;
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    chnLogError('2FA verification error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to verify code right now.', 500);
}

// Promote pre-auth session to a fully authenticated session with fresh session ID.
unset($_SESSION['pending_2fa']);
session_regenerate_id(true);
$_SESSION['user_id'] = (int) $user['user_id'];
$_SESSION['role'] = (string) $user['role'];
$_SESSION['name'] = (string) $user['name'];
$_SESSION['surname'] = (string) $user['surname'];
$_SESSION['last_activity'] = time();
$langCookie = $_COOKIE['chn_lang'] ?? '';
if (is_string($langCookie) && in_array($langCookie, ['en', 'tr', 'ru'], true)) {
    $_SESSION['lang'] = $langCookie;
}
chnSetLastAccountCookie((int) $user['user_id']);

chnJsonSuccess(
    ['redirect' => chnDashboardUrlForRole((string) $user['role'])],
    'Logged in.',
    200
);
