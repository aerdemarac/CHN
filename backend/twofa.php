<?php
declare(strict_types=1);

require_once __DIR__ . '/mailer.php';

const CHN_2FA_CODE_TTL = 300;       // 5 minutes
const CHN_2FA_MAX_ATTEMPTS = 5;     // 5 wrong attempts
const CHN_2FA_RESEND_COOLDOWN = 60; // 60 seconds between emails
const CHN_2FA_MAX_RESENDS = 3;      // max 3 resends per login/setup

/**
 * Generate a 6-digit numeric OTP code using PHP's CSPRNG.
 */
function chnGenerateTwoFactorCode(): string
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

/**
 * Validate that a submitted OTP code is strictly 6 ASCII digits.
 */
function chnIsValidTwoFactorCode(string $code): bool
{
    return preg_match('/^\d{6}$/', $code) === 1;
}

/**
 * Mask an email address for display during 2FA (e.g., j****e@example.com).
 */
function chnMaskEmail(string $email): string
{
    $email = trim($email);
    $atPos = strpos($email, '@');
    if ($atPos === false || $atPos === 0) {
        return $email;
    }

    $local = substr($email, 0, $atPos);
    $domain = substr($email, $atPos + 1);
    $len = strlen($local);

    if ($len === 1) {
        $maskedLocal = '*';
    } elseif ($len === 2) {
        $maskedLocal = $local[0] . '*';
    } else {
        $maskedLocal = $local[0] . str_repeat('*', min(4, $len - 2)) . $local[$len - 1];
    }

    return $maskedLocal . '@' . $domain;
}

/**
 * Store (insert or replace) a user's single active hashed 2FA code.
 */
function chnStoreTwoFactorCode(
    PDO $pdo,
    int $userId,
    string $purpose,
    string $code,
    int $now,
    int $resendCount = 0,
    int $attempts = 0
): void {
    $codeHash = password_hash($code, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare(
        'INSERT INTO `user_2fa_code`
            (user_id, purpose, code_hash, attempts, resend_count, last_sent_at, expires_at)
         VALUES
            (:user_id, :purpose, :code_hash, :attempts, :resend_count, :last_sent_at, :expires_at)
         ON DUPLICATE KEY UPDATE
            purpose = VALUES(purpose),
            code_hash = VALUES(code_hash),
            attempts = VALUES(attempts),
            resend_count = VALUES(resend_count),
            last_sent_at = VALUES(last_sent_at),
            expires_at = VALUES(expires_at)'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':purpose' => $purpose,
        ':code_hash' => $codeHash,
        ':attempts' => $attempts,
        ':resend_count' => $resendCount,
        ':last_sent_at' => date('Y-m-d H:i:s', $now),
        ':expires_at' => date('Y-m-d H:i:s', $now + CHN_2FA_CODE_TTL),
    ]);
}

/**
 * Hard-delete a user's active 2FA code (optionally scoped to one purpose).
 */
function chnClearTwoFactorCode(PDO $pdo, int $userId, ?string $purpose = null): void
{
    if ($userId <= 0) {
        return;
    }

    if ($purpose !== null) {
        $stmt = $pdo->prepare('DELETE FROM `user_2fa_code` WHERE user_id = :user_id AND purpose = :purpose');
        $stmt->execute([
            ':user_id' => $userId,
            ':purpose' => $purpose,
        ]);
        return;
    }

    $stmt = $pdo->prepare('DELETE FROM `user_2fa_code` WHERE user_id = :user_id');
    $stmt->execute([':user_id' => $userId]);
}

/**
 * Return active login-2FA metadata for $_SESSION['pending_2fa_user_id'], or null if none/expired.
 *
 * @return array{masked_email: string, expires_in: int, resend_cooldown: int, resends_remaining: int}|null
 */
function chnGetPendingLoginTwoFactor(PDO $pdo): ?array
{
    $userId = (int) ($_SESSION['pending_2fa_user_id'] ?? 0);
    if ($userId <= 0) {
        return null;
    }

    $now = time();

    try {
        $stmt = $pdo->prepare(
            'SELECT c.resend_count, c.last_sent_at, c.expires_at,
                    u.email, u.verify, u.is_banned, u.two_factor_enabled, u.locked_until
             FROM `user_2fa_code` c
             INNER JOIN `user` u ON u.user_id = c.user_id
             WHERE c.user_id = :user_id AND c.purpose = :purpose
             LIMIT 1'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':purpose' => 'login',
        ]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        chnLogError('Pending 2FA lookup error: ' . $e->getMessage());
        return null;
    }

    if ($row === false) {
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
        return null;
    }

    $expiresAt = strtotime((string) $row['expires_at']);
    $isLocked = $row['locked_until'] !== null && strtotime((string) $row['locked_until']) > $now;

    if (
        $expiresAt === false
        || $expiresAt <= $now
        || (int) $row['verify'] !== 1
        || (int) $row['is_banned'] === 1
        || (int) $row['two_factor_enabled'] !== 1
        || $isLocked
    ) {
        try {
            chnClearTwoFactorCode($pdo, $userId, 'login');
        } catch (Throwable $e) {
            chnLogError('Pending 2FA cleanup error: ' . $e->getMessage());
        }
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
        return null;
    }

    $lastSent = strtotime((string) $row['last_sent_at']);
    $elapsed = $lastSent !== false ? max(0, $now - $lastSent) : CHN_2FA_RESEND_COOLDOWN;

    return [
        'masked_email' => chnMaskEmail((string) $row['email']),
        'expires_in' => max(1, $expiresAt - $now),
        'resend_cooldown' => max(0, CHN_2FA_RESEND_COOLDOWN - $elapsed),
        'resends_remaining' => max(0, CHN_2FA_MAX_RESENDS - (int) $row['resend_count']),
    ];
}

/**
 * Send a branded 6-digit OTP email for login verification or Account Settings setup.
 */
function chnSendTwoFactorCodeEmail(array $recipient, string $code, string $purpose): bool
{
    $minutes = max(1, (int) ceil(CHN_2FA_CODE_TTL / 60));
    $name = trim(((string) ($recipient['name'] ?? '')) . ' ' . ((string) ($recipient['surname'] ?? '')));

    if ($purpose === 'enable') {
        $subject = 'Confirm enabling two-factor authentication';
        $message = "Use the 6-digit code below in Account Settings to finish turning on two-factor authentication for your CHN account. This code expires in {$minutes} minutes.";
        $note = 'Never share this code with anyone. If you did not request this change, change your password right away.';
    } else {
        $subject = 'Your CHN login verification code';
        $message = "Enter the 6-digit code below on the CHN login page to finish signing in. This code expires in {$minutes} minutes.";
        $note = 'Never share this code with anyone. If you did not try to sign in, change your password immediately.';
    }

    [$html, $plainText] = chnRenderOtpEmail($name, $subject, $message, $code, $note);

    return sendEmail((string) $recipient['email'], $subject, $html, $plainText, true);
}
