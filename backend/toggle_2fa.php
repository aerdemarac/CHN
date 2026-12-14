<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/twofa.php';
require_once dirname(__DIR__) . '/include/i18n.php';

$sessionUser = requireRole(['patient', 'doctor', 'healthcare_staff', 'admin'], true);
$input = chnRequireJsonPost();

$userId = $sessionUser['user_id'];
$action = chnInputString($input, 'action');
$now = time();

if (!in_array($action, ['start_enable', 'resend_enable', 'confirm_enable', 'cancel_enable', 'disable'], true)) {
    chnJsonError('INVALID_ACTION', 'Unsupported two-factor authentication action.', 400);
}

// ---------------------------------------------------------------------------
// 1. START ENABLE: verify current password, store hashed OTP, email code
// ---------------------------------------------------------------------------
if ($action === 'start_enable') {
    $currentPassword = is_string($input['current_password'] ?? null) ? $input['current_password'] : '';
    if ($currentPassword === '') {
        chnJsonError('CURRENT_PASSWORD_REQUIRED', 'Please enter your current password.', 422);
    }

    $account = null;
    $otpCode = '';

    try {
        $pdo = chnGetPdo();
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT user_id, email, name, surname, password, two_factor_enabled
             FROM `user`
             WHERE user_id = :user_id
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute([':user_id' => $userId]);
        $account = $stmt->fetch();

        if ($account === false) {
            $pdo->rollBack();
            chnJsonError('UNAUTHORIZED', 'Authentication is required.', 401);
        }

        if ((int) $account['two_factor_enabled'] === 1) {
            $pdo->rollBack();
            chnJsonError('ALREADY_ENABLED', 'Two-factor authentication is already enabled.', 409);
        }

        if (!password_verify($currentPassword, (string) $account['password'])) {
            $pdo->rollBack();
            chnJsonError('INVALID_CURRENT_PASSWORD', 'Current password is incorrect.', 403);
        }

        $recentStmt = $pdo->prepare(
            'SELECT last_sent_at FROM `user_2fa_code` WHERE user_id = :user_id AND purpose = :purpose LIMIT 1 FOR UPDATE'
        );
        $recentStmt->execute([
            ':user_id' => $userId,
            ':purpose' => 'enable',
        ]);
        $recent = $recentStmt->fetch();
        if ($recent !== false) {
            $lastSentTs = strtotime((string) $recent['last_sent_at']);
            if ($lastSentTs !== false) {
                $retryAfter = ($lastSentTs + CHN_2FA_RESEND_COOLDOWN) - $now;
                if ($retryAfter > 0) {
                    $pdo->rollBack();
                    chnJsonError(
                        'RESEND_COOLDOWN',
                        "Please wait {$retryAfter} seconds before requesting another verification code.",
                        429,
                        ['retry_after' => $retryAfter]
                    );
                }
            }
        }

        $otpCode = chnGenerateTwoFactorCode();
        chnStoreTwoFactorCode($pdo, $userId, 'enable', $otpCode, $now);

        $pdo->commit();
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        chnLogError('2FA start_enable error: ' . $e->getMessage());
        chnJsonError('SERVER_ERROR', 'Unable to start two-factor authentication setup.', 500);
    }

    if (!chnSendTwoFactorCodeEmail($account, $otpCode, 'enable')) {
        try {
            chnClearTwoFactorCode($pdo, $userId, 'enable');
        } catch (Throwable $e) {
            chnLogError('2FA start_enable cleanup error: ' . $e->getMessage());
        }
        chnJsonError(
            'TWOFA_EMAIL_FAILED',
            'Unable to send verification code right now. Two-factor authentication remains off.',
            503
        );
    }

    chnJsonSuccess(
        [
            'masked_email' => chnMaskEmail((string) $account['email']),
            'expires_in' => CHN_2FA_CODE_TTL,
            'resend_cooldown' => CHN_2FA_RESEND_COOLDOWN,
            'resends_remaining' => CHN_2FA_MAX_RESENDS,
        ],
        'Verification code sent to your email.',
        200
    );
}

