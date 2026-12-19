<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/twofa.php';

chnStartSession();
$input = chnRequireJsonPost();

$action = chnInputString($input, 'action');
if ($action === '') {
    $action = 'verify';
}

if (!in_array($action, ['verify', 'resend', 'cancel'], true)) {
    chnJsonError('INVALID_ACTION', 'Unsupported action.', 400);
}

$pendingUserId = (int) ($_SESSION['pending_2fa_user_id'] ?? 0);

// ---------------------------------------------------------------------------
// CANCEL: clear pending login 2FA state
// ---------------------------------------------------------------------------
if ($action === 'cancel') {
    unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
    if ($pendingUserId > 0) {
        try {
            chnClearTwoFactorCode(chnGetPdo(), $pendingUserId, 'login');
        } catch (Throwable $e) {
            chnLogError('Cancel 2FA error: ' . $e->getMessage());
        }
    }
    chnJsonSuccess([], 'Two-factor verification cancelled.', 200);
}

if ($pendingUserId <= 0) {
    chnJsonError('TWOFA_SESSION_EXPIRED', 'Your verification session has expired. Please log in again.', 401);
}

$now = time();

// ---------------------------------------------------------------------------
// RESEND: generate & email a fresh 6-digit login code (respecting cooldown/cap)
// ---------------------------------------------------------------------------
if ($action === 'resend') {
    $recipient = null;
    $newCode = '';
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
            chnClearTwoFactorCode($pdo, $pendingUserId, 'login');
            $pdo->commit();
            unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
            chnJsonError('TWOFA_SESSION_EXPIRED', 'Your verification session is no longer valid. Please log in again.', 401);
        }

        $codeStmt = $pdo->prepare(
            'SELECT attempts, resend_count, last_sent_at, expires_at
             FROM `user_2fa_code`
             WHERE user_id = :user_id AND purpose = :purpose
             LIMIT 1
             FOR UPDATE'
        );
        $codeStmt->execute([
            ':user_id' => $pendingUserId,
            ':purpose' => 'login',
        ]);
        $row = $codeStmt->fetch();

        if ($row === false) {
            $pdo->commit();
            unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
            chnJsonError('TWOFA_SESSION_EXPIRED', 'Your verification session has expired. Please log in again.', 401);
        }

        $expiresAt = strtotime((string) $row['expires_at']);
        if ($expiresAt === false || $expiresAt <= $now) {
            chnClearTwoFactorCode($pdo, $pendingUserId, 'login');
            $pdo->commit();
            unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
            chnJsonError('CODE_EXPIRED', 'This verification session has expired. Please log in again.', 400);
        }

        $resendCount = (int) $row['resend_count'];
        if ($resendCount >= CHN_2FA_MAX_RESENDS) {
            $pdo->commit();
            chnJsonError('RESEND_LIMIT_REACHED', 'Maximum code resend limit reached. Please go back and log in again.', 429);
        }

        $lastSentTs = strtotime((string) $row['last_sent_at']);
        if ($lastSentTs !== false) {
            $retryAfter = ($lastSentTs + CHN_2FA_RESEND_COOLDOWN) - $now;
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

        $newCode = chnGenerateTwoFactorCode();
        $newResendCount = $resendCount + 1;
        $resendsRemaining = max(0, CHN_2FA_MAX_RESENDS - $newResendCount);

        // Preserve existing wrong-attempt count across resends.
        chnStoreTwoFactorCode($pdo, $pendingUserId, 'login', $newCode, $now, $newResendCount, (int) $row['attempts']);

        $pdo->commit();
        $recipient = $userRow;
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        chnLogError('2FA resend error: ' . $e->getMessage());
        chnJsonError('SERVER_ERROR', 'Unable to resend verification code.', 500);
    }

    if (!chnSendTwoFactorCodeEmail($recipient, $newCode, 'login')) {
        chnJsonError(
            'TWOFA_EMAIL_FAILED',
            'Unable to send a new verification code right now. Please try again later.',
            503
        );
    }

    $_SESSION['pending_2fa_at'] = $now;

    chnJsonSuccess(
        [
            'masked_email' => chnMaskEmail((string) $recipient['email']),
            'expires_in' => CHN_2FA_CODE_TTL,
            'resend_cooldown' => CHN_2FA_RESEND_COOLDOWN,
            'resends_remaining' => $resendsRemaining,
        ],
        'A new verification code has been sent to your email.',
        200
    );
}

