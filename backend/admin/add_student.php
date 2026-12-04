<?php
/**
 * Admin: Create Student Account
 * POST: Creates user (role='student') + linked student profile inside a transaction.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['POST']);
requireAdmin();

$data = getRequestData();
requireCsrf($data);

$studentCode  = cleanString($data['student_code'] ?? '', 30);
$fullName     = cleanString($data['full_name'] ?? '', 120);
$email        = strtolower(cleanString($data['email'] ?? '', 150));
$academicYear = cleanString($data['academic_year'] ?? '', 50);
$department   = cleanString($data['department'] ?? '', 100);
$password     = is_string($data['password'] ?? null) ? $data['password'] : '';

if ($studentCode === '' || $fullName === '' || $email === '' || $academicYear === '' || $department === '') {
    jsonError('All student fields (Student ID, Full Name, Email, Academic Year, Department) are required.', 400);
}

if (!preg_match('/^[A-Za-z0-9_-]{3,30}$/', $studentCode)) {
    jsonError('Student ID must be 3-30 characters and contain only letters, numbers, hyphens, or underscores.', 400);
}

if (!isValidEmail($email)) {
    jsonError('Please enter a valid student email address.', 400);
}

if (strlen($password) < 8) {
    jsonError('Initial password must be at least 8 characters long.', 400);
}

$pdo = getDbConnection();

try {
    $pdo->beginTransaction();

    $dupEmail = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $dupEmail->execute([$email]);
    if ($dupEmail->fetch()) {
        $pdo->rollBack();
        jsonError('A user account with this email already exists.', 409);
    }

    $dupCode = $pdo->prepare('SELECT id FROM students WHERE student_code = ? LIMIT 1');
    $dupCode->execute([$studentCode]);
    if ($dupCode->fetch()) {
        $pdo->rollBack();
        jsonError('A student with this Student ID already exists.', 409);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $userStmt = $pdo->prepare(
        "INSERT INTO users (email, password_hash, role, is_active) VALUES (?, ?, 'student', 1)"
    );
    $userStmt->execute([$email, $passwordHash]);
    $userId = (int)$pdo->lastInsertId();

    $studentStmt = $pdo->prepare(
        'INSERT INTO students (user_id, student_code, full_name, academic_year, department)
         VALUES (?, ?, ?, ?, ?)'
    );
    $studentStmt->execute([$userId, $studentCode, $fullName, $academicYear, $department]);
    $studentId = (int)$pdo->lastInsertId();

    $pdo->commit();

    jsonSuccess('Student account created successfully.', [
        'student' => [
            'id'            => $studentId,
            'user_id'       => $userId,
            'student_code'  => $studentCode,
            'full_name'     => $fullName,
            'email'         => $email,
            'academic_year' => $academicYear,
            'department'    => $department,
            'is_active'     => 1,
        ],
    ], 201);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[DSS Add Student Error] ' . $e->getMessage());
    jsonError('Unable to create student account.', 500);
}
