<?php
/**
 * Session & CSRF Status Endpoint
 * GET: Returns current authentication state, CSRF token, and setup status.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['GET']);
startSecureSession();

$csrfToken = getCsrfToken();
$pdo = getDbConnection();

// Check whether at least one admin account has been initialized
$adminCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
$adminInitialized = $adminCount > 0;

if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
    jsonSuccess('Unauthenticated', [
        'authenticated'     => false,
        'admin_initialized' => $adminInitialized,
        'csrf_token'        => $csrfToken,
        'user'              => null,
    ]);
}

$stmt = $pdo->prepare('SELECT id, email, role, is_active FROM users WHERE id = ? LIMIT 1');
$stmt->execute([(int)$_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user || (int)$user['is_active'] !== 1) {
    $_SESSION = [];
    session_destroy();
    session_start();
    $csrfToken = getCsrfToken();
    jsonSuccess('Session expired', [
        'authenticated'     => false,
        'admin_initialized' => $adminInitialized,
        'csrf_token'        => $csrfToken,
        'user'              => null,
    ]);
}

$userPayload = [
    'id'    => (int)$user['id'],
    'email' => $user['email'],
    'role'  => $user['role'],
];

if ($user['role'] === 'student') {
    $stStmt = $pdo->prepare(
        'SELECT id, student_code, full_name, academic_year, department FROM students WHERE user_id = ? LIMIT 1'
    );
    $stStmt->execute([(int)$user['id']]);
    $student = $stStmt->fetch();
    if ($student) {
        $userPayload['student_id']    = (int)$student['id'];
        $userPayload['student_code']  = $student['student_code'];
        $userPayload['full_name']     = $student['full_name'];
        $userPayload['academic_year'] = $student['academic_year'];
        $userPayload['department']    = $student['department'];
    }
}

jsonSuccess('Authenticated', [
    'authenticated'     => true,
    'admin_initialized' => $adminInitialized,
    'csrf_token'        => $csrfToken,
    'user'              => $userPayload,
]);
