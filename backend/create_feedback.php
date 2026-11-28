<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/validation.php';
require_once dirname(__DIR__) . '/include/i18n.php';

$sessionUser = requireRole(['patient', 'doctor', 'healthcare_staff'], true);
$input = chnRequireJsonPost();

$feedbackMsg = chnInputString($input, 'feedback_msg');
if ($feedbackMsg === '') {
    chnJsonError('INVALID_INPUT', 'Please enter your feedback message.', 422);
}
if (mb_strlen($feedbackMsg, 'UTF-8') > 255) {
    chnJsonError('INVALID_INPUT', 'Feedback message must be 255 characters or fewer.', 422);
}
if (!chnIsValidFeedbackText($feedbackMsg)) {
    chnJsonError('INVALID_CHARACTERS', 'Feedback contains unsupported characters. Use English or Turkish Latin letters, digits, and standard punctuation.', 400);
}

try {
    $pdo = chnGetPdo();
    $pdo->beginTransaction();

    $today = date('Y-m-d');
    $insertStmt = $pdo->prepare(
        'INSERT INTO `feedback` (user_id, feedback_msg, feedback_date)
         VALUES (:user_id, :feedback_msg, :feedback_date)'
    );
    $insertStmt->execute([
        ':user_id' => $sessionUser['user_id'],
        ':feedback_msg' => $feedbackMsg,
        ':feedback_date' => $today,
    ]);

    $feedbackId = (int) $pdo->lastInsertId();

    $notifStmt = $pdo->prepare(
        "INSERT INTO `notification` (user_id, message)
         SELECT u.user_id, :message
         FROM `user` u
         WHERE u.role = 'admin' AND u.is_banned = 0"
    );
    $notifStmt->execute([
        ':message' => 'New feedback #' . $feedbackId . ' was submitted for review.',
    ]);

    $pdo->commit();

    $dateObj = DateTimeImmutable::createFromFormat('!Y-m-d', $today);
    $formattedDate = $dateObj ? chnDate($dateObj, 'medium') : $today;

    chnJsonSuccess([
        'feedback_id' => $feedbackId,
        'user_id' => $sessionUser['user_id'],
        'feedback_msg' => $feedbackMsg,
        'feedback_date' => $today,
        'formatted_date' => $formattedDate,
    ], 'Feedback submitted successfully.', 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    chnLogError('Create feedback error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to submit feedback.', 500);
}
