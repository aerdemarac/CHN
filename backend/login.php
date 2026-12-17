<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/twofa.php';

chnStartSession();
$input = chnRequireJsonPost();

$email = strtolower(chnInputString($input, 'email'));
$password = is_string($input['password'] ?? null) ? $input['password'] : '';

if (!chnIsValidEmail($email) || $password === '') {
    chnJsonError('INVALID_INPUT', 'Email and password are required.', 422);
}

loadChnEnv();
$maxAttempts = (int) (getenv('LOGIN_MAX_ATTEMPTS') ?: 5);
$lockoutSeconds = (int) (getenv('LOGIN_LOCKOUT_TIME') ?: 900);
$now = time();

$requiresTwoFactor = false;
$twofaCode = '';

try {
    $pdo = chnGetPdo();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'SELECT user_id, email, password, role, name, surname, verify, is_banned,
                two_factor_enabled, failed_attempts, locked_until
         FROM `user`
         WHERE email = :email
         LIMIT 1
         FOR UPDATE'
    );
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if ($user === false) {
        $pdo->commit();
        chnJsonError('INVALID_CREDENTIALS', 'Incorrect email or password.', 401);
    }

    if ($user['locked_until'] !== null && strtotime((string) $user['locked_until']) > $now) {
        $pdo->commit();
        chnJsonError('ACCOUNT_LOCKED', 'Too many failed login attempts. Please try again in 15 minutes.', 429);
    }

    if (!password_verify($password, (string) $user['password'])) {
        $attempts = (int) $user['failed_attempts'] + 1;
        $isNowLocked = $attempts >= $maxAttempts;
        $lockedUntil = $isNowLocked
            ? date('Y-m-d H:i:s', $now + $lockoutSeconds)
            : null;

        $failStmt = $pdo->prepare(
            'UPDATE `user`
             SET failed_attempts = :failed_attempts, locked_until = :locked_until
             WHERE user_id = :user_id'
        );
        $failStmt->execute([
            ':failed_attempts' => $attempts,
            ':locked_until' => $lockedUntil,
            ':user_id' => (int) $user['user_id'],
        ]);

        $pdo->commit();
        if ($isNowLocked) {
            chnJsonError('ACCOUNT_LOCKED', 'Too many failed login attempts. Please try again in 15 minutes.', 429);
        }
        chnJsonError('INVALID_CREDENTIALS', 'Incorrect email or password.', 401);
    }

    if ((int) $user['is_banned'] === 1) {
        $pdo->commit();
        chnJsonError('ACCOUNT_BANNED', 'This account has been suspended by an administrator. Check your inbox to see the reason.', 403);
    }

    if ((int) $user['verify'] !== 1) {
        $pdo->commit();
        chnJsonError('ACCOUNT_NOT_VERIFIED', 'This account is not verified.', 403);
    }

    $userId = (int) $user['user_id'];
    if ((int) $user['two_factor_enabled'] === 1) {
        $requiresTwoFactor = true;

        $recentStmt = $pdo->prepare(
            'SELECT last_sent_at FROM `user_2fa_code` WHERE user_id = :user_id AND purpose = :purpose LIMIT 1 FOR UPDATE'
        );
        $recentStmt->execute([
            ':user_id' => $userId,
            ':purpose' => 'login',
        ]);
        $recent = $recentStmt->fetch();
        if ($recent !== false) {
            $lastSentTs = strtotime((string) $recent['last_sent_at']);
            if ($lastSentTs !== false) {
                $retryAfter = ($lastSentTs + CHN_2FA_RESEND_COOLDOWN) - $now;
                if ($retryAfter > 0) {
                    $pdo->commit();
                    chnJsonError(
                        'TWOFA_RATE_LIMITED',
                        "A verification code was recently sent. Please wait {$retryAfter} seconds before trying again.",
                        429,
                        ['retry_after' => $retryAfter]
                    );
                }
            }
        }

        $twofaCode = chnGenerateTwoFactorCode();
        chnStoreTwoFactorCode($pdo, $userId, 'login', $twofaCode, $now);

        // Keep failed_attempts intact until Step 2 succeeds.
        $pdo->commit();
    } else {
        $resetStmt = $pdo->prepare(
            'UPDATE `user` SET failed_attempts = 0, locked_until = NULL WHERE user_id = :user_id'
        );
        $resetStmt->execute([':user_id' => $userId]);

        $pdo->commit();
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    chnLogError('Login error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to process login.', 500);
}

if ($requiresTwoFactor) {
    if (!chnSendTwoFactorCodeEmail($user, $twofaCode, 'login')) {
        try {
            chnClearTwoFactorCode($pdo, (int) $user['user_id'], 'login');
        } catch (Throwable $e) {
            chnLogError('2FA failed-send cleanup error: ' . $e->getMessage());
        }
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
        chnJsonError(
            'TWOFA_EMAIL_FAILED',
            'Unable to send verification code right now. Please try again later.',
            503
        );
    }

    // Pre-auth isolation: NEVER set user_id or role until the 6-digit code is verified.
    unset($_SESSION['user_id'], $_SESSION['role'], $_SESSION['name'], $_SESSION['surname'], $_SESSION['last_activity']);
    session_regenerate_id(true);
    $_SESSION['pending_2fa_user_id'] = (int) $user['user_id'];
    $_SESSION['pending_2fa_at'] = $now;

    chnJsonSuccess(
        [
            'two_factor_required' => true,
            'masked_email' => chnMaskEmail((string) $user['email']),
            'expires_in' => CHN_2FA_CODE_TTL,
            'resend_cooldown' => CHN_2FA_RESEND_COOLDOWN,
            'resends_remaining' => CHN_2FA_MAX_RESENDS,
        ],
        'Verification code sent to your email.',
        200
    );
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
