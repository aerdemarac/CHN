<?php
declare(strict_types=1);

$apiAuthId = (int) $auth['api_auth_id'];

$selectPatientSql =
    'SELECT p.patient_id, u.user_id, u.name, u.surname, u.gender, u.birth_date,
            u.nationality, u.national_id, u.phone, u.email, p.full_address, u.created_at
       FROM `patient` p
       JOIN `user` u ON u.user_id = p.user_id';

if ($action === 'get') {
    $stmt = $pdo->prepare($selectPatientSql . ' WHERE p.patient_id = :patient_id LIMIT 1');
    $stmt->execute([':patient_id' => $patientId]);
    $row = $stmt->fetch();
    if ($row === false) {
        chnApiJsonError('NOT_FOUND', 'Patient not found.', 404, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}', $clientIp);
    }

    $row['patient_id'] = (int) $row['patient_id'];
    $row['user_id'] = (int) $row['user_id'];
    chnApiLogCall($pdo, $apiAuthId, $method, '/api/v1/patients/{id}', 200, 'accepted', $clientIp);
    chnApiJsonSuccess($row);
}

if ($action === 'lookup') {
    $input = chnApiJsonBody($rawBody);
    $nationalId = chnInputString($input, 'national_id');
    $email = strtolower(chnInputString($input, 'email'));

    if ($nationalId === '' && $email === '') {
        chnApiJsonError(
            'VALIDATION_ERROR',
            'Provide either national_id or email in the request body.',
            422,
            $pdo,
            $apiAuthId,
            $method,
            '/api/v1/patients/lookup',
            $clientIp
        );
    }

    if ($nationalId !== '') {
        $stmt = $pdo->prepare($selectPatientSql . ' WHERE u.national_id = :national_id LIMIT 1');
        $stmt->execute([':national_id' => strtoupper($nationalId)]);
    } else {
        if (!chnIsValidEmail($email)) {
            chnApiJsonError(
                'VALIDATION_ERROR',
                'Invalid email format.',
                422,
                $pdo,
                $apiAuthId,
                $method,
                '/api/v1/patients/lookup',
                $clientIp
            );
        }
        $stmt = $pdo->prepare($selectPatientSql . ' WHERE LOWER(u.email) = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
    }

    $row = $stmt->fetch();
    if ($row === false) {
        chnApiJsonError('NOT_FOUND', 'Patient not found.', 404, $pdo, $apiAuthId, $method, '/api/v1/patients/lookup', $clientIp);
    }

    $row['patient_id'] = (int) $row['patient_id'];
    $row['user_id'] = (int) $row['user_id'];
    chnApiLogCall($pdo, $apiAuthId, $method, '/api/v1/patients/lookup', 200, 'accepted', $clientIp);
    chnApiJsonSuccess($row);
}

if ($action === 'patch') {
    $input = chnApiJsonBody($rawBody);
    $forbiddenKeys = ['role', 'is_banned', 'verify', 'verify_token', 'password', 'email', 'failed_attempts', 'locked_until'];
    foreach ($forbiddenKeys as $forbidden) {
        if (array_key_exists($forbidden, $input)) {
            chnApiJsonError(
                'FORBIDDEN_FIELD',
                'Field "' . $forbidden . '" cannot be modified via the integration API.',
                422,
                $pdo,
                $apiAuthId,
                $method,
                '/api/v1/patients/{id}',
                $clientIp
            );
        }
    }

    $stmt = $pdo->prepare($selectPatientSql . ' WHERE p.patient_id = :patient_id LIMIT 1');
    $stmt->execute([':patient_id' => $patientId]);
    $existing = $stmt->fetch();
    if ($existing === false) {
        chnApiJsonError('NOT_FOUND', 'Patient not found.', 404, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}', $clientIp);
    }

    $userUpdates = [];
    $userParams = [':user_id' => (int) $existing['user_id']];

    if (array_key_exists('name', $input)) {
        $name = chnInputString($input, 'name');
        if (!chnIsValidName($name)) {
            chnApiJsonError('VALIDATION_ERROR', 'Invalid name.', 422, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}', $clientIp);
        }
        $userUpdates[] = 'name = :name';
        $userParams[':name'] = $name;
    }

    if (array_key_exists('surname', $input)) {
        $surname = chnInputString($input, 'surname');
        if (!chnIsValidName($surname)) {
            chnApiJsonError('VALIDATION_ERROR', 'Invalid surname.', 422, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}', $clientIp);
        }
        $userUpdates[] = 'surname = :surname';
        $userParams[':surname'] = $surname;
    }

    if (array_key_exists('gender', $input)) {
        $gender = strtolower(chnInputString($input, 'gender'));
        if (!in_array($gender, ['male', 'female', 'other'], true)) {
            chnApiJsonError('VALIDATION_ERROR', 'Invalid gender.', 422, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}', $clientIp);
        }
        $userUpdates[] = 'gender = :gender';
        $userParams[':gender'] = $gender;
    }

    if (array_key_exists('birth_date', $input)) {
        $birthDate = chnInputString($input, 'birth_date');
        if (!chnIsValidBirthDate($birthDate)) {
            chnApiJsonError('VALIDATION_ERROR', 'Invalid birth_date (expected YYYY-MM-DD).', 422, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}', $clientIp);
        }
        $userUpdates[] = 'birth_date = :birth_date';
        $userParams[':birth_date'] = $birthDate;
    }

    $effectiveNationality = strtoupper((string) ($existing['nationality'] ?? ''));
    if (array_key_exists('nationality', $input)) {
        $nationality = strtoupper(chnInputString($input, 'nationality'));
        if (!chnIsValidNationality($nationality)) {
            chnApiJsonError('VALIDATION_ERROR', 'Invalid nationality code.', 422, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}', $clientIp);
        }
        $effectiveNationality = $nationality;
        $userUpdates[] = 'nationality = :nationality';
        $userParams[':nationality'] = $nationality;
    }

    if (array_key_exists('national_id', $input)) {
        $nationalId = strtoupper(chnInputString($input, 'national_id'));
        if (!chnIsValidNationalId($nationalId, $effectiveNationality)) {
            chnApiJsonError('VALIDATION_ERROR', 'Invalid national_id.', 422, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}', $clientIp);
        }
        $normalizedNidKey = strtoupper(str_replace([' ', '-'], '', $nationalId));
        $nidCheck = $pdo->prepare(
            "SELECT user_id FROM `user`
             WHERE UPPER(REPLACE(REPLACE(national_id, ' ', ''), '-', '')) = :nid AND user_id <> :user_id
             LIMIT 1"
        );
        $nidCheck->execute([
            ':nid' => $normalizedNidKey,
            ':user_id' => (int) $existing['user_id'],
        ]);
        if ($nidCheck->fetch() !== false) {
            chnApiJsonError('CONFLICT', 'An account with this national ID already exists.', 409, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}', $clientIp);
        }
        $userUpdates[] = 'national_id = :national_id';
        $userParams[':national_id'] = $nationalId;
    }

    if (array_key_exists('phone', $input)) {
        $phone = chnNormalizePhone(chnInputString($input, 'phone'));
        if (!chnIsValidPhone($phone)) {
            chnApiJsonError('VALIDATION_ERROR', 'Invalid phone.', 422, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}', $clientIp);
        }
        $userUpdates[] = 'phone = :phone';
        $userParams[':phone'] = $phone;
    }

    $addressUpdated = false;
    $newAddress = null;
    if (array_key_exists('full_address', $input)) {
        $addr = chnInputString($input, 'full_address');
        if ($addr === '' || !chnIsValidAddress($addr)) {
            chnApiJsonError('VALIDATION_ERROR', 'Invalid full_address.', 422, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}', $clientIp);
        }
        $addressUpdated = true;
        $newAddress = $addr;
    }

    if (empty($userUpdates) && !$addressUpdated) {
        chnApiJsonError(
            'VALIDATION_ERROR',
            'No updatable demographic or address fields were provided.',
            422,
            $pdo,
            $apiAuthId,
            $method,
            '/api/v1/patients/{id}',
            $clientIp
        );
    }

    $pdo->beginTransaction();
    try {
        if (!empty($userUpdates)) {
            $updUser = $pdo->prepare('UPDATE `user` SET ' . implode(', ', $userUpdates) . ' WHERE user_id = :user_id');
            $updUser->execute($userParams);
        }
        if ($addressUpdated) {
            $updPat = $pdo->prepare('UPDATE `patient` SET full_address = :full_address WHERE patient_id = :patient_id');
            $updPat->execute([':full_address' => $newAddress, ':patient_id' => $patientId]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        chnApiJsonError('SERVER_ERROR', 'Failed to update patient record.', 500, $pdo, $apiAuthId, $method, '/api/v1/patients/{id}', $clientIp);
    }

    $stmt->execute([':patient_id' => $patientId]);
    $updated = $stmt->fetch();
    $updated['patient_id'] = (int) $updated['patient_id'];
    $updated['user_id'] = (int) $updated['user_id'];

    chnApiLogCall($pdo, $apiAuthId, $method, '/api/v1/patients/{id}', 200, 'accepted', $clientIp);
    chnApiJsonSuccess($updated);
}
