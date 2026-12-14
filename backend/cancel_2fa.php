<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/twofa.php';

chnStartSession();
chnRequireJsonPost();

$pending = $_SESSION['pending_2fa'] ?? null;
unset($_SESSION['pending_2fa']);

if (is_array($pending)) {
    $pendingUserId = (int) ($pending['user_id'] ?? 0);
    $rawToken = is_string($pending['token'] ?? null) ? $pending['token'] : '';

    if ($pendingUserId > 0 && preg_match('/^[a-f0-9]{64}$/', $rawToken) === 1) {
        try {
            $pdo = chnGetPdo();
            $tokenHash = hash('sha256', $rawToken);
            $now = time();
            $config = chnTwoFactorConfig();

            // Invalidate the code immediately while preserving last_sent_at during cooldown
            // so cancel -> login cannot be abused to bypass the email-send cooldown.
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
                ':user_id' => $pendingUserId,
                ':purpose' => 'login',
            ]);
            $row = $stmt->fetch();

            if ($row !== false) {
                $lastSentTs = strtotime((string) $row['last_sent_at']);
                $withinCooldown = $lastSentTs !== false && (($lastSentTs + $config['resend_cooldown']) > $now);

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
            chnLogError('Cancel 2FA error: ' . $e->getMessage());
        }
    }
}

chnJsonSuccess([], 'Two-factor verification cancelled.', 200);
