<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/mailer.php';

$input = chnRequireJsonPost();

$firstName = chnInputString($input, 'first_name');
$lastName = chnInputString($input, 'last_name');
$birthDate = chnInputString($input, 'birth_date');
$gender = chnInputString($input, 'gender');
$nationality = strtoupper(chnInputString($input, 'nationality'));
$nationalId = chnInputString($input, 'national_id');
$email = strtolower(chnInputString($input, 'email'));
$phone = chnInputString($input, 'phone');
$fullAddress = chnInputString($input, 'full_address');
$password = is_string($input['password'] ?? null) ? $input['password'] : '';
$passwordConfirm = is_string($input['password_confirm'] ?? null) ? $input['password_confirm'] : '';

if (($input['terms_accepted'] ?? null) !== true) {
    chnJsonError('TERMS_NOT_ACCEPTED', 'You must accept the Terms of Use to create an account.', 422);
}

$countries = require dirname(__DIR__) . '/lib/countries.php';

if (
    !chnIsValidName($firstName) ||
    !chnIsValidName($lastName) ||
    !chnIsValidBirthDate($birthDate) ||
    !in_array($gender, CHN_GENDERS, true) ||
    !isset($countries[$nationality]) ||
    !chnIsValidNationalId($nationalId, $nationality) ||
    !chnIsValidEmail($email) ||
    !chnIsValidPhone($phone) ||
    !chnIsValidPassword($password) ||
    $password !== $passwordConfirm
) {
    chnJsonError('INVALID_INPUT', 'Please check your registration details and try again.', 400);
}

if ($fullAddress === '' || !chnIsValidAddress($fullAddress)) {
    chnJsonError('INVALID_ADDRESS', 'Enter a valid full address.', 422);
}

$normalizedPhone = chnNormalizePhone($phone);
$normalizedNationalId = $nationality === 'TR'
    ? (preg_replace('/\s+/', '', $nationalId) ?? $nationalId)
    : $nationalId;

try {
    $pdo = chnGetPdo();

    $checkStmt = $pdo->prepare('SELECT user_id FROM `user` WHERE email = :email LIMIT 1');
    $checkStmt->execute([':email' => $email]);
    if ($checkStmt->fetch() !== false) {
        chnJsonError('EMAIL_EXISTS', 'An account with this email already exists.', 409);
    }

    $normalizedNidKey = strtoupper(str_replace([' ', '-'], '', $normalizedNationalId));
    $nidCheckStmt = $pdo->prepare(
        "SELECT user_id FROM `user` WHERE UPPER(REPLACE(REPLACE(national_id, ' ', ''), '-', '')) = :nid LIMIT 1"
    );
    $nidCheckStmt->execute([':nid' => $normalizedNidKey]);
    if ($nidCheckStmt->fetch() !== false) {
        chnJsonError('NATIONAL_ID_EXISTS', 'An account with this national ID already exists.', 409);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $verifyToken = bin2hex(random_bytes(32));

    $pdo->beginTransaction();

    $insertUserStmt = $pdo->prepare(
        'INSERT INTO `user` (
            email, password, role, name, surname,
            gender, birth_date, nationality, national_id, phone,
            verify, verify_token
        ) VALUES (
            :email, :password, :role, :name, :surname,
            :gender, :birth_date, :nationality, :national_id, :phone,
            0, :verify_token
        )'
    );

    $insertUserStmt->execute([
        ':email' => $email,
        ':password' => $passwordHash,
        ':role' => 'patient',
        ':name' => $firstName,
        ':surname' => $lastName,
        ':gender' => $gender,
        ':birth_date' => $birthDate,
        ':nationality' => $nationality,
        ':national_id' => $normalizedNationalId,
        ':phone' => $normalizedPhone,
        ':verify_token' => $verifyToken,
    ]);

    $userId = (int) $pdo->lastInsertId();

    $insertPatientStmt = $pdo->prepare('INSERT INTO `patient` (user_id, full_address) VALUES (:user_id, :full_address)');
    $insertPatientStmt->execute([':user_id' => $userId, ':full_address' => $fullAddress]);

    chnCreateNotification(
        $pdo,
        $userId,
        'Protect your account: you can enable email two-factor authentication (2FA) anytime in Account Settings.'
    );

    $pdo->commit();
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    chnLogError('Register error: ' . $e->getMessage());
    chnJsonError('SERVER_ERROR', 'Unable to complete registration.', 500);
}

chnSendNotificationEmail(
    ['email' => $email, 'name' => $firstName, 'surname' => ''],
    'Verify your CHN account',
    'Thanks for registering. Confirm your email address to activate your CHN account and sign in.',
    'verify-acc.php?' . http_build_query(['token' => $verifyToken]),
    'Verify my email',
    "If you didn't create a CHN account, you can ignore this email. Keep your verification link private."
);

chnJsonSuccess([], 'Registration successful. Please check your email to verify your account.', 201);
