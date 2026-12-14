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
$twofaConfig = chnTwoFactorConfig();
$now = time();

if (!in_array($action, ['start_enable', 'resend_enable', 'confirm_enable', 'cancel_enable', 'disable'], true)) {
    chnJsonError('INVALID_ACTION', 'Unsupported two-factor authentication action.', 400);
}

// ---------------------------------------------------------------------------
// 1. START ENABLE: verify current password, create 'enable' OTP, email code
// ---------------------------------------------------------------------------
if ($action === 'start_enable') {
    $currentPassword = is_string($input['current_password'] ?? null) ? $input['current_password'] : '';
    if ($currentPassword === '') {
        chnJsonError('CURRENT_PASSWORD_REQUIRED', 'Please enter your current password.', 422);
    }

    $account = null;
    $rawToken = '';
    $otpCode = '';
    $challengeId = 0;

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

        // Enforce per-user cooldown on enable emails as well.
        $recentStmt = $pdo->prepare(
            'SELECT challenge_id, last_sent_at
             FROM `user_2fa_challenge`
             WHERE user_id = :user_id AND purpose = :purpose
             ORDER BY challenge_id DESC
             LIMIT 1
             FOR UPDATE'
        );
        $recentStmt->execute([
            ':user_id' => $userId,
            ':purpose' => 'enable',
        ]);
        $recent = $recentStmt->fetch();
        if ($recent !== false) {
            $lastSentTs = strtotime((string) $recent['last_sent_at']);
            if ($lastSentTs !== false) {
                $retryAfter = ($lastSentTs + $twofaConfig['resend_cooldown']) - $now;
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

        chnPurgeExpiredTwoFactorChallenges($pdo, $now);
        chnClearUserTwoFactorChallenges($pdo, $userId, 'enable');

        $tokenPair = chnGenerateTwoFactorChallengeToken();
        $rawToken = $tokenPair['raw'];
        $otpCode = chnGenerateTwoFactorCode();
        $codeHash = chnHashTwoFactorCode($userId, 'enable', $tokenPair['hash'], $otpCode);
        $nowSql = date('Y-m-d H:i:s', $now);
        $expiresSql = date('Y-m-d H:i:s', $now + $twofaConfig['ttl']);

        $insStmt = $pdo->prepare(
            'INSERT INTO `user_2fa_challenge`
                (user_id, purpose, challenge_token_hash, code_hash, attempts, resend_count, last_sent_at, expires_at, created_at)
             VALUES
                (:user_id, :purpose, :token_hash, :code_hash, 0, 0, :last_sent_at, :expires_at, :created_at)'
        );
        $insStmt->execute([
            ':user_id' => $userId,
            ':purpose' => 'enable',
            ':token_hash' => $tokenPair['hash'],
            ':code_hash' => $codeHash,
            ':last_sent_at' => $nowSql,
            ':expires_at' => $expiresSql,
            ':created_at' => $nowSql,
        ]);
        $challengeId = (int) $pdo->lastInsertId();

        $pdo->commit();
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        chnLogError('2FA start_enable error: ' . $e->getMessage());
        chnJsonError('SERVER_ERROR', 'Unable to start two-factor authentication setup.', 500);
    }

    $sent = chnSendTwoFactorCodeEmail($account, $otpCode, 'enable', $twofaConfig['ttl']);
    if (!$sent) {
        try {
            $del = $pdo->prepare('DELETE FROM `user_2fa_challenge` WHERE challenge_id = :id');
            $del->execute([':id' => $challengeId]);
        } catch (Throwable $e) {
            chnLogError('2FA start_enable cleanup error: ' . $e->getMessage());
        }
        unset($_SESSION['twofa_enable_token']);
        chnJsonError(
            'TWOFA_EMAIL_FAILED',
            'Unable to send verification code right now. Two-factor authentication remains off.',
            503
        );
    }

    $_SESSION['twofa_enable_token'] = $rawToken;

    chnJsonSuccess(
        [
            'masked_email' => chnMaskEmail((string) $account['email']),
            'expires_in' => $twofaConfig['ttl'],
            'resend_cooldown' => $twofaConfig['resend_cooldown'],
            'resends_remaining' => $twofaConfig['max_resends'],
        ],
        'Verification code sent to your email.',
        200
    );
}

// ---------------------------------------------------------------------------
// 2. RESEND ENABLE: rotate OTP for active Account Settings enable challenge
// ---------------------------------------------------------------------------
if ($action === 'resend_enable') {
    $rawToken = is_string($_SESSION['twofa_enable_token'] ?? null) ? $_SESSION['twofa_enable_token'] : '';
    if (preg_match('/^[a-f0-9]{64}$/', $rawToken) !== 1) {
        unset($_SESSION['twofa_enable_token']);
        chnJsonError('ENABLE_SESSION_EXPIRED', 'Setup session expired. Please start again.', 400);
    }

    $tokenHash = hash('sha256', $rawToken);
    $account = null;
    $newCode = '';
    $challengeId = 0;
    $previousState = null;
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
            chnClearUserTwoFactorChallenges($pdo, $userId, 'enable');
            $pdo->commit();
            unset($_SESSION['twofa_enable_token']);
            chnJsonError('ALREADY_ENABLED', 'Two-factor authentication is already enabled.', 409);
        }

        $cStmt = $pdo->prepare(
            'SELECT challenge_id, code_hash, resend_count, last_sent_at, expires_at
             FROM `user_2fa_challenge`
             WHERE challenge_token_hash = :token_hash
               AND user_id = :user_id
               AND purpose = :purpose
             LIMIT 1
             FOR UPDATE'
        );
        $cStmt->execute([
            ':token_hash' => $tokenHash,
            ':user_id' => $userId,
            ':purpose' => 'enable',
        ]);
        $challenge = $cStmt->fetch();

        if ($challenge === false) {
            $pdo->commit();
            unset($_SESSION['twofa_enable_token']);
            chnJsonError('ENABLE_SESSION_EXPIRED', 'Setup session expired. Please start again.', 400);
        }

        $expiresAt = strtotime((string) $challenge['expires_at']);
        if ($expiresAt === false || $expiresAt <= $now) {
            $del = $pdo->prepare('DELETE FROM `user_2fa_challenge` WHERE challenge_id = :id');
            $del->execute([':id' => (int) $challenge['challenge_id']]);
            $pdo->commit();
            unset($_SESSION['twofa_enable_token']);
            chnJsonError('CODE_EXPIRED', 'Verification code expired. Please start again.', 400);
        }

        $resendCount = (int) $challenge['resend_count'];
        if ($resendCount >= $twofaConfig['max_resends']) {
            $pdo->commit();
            chnJsonError('RESEND_LIMIT_REACHED', 'Maximum resend limit reached. Please cancel and start again.', 429);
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
        $newCodeHash = chnHashTwoFactorCode($userId, 'enable', $tokenHash, $newCode);
        $newResendCount = $resendCount + 1;
        $resendsRemaining = max(0, $twofaConfig['max_resends'] - $newResendCount);

        $upd = $pdo->prepare(
            'UPDATE `user_2fa_challenge`
             SET code_hash = :code_hash,
                 resend_count = :resend_count,
                 last_sent_at = :last_sent_at,
                 expires_at = :expires_at
             WHERE challenge_id = :id'
        );
        $upd->execute([
            ':code_hash' => $newCodeHash,
            ':resend_count' => $newResendCount,
            ':last_sent_at' => date('Y-m-d H:i:s', $now),
            ':expires_at' => date('Y-m-d H:i:s', $now + $twofaConfig['ttl']),
            ':id' => $challengeId,
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        chnLogError('2FA resend_enable error: ' . $e->getMessage());
        chnJsonError('SERVER_ERROR', 'Unable to resend verification code.', 500);
    }

    $sent = chnSendTwoFactorCodeEmail($account, $newCode, 'enable', $twofaConfig['ttl']);
    if (!$sent) {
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
                chnLogError('2FA resend_enable rollback error: ' . $e->getMessage());
            }
        }
        chnJsonError(
            'TWOFA_EMAIL_FAILED',
            'Unable to send a new verification code right now. Please try again later.',
            503
        );
    }

    chnJsonSuccess(
        [
            'masked_email' => chnMaskEmail((string) $account['email']),
            'expires_in' => $twofaConfig['ttl'],
            'resend_cooldown' => $twofaConfig['resend_cooldown'],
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
    $rawToken = is_string($_SESSION['twofa_enable_token'] ?? null) ? $_SESSION['twofa_enable_token'] : '';
    if (preg_match('/^[a-f0-9]{64}$/', $rawToken) !== 1) {
        unset($_SESSION['twofa_enable_token']);
        chnJsonError('ENABLE_SESSION_EXPIRED', 'Setup session expired. Please start again.', 400);
    }

    $code = chnInputString($input, 'code');
    if (!chnIsValidTwoFactorCodeFormat($code)) {
        chnJsonError('INVALID_CODE_FORMAT', 'Please enter a valid 6-digit verification code.', 422);
    }

    $tokenHash = hash('sha256', $rawToken);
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
            chnClearUserTwoFactorChallenges($pdo, $userId, 'enable');
            $pdo->commit();
            unset($_SESSION['twofa_enable_token']);
            chnJsonError('ALREADY_ENABLED', 'Two-factor authentication is already enabled.', 409);
        }

        $cStmt = $pdo->prepare(
            'SELECT challenge_id, code_hash, attempts, expires_at
             FROM `user_2fa_challenge`
             WHERE challenge_token_hash = :token_hash
               AND user_id = :user_id
               AND purpose = :purpose
             LIMIT 1
             FOR UPDATE'
        );
        $cStmt->execute([
            ':token_hash' => $tokenHash,
            ':user_id' => $userId,
            ':purpose' => 'enable',
        ]);
        $challenge = $cStmt->fetch();

        if ($challenge === false) {
            $pdo->commit();
            unset($_SESSION['twofa_enable_token']);
            chnJsonError('ENABLE_SESSION_EXPIRED', 'Setup session expired. Please start again.', 400);
        }

        $expiresAt = strtotime((string) $challenge['expires_at']);
        if ($expiresAt === false || $expiresAt <= $now) {
            $del = $pdo->prepare('DELETE FROM `user_2fa_challenge` WHERE challenge_id = :id');
            $del->execute([':id' => (int) $challenge['challenge_id']]);
            $pdo->commit();
            unset($_SESSION['twofa_enable_token']);
            chnJsonError('CODE_EXPIRED', 'This verification code has expired. Please start again.', 400);
        }

        $expectedHash = chnHashTwoFactorCode($userId, 'enable', $tokenHash, $code);
        if (!hash_equals((string) $challenge['code_hash'], $expectedHash)) {
            $attempts = (int) $challenge['attempts'] + 1;
            $remaining = max(0, $twofaConfig['max_attempts'] - $attempts);

            if ($attempts >= $twofaConfig['max_attempts']) {
                $del = $pdo->prepare('DELETE FROM `user_2fa_challenge` WHERE challenge_id = :id');
                $del->execute([':id' => (int) $challenge['challenge_id']]);
                $pdo->commit();
                unset($_SESSION['twofa_enable_token']);
                chnJsonError(
                    'TOO_MANY_ATTEMPTS',
                    'Too many incorrect verification codes. Please start the setup again.',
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

        $updUser = $pdo->prepare(
            'UPDATE `user`
             SET two_factor_enabled = 1, two_factor_enabled_at = :enabled_at
             WHERE user_id = :user_id'
        );
        $updUser->execute([
            ':enabled_at' => $enabledAtSql,
            ':user_id' => $userId,
        ]);

        chnClearUserTwoFactorChallenges($pdo, $userId, 'enable');
        chnCreateNotification($pdo, $userId, 'Two-factor authentication was enabled on your CHN account.');

        $pdo->commit();
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        chnLogError('2FA confirm_enable error: ' . $e->getMessage());
        chnJsonError('SERVER_ERROR', 'Unable to enable two-factor authentication.', 500);
    }

    unset($_SESSION['twofa_enable_token']);
    session_regenerate_id(true);

    chnSendNotificationEmail(
        $account,
        'Two-factor authentication enabled on your CHN account',
        'Email two-factor authentication is now enabled for your CHN account. You will be asked for a 6-digit verification code sent to this email address each time you sign in.',
        'pages/account-settings.php',
        'Open Account Settings',
        'If you did not make this change, change your password immediately and contact CHN support.'
    );

    $enabledDateFormatted = chnDate(new DateTimeImmutable($enabledAtSql), 'medium');

    chnJsonSuccess(
        [
            'two_factor_enabled' => true,
            'enabled_at_formatted' => $enabledDateFormatted,
        ],
        'Two-factor authentication enabled.',
        200
    );
}

// ---------------------------------------------------------------------------
// 4. CANCEL ENABLE: invalidate pending Account Settings enable challenge
// ---------------------------------------------------------------------------
if ($action === 'cancel_enable') {
    $rawToken = is_string($_SESSION['twofa_enable_token'] ?? null) ? $_SESSION['twofa_enable_token'] : '';
    unset($_SESSION['twofa_enable_token']);

    if (preg_match('/^[a-f0-9]{64}$/', $rawToken) === 1) {
        try {
            $pdo = chnGetPdo();
            $tokenHash = hash('sha256', $rawToken);
            $stmt = $pdo->prepare(
                'SELECT challenge_id, last_sent_at
                 FROM `user_2fa_challenge`
                 WHERE challenge_token_hash = :token_hash
                   AND user_id = :user_id
                   AND purpose = :purpose
                 LIMIT 1'
            );
            $stmt->execute([
                ':token_hash' => $tokenHash,
                ':user_id' => $userId,
                ':purpose' => 'enable',
            ]);
            $row = $stmt->fetch();
            if ($row !== false) {
                $lastSentTs = strtotime((string) $row['last_sent_at']);
                $withinCooldown = $lastSentTs !== false && (($lastSentTs + $twofaConfig['resend_cooldown']) > $now);
                if ($withinCooldown) {
                    $inv = $pdo->prepare(
                        'UPDATE `user_2fa_challenge`
                         SET challenge_token_hash = :dead_token,
                             code_hash = :dead_code,
                             expires_at = :expired_at
                         WHERE challenge_id = :id'
                    );
                    $inv->execute([
                        ':dead_token' => hash('sha256', random_bytes(32)),
                        ':dead_code' => hash('sha256', random_bytes(32)),
                        ':expired_at' => date('Y-m-d H:i:s', $now - 1),
                        ':id' => (int) $row['challenge_id'],
                    ]);
                } else {
                    $del = $pdo->prepare('DELETE FROM `user_2fa_challenge` WHERE challenge_id = :id');
                    $del->execute([':id' => (int) $row['challenge_id']]);
                }
            }
        } catch (Throwable $e) {
            chnLogError('2FA cancel_enable error: ' . $e->getMessage());
        }
    }

    chnJsonSuccess([], 'Two-factor setup cancelled.', 200);
}

// ---------------------------------------------------------------------------
// 5. DISABLE: verify current password, disable 2FA immediately, alert user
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

    chnClearUserTwoFactorChallenges($pdo, $userId);
    chnCreateNotification($pdo, $userId, 'Two-factor authentication was disabled on your CHN account.');

    $pdo->commit();
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    chnLogError('2FA disable error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to disable two-factor authentication.', 500);
}

unset($_SESSION['twofa_enable_token']);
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
