<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once dirname(__DIR__) . '/include/i18n.php';

$sessionUser = requireRole(['patient', 'doctor', 'healthcare_staff', 'admin'], true);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    chnJsonError('METHOD_NOT_ALLOWED', 'Only GET is allowed.', 405);
}

try {
    $pdo = chnGetPdo();
    $userId = $sessionUser['user_id'];

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM `notification` WHERE user_id = :user_id');
    $countStmt->execute([':user_id' => $userId]);
    $totalCount = (int) $countStmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT notification_id, message
         FROM `notification`
         WHERE user_id = :user_id
         ORDER BY notification_id DESC
         LIMIT 20'
    );
    $stmt->execute([':user_id' => $userId]);

    $title = t('topbar.notification');
    $items = [];
    foreach ($stmt->fetchAll() as $row) {
        $items[] = [
            'id' => (int) $row['notification_id'],
            'title' => $title,
            'message' => (string) $row['message'],
            'read' => false,
        ];
    }

    chnJsonSuccess([
        'notifications' => $items,
        'total_count' => $totalCount,
    ], 'Notifications loaded.', 200);
} catch (Throwable $e) {
    chnLogError('Get notifications error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to load notifications.', 500);
}
