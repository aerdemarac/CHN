<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/validation.php';

$sessionUser = requireRole(['admin'], true);
$input = chnRequireJsonPost();
$action = chnInputString($input, 'action');

const CHN_API_PERMISSIONS = [
    'patients:read',
    'patients:write',
    'cases:read',
    'appointments:read',
    'emergencies:read',
    'hospitals:read',
    'departments:write',
    'doctors:read',
    'stats:read',
];

try {
    $pdo = chnGetPdo();

    $adminStmt = $pdo->prepare('SELECT admin_id FROM `admin` WHERE user_id = :user_id LIMIT 1');
    $adminStmt->execute([':user_id' => $sessionUser['user_id']]);
    $adminId = $adminStmt->fetchColumn();
    if ($adminId === false) {
        chnJsonError('ADMIN_NOT_FOUND', 'Admin profile record not found.', 403);
    }
    $adminId = (int) $adminId;

    if ($action === 'create_requester' || $action === 'update_requester') {
        $requesterName = chnInputString($input, 'requester_name');
        $organizationName = chnInputString($input, 'organization_name');
        $contactEmail = strtolower(chnInputString($input, 'contact_email'));
        $allowedIp = chnInputString($input, 'allowed_ip');

        if ($requesterName === '' || mb_strlen($requesterName, 'UTF-8') > 200) {
            chnJsonError('INVALID_INPUT', 'Requester name is required (max 200 chars).', 422);
        }
        if ($organizationName !== '' && mb_strlen($organizationName, 'UTF-8') > 200) {
            chnJsonError('INVALID_INPUT', 'Organization name must be at most 200 characters.', 422);
        }
        if ($contactEmail !== '' && !chnIsValidEmail($contactEmail)) {
            chnJsonError('INVALID_INPUT', 'Invalid contact email.', 422);
        }
        if ($allowedIp !== '' && filter_var($allowedIp, FILTER_VALIDATE_IP) === false) {
            chnJsonError('INVALID_INPUT', 'Allowed IP must be a valid IPv4 or IPv6 address.', 422);
        }

        if ($action === 'create_requester') {
            $stmt = $pdo->prepare(
                'INSERT INTO `requester` (requester_name, organization_name, contact_email, allowed_ip, is_active)
                 VALUES (:name, :org, :email, :ip, 1)'
            );
            $stmt->execute([
                ':name' => $requesterName,
                ':org' => $organizationName !== '' ? $organizationName : null,
                ':email' => $contactEmail !== '' ? $contactEmail : null,
                ':ip' => $allowedIp !== '' ? $allowedIp : null,
            ]);
            chnJsonSuccess(['requester_id' => (int) $pdo->lastInsertId()], 'Requester created.', 201);
        }

        $requesterId = isset($input['requester_id']) ? (int) $input['requester_id'] : 0;
        if ($requesterId <= 0) {
            chnJsonError('INVALID_INPUT', 'Invalid requester_id.', 422);
        }
        $stmt = $pdo->prepare(
            'UPDATE `requester`
                SET requester_name = :name, organization_name = :org, contact_email = :email, allowed_ip = :ip
              WHERE requester_id = :id'
        );
        $stmt->execute([
            ':name' => $requesterName,
            ':org' => $organizationName !== '' ? $organizationName : null,
            ':email' => $contactEmail !== '' ? $contactEmail : null,
            ':ip' => $allowedIp !== '' ? $allowedIp : null,
            ':id' => $requesterId,
        ]);
        chnJsonSuccess(['requester_id' => $requesterId], 'Requester updated.', 200);
    }

    if ($action === 'toggle_requester') {
        $requesterId = isset($input['requester_id']) ? (int) $input['requester_id'] : 0;
        if ($requesterId <= 0) {
            chnJsonError('INVALID_INPUT', 'Invalid requester_id.', 422);
        }
        $stmt = $pdo->prepare('UPDATE `requester` SET is_active = IF(is_active = 1, 0, 1) WHERE requester_id = :id');
        $stmt->execute([':id' => $requesterId]);
        chnJsonSuccess(['requester_id' => $requesterId], 'Requester status updated.', 200);
    }

    if ($action === 'create_token') {
        $requesterId = isset($input['requester_id']) ? (int) $input['requester_id'] : 0;
        if ($requesterId <= 0) {
            chnJsonError('INVALID_INPUT', 'Please select a requester.', 422);
        }

        $reqStmt = $pdo->prepare('SELECT requester_id FROM `requester` WHERE requester_id = :id LIMIT 1');
        $reqStmt->execute([':id' => $requesterId]);
        if ($reqStmt->fetch() === false) {
            chnJsonError('NOT_FOUND', 'Requester not found.', 404);
        }

        $rawPerms = isset($input['permissions']) && is_array($input['permissions']) ? $input['permissions'] : [];
        $validPerms = [];
        foreach ($rawPerms as $perm) {
            if (is_string($perm) && in_array($perm, CHN_API_PERMISSIONS, true) && !in_array($perm, $validPerms, true)) {
                $validPerms[] = $perm;
            }
        }
        if (empty($validPerms)) {
            chnJsonError('INVALID_INPUT', 'Select at least one permission.', 422);
        }

        $expiresDays = isset($input['expires_days']) && $input['expires_days'] !== '' ? (int) $input['expires_days'] : 365;
        $expiresDays = max(0, min(3650, $expiresDays));

        $rateLimit = null;
        if (isset($input['rate_limit_per_minute']) && $input['rate_limit_per_minute'] !== '' && $input['rate_limit_per_minute'] !== null) {
            $rl = (int) $input['rate_limit_per_minute'];
            if ($rl < 1 || $rl > 10000) {
                chnJsonError('INVALID_INPUT', 'Rate limit must be between 1 and 10000.', 422);
            }
            $rateLimit = $rl;
        }

        $rawToken = 'chn_live_' . bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);

        $stmt = $pdo->prepare(
            'INSERT INTO `api_auth_token` (
                token, permissions, requester_id, created_by_admin_id, expires_at, is_active, rate_limit_per_minute
             ) VALUES (
                :token, :permissions, :requester_id, :admin_id,
                IF(:expires_days > 0, DATE_ADD(NOW(), INTERVAL :expires_days_interval DAY), NULL),
                1, :rate_limit
             )'
        );
        $stmt->execute([
            ':token' => $tokenHash,
            ':permissions' => implode(',', $validPerms),
            ':requester_id' => $requesterId,
            ':admin_id' => $adminId,
            ':expires_days' => $expiresDays,
            ':expires_days_interval' => $expiresDays,
            ':rate_limit' => $rateLimit,
        ]);

        chnJsonSuccess([
            'api_auth_id' => (int) $pdo->lastInsertId(),
            'raw_token' => $rawToken,
        ], 'API token issued.', 201);
    }

    if ($action === 'revoke_token') {
        $apiAuthId = isset($input['api_auth_id']) ? (int) $input['api_auth_id'] : 0;
        if ($apiAuthId <= 0) {
            chnJsonError('INVALID_INPUT', 'Invalid api_auth_id.', 422);
        }
        $stmt = $pdo->prepare(
            'UPDATE `api_auth_token`
                SET is_active = 0, revoked_at = NOW(), revoked_by_admin_id = :admin_id, updated_by_admin_id = :upd_admin_id
              WHERE api_auth_id = :id'
        );
        $stmt->execute([
            ':admin_id' => $adminId,
            ':upd_admin_id' => $adminId,
            ':id' => $apiAuthId,
        ]);
        chnJsonSuccess(['api_auth_id' => $apiAuthId], 'Token revoked.', 200);
    }

    if ($action === 'clear_all') {
        $pdo->beginTransaction();
        $pdo->exec('DELETE FROM `api_call_log`');
        $pdo->exec('DELETE FROM `api_auth_token`');
        $pdo->exec('DELETE FROM `requester`');
        $pdo->commit();

        // Reset auto-increment counters outside the transaction (DDL causes implicit commit).
        $pdo->exec('ALTER TABLE `api_call_log` AUTO_INCREMENT = 1');
        $pdo->exec('ALTER TABLE `api_auth_token` AUTO_INCREMENT = 1');
        $pdo->exec('ALTER TABLE `requester` AUTO_INCREMENT = 1');

        chnJsonSuccess([], 'All API requesters, tokens, and logs cleared.', 200);
    }

    chnJsonError('INVALID_ACTION', 'Unsupported action.', 400);
} catch (Throwable $e) {
    chnLogError('manage_api_clients error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Request failed.', 500);
}