// ---------------------------------------------------------------------------
// VERIFY: validate 6-digit OTP and promote to full authenticated session
// ---------------------------------------------------------------------------
$code = chnInputString($input, 'code');
if (!chnIsValidTwoFactorCode($code)) {
    chnJsonError('INVALID_CODE_FORMAT', 'Please enter a valid 6-digit verification code.', 422);
}

loadChnEnv();
$maxLoginAttempts = (int) (getenv('LOGIN_MAX_ATTEMPTS') ?: 5);
$lockoutSeconds = (int) (getenv('LOGIN_LOCKOUT_TIME') ?: 900);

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
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
        chnJsonError('TWOFA_SESSION_EXPIRED', 'Your verification session has expired. Please log in again.', 401);
    }

    if ((int) $userRow['is_banned'] === 1) {
        chnClearTwoFactorCode($pdo, $pendingUserId, 'login');
        $pdo->commit();
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
        chnJsonError('ACCOUNT_BANNED', 'This account has been suspended by an administrator. Check your inbox to see the reason.', 403);
    }

    if ((int) $userRow['verify'] !== 1) {
        chnClearTwoFactorCode($pdo, $pendingUserId, 'login');
        $pdo->commit();
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
        chnJsonError('ACCOUNT_NOT_VERIFIED', 'This account is not verified.', 403);
    }

    if ($userRow['locked_until'] !== null && strtotime((string) $userRow['locked_until']) > $now) {
        chnClearTwoFactorCode($pdo, $pendingUserId, 'login');
        $pdo->commit();
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
        chnJsonError('ACCOUNT_LOCKED', 'Too many failed login attempts. Please try again in 15 minutes.', 429);
    }

    if ((int) $userRow['two_factor_enabled'] !== 1) {
        chnClearTwoFactorCode($pdo, $pendingUserId, 'login');
        $pdo->commit();
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
        chnJsonError('TWOFA_SESSION_EXPIRED', 'Two-factor authentication is no longer enabled. Please log in again.', 401);
    }

    $codeStmt = $pdo->prepare(
        'SELECT code_hash, attempts, expires_at
         FROM `user_2fa_code`
         WHERE user_id = :user_id AND purpose = :purpose
         LIMIT 1
         FOR UPDATE'
    );
    $codeStmt->execute([
        ':user_id' => $pendingUserId,
        ':purpose' => 'login',
    ]);
    $row = $codeStmt->fetch();

    if ($row === false) {
        $pdo->commit();
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
        chnJsonError('TWOFA_SESSION_EXPIRED', 'Your verification session has expired. Please log in again.', 401);
    }

    $expiresAt = strtotime((string) $row['expires_at']);
    if ($expiresAt === false || $expiresAt <= $now) {
        chnClearTwoFactorCode($pdo, $pendingUserId, 'login');
        $pdo->commit();
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
        chnJsonError('CODE_EXPIRED', 'This verification code has expired. Please log in again to get a new code.', 400);
    }

    if (!password_verify($code, (string) $row['code_hash'])) {
        $attempts = (int) $row['attempts'] + 1;
        $remaining = max(0, CHN_2FA_MAX_ATTEMPTS - $attempts);

        if ($attempts >= CHN_2FA_MAX_ATTEMPTS) {
            chnClearTwoFactorCode($pdo, $pendingUserId, 'login');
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
            unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
            chnJsonError('ACCOUNT_LOCKED', 'Too many failed verification attempts. Please try again in 15 minutes.', 429);
        }

        $updAttempt = $pdo->prepare('UPDATE `user_2fa_code` SET attempts = :attempts WHERE user_id = :user_id');
        $updAttempt->execute([
            ':attempts' => $attempts,
            ':user_id' => $pendingUserId,
        ]);
        $pdo->commit();
        chnJsonError(
            'INVALID_CODE',
            'Incorrect verification code. Please check your email and try again.',
            401,
            ['attempts_remaining' => $remaining]
        );
    }

    // Valid code: hard-delete row and reset failed_attempts.
    chnClearTwoFactorCode($pdo, $pendingUserId, 'login');
    $resetStmt = $pdo->prepare('UPDATE `user` SET failed_attempts = 0, locked_until = NULL WHERE user_id = :user_id');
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

unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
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
