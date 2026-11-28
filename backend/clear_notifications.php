<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$sessionUser = requireRole(['patient', 'doctor', 'healthcare_staff', 'admin'], true);
$input = chnRequireJsonPost();

$userId = $sessionUser['user_id'];
$notificationId = (int) ($input['notification_id'] ?? 0);
$clearAll = (bool) ($input['clear_all'] ?? false);

if ($notificationId <= 0 && !$clearAll) {
    chnJsonError('INVALID_INPUT', 'Provide a notification_id or set clear_all to true.', 422);
}

try {
    $pdo = chnGetPdo();

    if ($clearAll) {
        $stmt = $pdo->prepare('DELETE FROM `notification` WHERE user_id = :user_id');
        $stmt->execute([':user_id' => $userId]);
        $deletedCount = $stmt->rowCount();
    } else {
        $stmt = $pdo->prepare(
            'DELETE FROM `notification` WHERE notification_id = :id AND user_id = :user_id'
        );
        $stmt->execute([
            ':id' => $notificationId,
            ':user_id' => $userId,
        ]);
        if ($stmt->rowCount() === 0) {
            chnJsonError('NOTIFICATION_NOT_FOUND', 'Notification not found.', 404);
        }
        $deletedCount = 1;
    }

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM `notification` WHERE user_id = :user_id');
    $countStmt->execute([':user_id' => $userId]);
    $remainingCount = (int) $countStmt->fetchColumn();

    chnJsonSuccess([
        'deleted_count' => $deletedCount,
        'remaining_count' => $remainingCount,
    ], $clearAll ? 'All notifications cleared.' : 'Notification dismissed.', 200);
} catch (Throwable $e) {
    chnLogError('Clear notifications error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to clear notifications.', 500);
}
