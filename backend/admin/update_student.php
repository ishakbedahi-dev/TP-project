<?php
/**
 * Admin: Update Student Information & Optional Password Reset
 * POST: Updates student profile, email, active status, and optionally resets password.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['POST']);
requireAdmin();

$data = getRequestData();
requireCsrf($data);

$studentId    = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
$studentCode  = cleanString($data['student_code'] ?? '', 30);
$fullName     = cleanString($data['full_name'] ?? '', 120);
$email        = strtolower(cleanString($data['email'] ?? '', 150));
$academicYear = cleanString($data['academic_year'] ?? '', 50);
$department   = cleanString($data['department'] ?? '', 100);
$isActive     = isset($data['is_active']) ? ((int)$data['is_active'] === 1 ? 1 : 0) : 1;
$newPassword  = is_string($data['password'] ?? null) ? $data['password'] : '';

if (!$studentId || $studentId <= 0) {
    jsonError('Valid student ID is required.', 400);
}

if ($studentCode === '' || $fullName === '' || $email === '' || $academicYear === '' || $department === '') {
    jsonError('All required student fields must be completed.', 400);
}

if (!preg_match('/^[A-Za-z0-9_-]{3,30}$/', $studentCode)) {
    jsonError('Student ID must be 3-30 characters and contain only letters, numbers, hyphens, or underscores.', 400);
}

if (!isValidEmail($email)) {
    jsonError('Please enter a valid email address.', 400);
}

if ($newPassword !== '' && strlen($newPassword) < 8) {
    jsonError('New password must be at least 8 characters long.', 400);
}

$pdo = getDbConnection();

try {
    $pdo->beginTransaction();

    $findStmt = $pdo->prepare('SELECT id, user_id FROM students WHERE id = ? LIMIT 1');
    $findStmt->execute([$studentId]);
    $existing = $findStmt->fetch();

    if (!$existing) {
        $pdo->rollBack();
        jsonError('Student record not found.', 404);
    }

    $userId = (int)$existing['user_id'];

    $dupEmail = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
    $dupEmail->execute([$email, $userId]);
    if ($dupEmail->fetch()) {
        $pdo->rollBack();
        jsonError('Another account already uses this email address.', 409);
    }

    $dupCode = $pdo->prepare('SELECT id FROM students WHERE student_code = ? AND id <> ? LIMIT 1');
    $dupCode->execute([$studentCode, $studentId]);
    if ($dupCode->fetch()) {
        $pdo->rollBack();
        jsonError('Another student already has this Student ID.', 409);
    }

    if ($newPassword !== '') {
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $uStmt = $pdo->prepare('UPDATE users SET email = ?, password_hash = ?, is_active = ? WHERE id = ?');
        $uStmt->execute([$email, $hash, $isActive, $userId]);
    } else {
        $uStmt = $pdo->prepare('UPDATE users SET email = ?, is_active = ? WHERE id = ?');
        $uStmt->execute([$email, $isActive, $userId]);
    }

    $sStmt = $pdo->prepare(
        'UPDATE students SET student_code = ?, full_name = ?, academic_year = ?, department = ? WHERE id = ?'
    );
    $sStmt->execute([$studentCode, $fullName, $academicYear, $department, $studentId]);

    $pdo->commit();

    jsonSuccess('Student updated successfully.');
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[DSS Update Student Error] ' . $e->getMessage());
    jsonError('Failed to update student record.', 500);
}
