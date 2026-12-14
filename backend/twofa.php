<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/mailer.php';

/**
 * Return validated 2FA configuration values from .env with safe defaults.
 *
 * @return array{ttl: int, max_attempts: int, resend_cooldown: int, max_resends: int}
 */
function chnTwoFactorConfig(): array
{
    loadChnEnv();

    $ttl = (int) (getenv('TWOFA_CODE_TTL') ?: 300);
    $maxAttempts = (int) (getenv('TWOFA_MAX_ATTEMPTS') ?: 5);
    $resendCooldown = (int) (getenv('TWOFA_RESEND_COOLDOWN') ?: 60);
    $maxResends = (int) (getenv('TWOFA_MAX_RESENDS') ?: 3);

    return [
        'ttl' => max(60, min(900, $ttl)),
        'max_attempts' => max(3, min(10, $maxAttempts)),
        'resend_cooldown' => max(15, min(300, $resendCooldown)),
        'max_resends' => max(1, min(10, $maxResends)),
    ];
}

/**
 * Derive the server-side HMAC pepper for hashing 2FA verification codes.
 */
function chnTwoFactorSecret(): string
{
    loadChnEnv();
    $configured = (string) (getenv('TWOFA_SECRET') ?: getenv('APP_SECRET') ?: '');
    if ($configured !== '' && $configured !== 'change-this-twofa-hmac-secret-key') {
        return $configured;
    }

    return hash(
        'sha256',
        'chn-twofa-v1|'
        . (string) (getenv('DB_PASS') ?: '') . '|'
        . (string) (getenv('SMTP_PASSWORD') ?: '') . '|'
        . (string) (getenv('GEMINI_API_KEY') ?: '') . '|'
        . dirname(__DIR__)
    );
}

/**
 * Generate a cryptographically secure 6-digit numeric OTP code.
 */
function chnGenerateTwoFactorCode(): string
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

/**
 * Generate a 256-bit random session-bound challenge token and its SHA-256 DB hash.
 *
 * @return array{raw: string, hash: string}
 */
function chnGenerateTwoFactorChallengeToken(): array
{
    $raw = bin2hex(random_bytes(32));
    return [
        'raw' => $raw,
        'hash' => hash('sha256', $raw),
    ];
}

/**
 * Compute keyed HMAC-SHA256 digest of a 2FA OTP bound to user, purpose, and challenge token.
 */
function chnHashTwoFactorCode(int $userId, string $purpose, string $challengeTokenHash, string $code): string
{
    return hash_hmac(
        'sha256',
        "{$userId}|{$purpose}|{$challengeTokenHash}|{$code}",
        chnTwoFactorSecret()
    );
}

/**
 * Validate that a submitted OTP code is strictly 6 ASCII digits.
 */
function chnIsValidTwoFactorCodeFormat(string $code): bool
{
    return preg_match('/^\d{6}$/', $code) === 1;
}

/**
 * Mask an email address for display during 2FA (e.g., j***e@example.com).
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
 * Delete expired 2FA challenges whose cooldown window has elapsed, using PHP clock.
 */
function chnPurgeExpiredTwoFactorChallenges(PDO $pdo, ?int $now = null): void
{
    $nowTs = $now ?? time();
    $config = chnTwoFactorConfig();
    $cooldownCutoff = date('Y-m-d H:i:s', $nowTs - $config['resend_cooldown']);
    $stmt = $pdo->prepare(
        'DELETE FROM `user_2fa_challenge`
         WHERE expires_at <= :now AND last_sent_at <= :cooldown_cutoff'
    );
    $stmt->execute([
        ':now' => date('Y-m-d H:i:s', $nowTs),
        ':cooldown_cutoff' => $cooldownCutoff,
    ]);
}

/**
 * Hard-delete 2FA challenges for a specific user (optionally scoped to one purpose).
 */
function chnClearUserTwoFactorChallenges(PDO $pdo, int $userId, ?string $purpose = null): void
{
    if ($userId <= 0) {
        return;
    }

    if ($purpose !== null) {
        $stmt = $pdo->prepare(
            'DELETE FROM `user_2fa_challenge` WHERE user_id = :user_id AND purpose = :purpose'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':purpose' => $purpose,
        ]);
        return;
    }

    $stmt = $pdo->prepare('DELETE FROM `user_2fa_challenge` WHERE user_id = :user_id');
    $stmt->execute([':user_id' => $userId]);
}

/**
 * Inspect $_SESSION['pending_2fa'] and return active login-challenge UI metadata if valid.
 * Automatically clears stale or invalid session state.
 *
 * @return array{masked_email: string, expires_in: int, resend_cooldown: int, resends_remaining: int}|null
 */
function chnGetActivePendingLoginChallenge(PDO $pdo): ?array
{
    $pending = $_SESSION['pending_2fa'] ?? null;
    if (!is_array($pending)) {
        return null;
    }

    $userId = (int) ($pending['user_id'] ?? 0);
    $rawToken = is_string($pending['token'] ?? null) ? $pending['token'] : '';
    if ($userId <= 0 || preg_match('/^[a-f0-9]{64}$/', $rawToken) !== 1) {
        unset($_SESSION['pending_2fa']);
        return null;
    }

    $config = chnTwoFactorConfig();
    $now = time();
    $tokenHash = hash('sha256', $rawToken);

    try {
        $stmt = $pdo->prepare(
            'SELECT c.challenge_id, c.resend_count, c.last_sent_at, c.expires_at,
                    u.email, u.verify, u.is_banned, u.two_factor_enabled, u.locked_until
             FROM `user_2fa_challenge` c
             INNER JOIN `user` u ON u.user_id = c.user_id
             WHERE c.challenge_token_hash = :token_hash
               AND c.user_id = :user_id
               AND c.purpose = :purpose
             LIMIT 1'
        );
        $stmt->execute([
            ':token_hash' => $tokenHash,
            ':user_id' => $userId,
            ':purpose' => 'login',
        ]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        chnLogError('Pending 2FA lookup error: ' . $e->getMessage());
        return null;
    }

    if ($row === false) {
        unset($_SESSION['pending_2fa']);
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
            $del = $pdo->prepare('DELETE FROM `user_2fa_challenge` WHERE challenge_id = :id');
            $del->execute([':id' => (int) $row['challenge_id']]);
        } catch (Throwable $e) {
            chnLogError('Pending 2FA cleanup error: ' . $e->getMessage());
        }
        unset($_SESSION['pending_2fa']);
        return null;
    }

    $lastSent = strtotime((string) $row['last_sent_at']);
    $elapsed = $lastSent !== false ? max(0, $now - $lastSent) : $config['resend_cooldown'];
    $cooldownRemaining = max(0, $config['resend_cooldown'] - $elapsed);
    $resendsRemaining = max(0, $config['max_resends'] - (int) $row['resend_count']);

    return [
        'masked_email' => chnMaskEmail((string) $row['email']),
        'expires_in' => max(1, $expiresAt - $now),
        'resend_cooldown' => $cooldownRemaining,
        'resends_remaining' => $resendsRemaining,
    ];
}

/**
 * Send a branded 6-digit OTP email for login verification or 2FA activation.
 */
function chnSendTwoFactorCodeEmail(array $recipient, string $code, string $purpose, int $ttlSeconds): bool
{
    $minutes = max(1, (int) ceil($ttlSeconds / 60));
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