// ---------------------------------------------------------------------------
// 2. RESEND ENABLE: rotate OTP for active Account Settings setup
// ---------------------------------------------------------------------------
if ($action === 'resend_enable') {
    $account = null;
    $newCode = '';
    $resendsRemaining = 0;

    try {
        $pdo = chnGetPdo();
        $pdo->beginTransaction();

        $userStmt = $pdo->prepare(
            'SELECT user_id, email, name, surname, two_factor_enabled
             FROM `user`
             WHERE user_id = :user_id
             LIMIT 1
             FOR UPDATE'
        );
        $userStmt->execute([':user_id' => $userId]);
        $account = $userStmt->fetch();

        if ($account === false || (int) $account['two_factor_enabled'] === 1) {
            chnClearTwoFactorCode($pdo, $userId, 'enable');
            $pdo->commit();
            chnJsonError('ALREADY_ENABLED', 'Two-factor authentication is already enabled.', 409);
        }

        $codeStmt = $pdo->prepare(
            'SELECT attempts, resend_count, last_sent_at, expires_at
             FROM `user_2fa_code`
             WHERE user_id = :user_id AND purpose = :purpose
             LIMIT 1
             FOR UPDATE'
        );
        $codeStmt->execute([
            ':user_id' => $userId,
            ':purpose' => 'enable',
        ]);
        $row = $codeStmt->fetch();

        if ($row === false) {
            $pdo->commit();
            chnJsonError('ENABLE_SESSION_EXPIRED', 'Setup session expired. Please start again.', 400);
        }

        $expiresAt = strtotime((string) $row['expires_at']);
        if ($expiresAt === false || $expiresAt <= $now) {
            chnClearTwoFactorCode($pdo, $userId, 'enable');
            $pdo->commit();
            chnJsonError('CODE_EXPIRED', 'Verification code expired. Please start again.', 400);
        }

        $resendCount = (int) $row['resend_count'];
        if ($resendCount >= CHN_2FA_MAX_RESENDS) {
            $pdo->commit();
            chnJsonError('RESEND_LIMIT_REACHED', 'Maximum resend limit reached. Please cancel and start again.', 429);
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

        chnStoreTwoFactorCode($pdo, $userId, 'enable', $newCode, $now, $newResendCount, (int) $row['attempts']);

        $pdo->commit();
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        chnLogError('2FA resend_enable error: ' . $e->getMessage());
        chnJsonError('SERVER_ERROR', 'Unable to resend verification code.', 500);
    }

    if (!chnSendTwoFactorCodeEmail($account, $newCode, 'enable')) {
        chnJsonError(
            'TWOFA_EMAIL_FAILED',
            'Unable to send a new verification code right now. Please try again later.',
            503
        );
    }

    chnJsonSuccess(
        [
            'masked_email' => chnMaskEmail((string) $account['email']),
            'expires_in' => CHN_2FA_CODE_TTL,
            'resend_cooldown' => CHN_2FA_RESEND_COOLDOWN,
            'resends_remaining' => $resendsRemaining,
        ],
        'A new verification code has been sent to your email.',
        200
    );
}

// ---------------------------------------------------------------------------
// 3. CONFIRM ENABLE: verify 6-digit OTP and activate two_factor_enabled = 1
// ---------------------------------------------------------------------------
if ($action === 'confirm_enable') {
    $code = chnInputString($input, 'code');
    if (!chnIsValidTwoFactorCode($code)) {
        chnJsonError('INVALID_CODE_FORMAT', 'Please enter a valid 6-digit verification code.', 422);
    }

    $account = null;
    $enabledAtSql = date('Y-m-d H:i:s', $now);

    try {
        $pdo = chnGetPdo();
        $pdo->beginTransaction();

        $userStmt = $pdo->prepare(
            'SELECT user_id, email, name, surname, two_factor_enabled
             FROM `user`
             WHERE user_id = :user_id
             LIMIT 1
             FOR UPDATE'
        );
        $userStmt->execute([':user_id' => $userId]);
        $account = $userStmt->fetch();

        if ($account === false) {
            $pdo->rollBack();
            chnJsonError('UNAUTHORIZED', 'Authentication is required.', 401);
        }

        if ((int) $account['two_factor_enabled'] === 1) {
            chnClearTwoFactorCode($pdo, $userId, 'enable');
            $pdo->commit();
            chnJsonError('ALREADY_ENABLED', 'Two-factor authentication is already enabled.', 409);
        }

        $codeStmt = $pdo->prepare(
            'SELECT code_hash, attempts, expires_at
             FROM `user_2fa_code`
             WHERE user_id = :user_id AND purpose = :purpose
             LIMIT 1
             FOR UPDATE'
        );
        $codeStmt->execute([
            ':user_id' => $userId,
            ':purpose' => 'enable',
        ]);
        $row = $codeStmt->fetch();

        if ($row === false) {
            $pdo->commit();
            chnJsonError('ENABLE_SESSION_EXPIRED', 'Setup session expired. Please start again.', 400);
        }

        $expiresAt = strtotime((string) $row['expires_at']);
        if ($expiresAt === false || $expiresAt <= $now) {
            chnClearTwoFactorCode($pdo, $userId, 'enable');
            $pdo->commit();
            chnJsonError('CODE_EXPIRED', 'This verification code has expired. Please start again.', 400);
        }

        if (!password_verify($code, (string) $row['code_hash'])) {
            $attempts = (int) $row['attempts'] + 1;
            $remaining = max(0, CHN_2FA_MAX_ATTEMPTS - $attempts);

            if ($attempts >= CHN_2FA_MAX_ATTEMPTS) {
                chnClearTwoFactorCode($pdo, $userId, 'enable');
                $pdo->commit();
                chnJsonError('TOO_MANY_ATTEMPTS', 'Too many incorrect verification codes. Please start the setup again.', 429);
            }

            $updAttempt = $pdo->prepare('UPDATE `user_2fa_code` SET attempts = :attempts WHERE user_id = :user_id');
            $updAttempt->execute([
                ':attempts' => $attempts,
                ':user_id' => $userId,
            ]);
            $pdo->commit();
            chnJsonError(
                'INVALID_CODE',
                'Incorrect verification code. Please check your email and try again.',
                401,
                ['attempts_remaining' => $remaining]
            );
        }

        $updUser = $pdo->prepare(
            'UPDATE `user`
             SET two_factor_enabled = 1, two_factor_enabled_at = :enabled_at
             WHERE user_id = :user_id'
        );
        $updUser->execute([
            ':enabled_at' => $enabledAtSql,
            ':user_id' => $userId,
        ]);

        chnClearTwoFactorCode($pdo, $userId, 'enable');
        chnCreateNotification($pdo, $userId, 'Two-factor authentication was enabled on your CHN account.');

        $pdo->commit();
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        chnLogError('2FA confirm_enable error: ' . $e->getMessage());
        chnJsonError('SERVER_ERROR', 'Unable to enable two-factor authentication.', 500);
    }

    session_regenerate_id(true);

    chnSendNotificationEmail(
        $account,
        'Two-factor authentication enabled on your CHN account',
        'Email two-factor authentication is now enabled for your CHN account. You will be asked for a 6-digit verification code sent to this email address each time you sign in.',
        'pages/account-settings.php',
        'Open Account Settings',
        'If you did not make this change, change your password immediately and contact CHN support.'
    );

    chnJsonSuccess(
        [
            'two_factor_enabled' => true,
            'enabled_at_formatted' => chnDate(new DateTimeImmutable($enabledAtSql), 'medium'),
        ],
        'Two-factor authentication enabled.',
        200
    );
}

// ---------------------------------------------------------------------------
// 4. CANCEL ENABLE: delete active setup code
// ---------------------------------------------------------------------------
if ($action === 'cancel_enable') {
    try {
        chnClearTwoFactorCode(chnGetPdo(), $userId, 'enable');
    } catch (Throwable $e) {
        chnLogError('2FA cancel_enable error: ' . $e->getMessage());
    }
    chnJsonSuccess([], 'Two-factor setup cancelled.', 200);
}

// ---------------------------------------------------------------------------
// 5. DISABLE: verify current password only, turn 2FA off immediately
// ---------------------------------------------------------------------------
$currentPassword = is_string($input['current_password'] ?? null) ? $input['current_password'] : '';
if ($currentPassword === '') {
    chnJsonError('CURRENT_PASSWORD_REQUIRED', 'Please enter your current password.', 422);
}

$account = null;

try {
    $pdo = chnGetPdo();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'SELECT user_id, email, name, surname, password, two_factor_enabled
         FROM `user`
         WHERE user_id = :user_id
         LIMIT 1
         FOR UPDATE'
    );
    $stmt->execute([':user_id' => $userId]);
    $account = $stmt->fetch();

    if ($account === false) {
        $pdo->rollBack();
        chnJsonError('UNAUTHORIZED', 'Authentication is required.', 401);
    }

    if ((int) $account['two_factor_enabled'] !== 1) {
        $pdo->rollBack();
        chnJsonError('ALREADY_DISABLED', 'Two-factor authentication is already off.', 409);
    }

    if (!password_verify($currentPassword, (string) $account['password'])) {
        $pdo->rollBack();
        chnJsonError('INVALID_CURRENT_PASSWORD', 'Current password is incorrect.', 403);
    }

    $updUser = $pdo->prepare(
        'UPDATE `user`
         SET two_factor_enabled = 0, two_factor_enabled_at = NULL
         WHERE user_id = :user_id'
    );
    $updUser->execute([':user_id' => $userId]);

    chnClearTwoFactorCode($pdo, $userId);
    chnCreateNotification($pdo, $userId, 'Two-factor authentication was disabled on your CHN account.');

    $pdo->commit();
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    chnLogError('2FA disable error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to disable two-factor authentication.', 500);
}

session_regenerate_id(true);

chnSendNotificationEmail(
    $account,
    'Two-factor authentication was disabled on your CHN account',
    'Two-factor authentication has been turned off for your CHN account. You can re-enable it at any time in Account Settings.',
    'pages/account-settings.php',
    'Open Account Settings',
    'If you did not make this change, change your password immediately and contact CHN support.'
);

chnJsonSuccess(
    ['two_factor_enabled' => false],
    'Two-factor authentication disabled.',
    200
);
