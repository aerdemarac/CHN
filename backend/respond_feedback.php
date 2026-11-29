<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/mailer.php';
require_once dirname(__DIR__) . '/include/i18n.php';

$sessionUser = requireRole(['admin'], true);
$input = chnRequireJsonPost();

$feedbackId = (int) ($input['feedback_id'] ?? 0);
$responseMsg = chnInputString($input, 'response_msg');

if ($feedbackId <= 0) {
    chnJsonError('INVALID_INPUT', 'Valid feedback ID is required.', 422);
}
if ($responseMsg === '') {
    chnJsonError('INVALID_INPUT', 'Please enter a response message.', 422);
}
if (mb_strlen($responseMsg, 'UTF-8') > 255) {
    chnJsonError('INVALID_INPUT', 'Response message must be 255 characters or fewer.', 422);
}
if (!chnIsValidFeedbackText($responseMsg)) {
    chnJsonError('INVALID_CHARACTERS', 'Response contains unsupported characters. Use English or Turkish Latin letters, digits, and standard punctuation.', 400);
}

try {
    $pdo = chnGetPdo();
    $pdo->beginTransaction();

    $fbStmt = $pdo->prepare(
        'SELECT f.user_id, u.email, u.name, u.surname
         FROM `feedback` f
         INNER JOIN `user` u ON u.user_id = f.user_id
         WHERE f.feedback_id = :feedback_id
         LIMIT 1
         FOR UPDATE'
    );
    $fbStmt->execute([':feedback_id' => $feedbackId]);
    $fbRow = $fbStmt->fetch();

    if ($fbRow === false) {
        $pdo->rollBack();
        chnJsonError('FEEDBACK_NOT_FOUND', 'Feedback entry not found.', 404);
    }

    $respCheck = $pdo->prepare(
        'SELECT response_id FROM `response` WHERE feedback_id = :feedback_id LIMIT 1'
    );
    $respCheck->execute([':feedback_id' => $feedbackId]);
    if ($respCheck->fetch() !== false) {
        $pdo->rollBack();
        chnJsonError('ALREADY_ANSWERED', 'This feedback has already been answered and cannot be modified.', 409);
    }

    $today = date('Y-m-d');
    $insertResp = $pdo->prepare(
        'INSERT INTO `response` (feedback_id, response_msg, response_date)
         VALUES (:feedback_id, :response_msg, :response_date)'
    );
    $insertResp->execute([
        ':feedback_id' => $feedbackId,
        ':response_msg' => $responseMsg,
        ':response_date' => $today,
    ]);

    $responseId = (int) $pdo->lastInsertId();

    chnCreateNotification(
        $pdo,
        (int) $fbRow['user_id'],
        'Your feedback #' . $feedbackId . ' received a response from CHN administration.'
    );

    $pdo->commit();
} catch (PDOException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ((string) $e->getCode() === '23000') {
        chnJsonError('ALREADY_ANSWERED', 'This feedback has already been answered and cannot be modified.', 409);
    }
    chnLogError('Respond feedback error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to save response.', 500);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    chnLogError('Respond feedback error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to save response.', 500);
}

chnSendNotificationEmail(
    $fbRow,
    'CHN replied to your feedback',
    'CHN administration responded to your feedback. Sign in to the CHN portal to read the response.',
    'pages/feedback.php',
    'View feedback'
);

$dateObj = DateTimeImmutable::createFromFormat('!Y-m-d', $today);
$formattedDate = $dateObj ? chnDate($dateObj, 'medium') : $today;

chnJsonSuccess([
    'response_id' => $responseId,
    'feedback_id' => $feedbackId,
    'response_msg' => $responseMsg,
    'response_date' => $today,
    'formatted_date' => $formattedDate,
], 'Response sent.', 200);
