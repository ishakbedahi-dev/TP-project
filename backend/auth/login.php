<?php
/**
 * User Login Endpoint
 * POST: Authenticates Admin or Student using email + password_verify().
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['POST']);
$data = getRequestData();
requireCsrf($data);

$email    = strtolower(cleanString($data['email'] ?? '', 150));
$password = is_string($data['password'] ?? null) ? $data['password'] : '';

if (!isValidEmail($email) || $password === '') {
    jsonError('Please provide a valid email address and password.', 400);
}

$pdo = getDbConnection();

try {
    $stmt = $pdo->prepare(
        'SELECT id, email, password_hash, role, is_active FROM users WHERE email = ? LIMIT 1'
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        jsonError('Invalid email or password.', 401);
    }

    if ((int)$user['is_active'] !== 1) {
        jsonError('This account has been deactivated. Please contact the administrator.', 403);
    }

    // Prevent session fixation attacks
    session_regenerate_id(true);

    $_SESSION['user_id']    = (int)$user['id'];
    $_SESSION['role']       = $user['role'];
    $_SESSION['email']      = $user['email'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $redirect = $user['role'] === 'admin'
        ? 'admin/dashboard.html'
        : 'student/dashboard.html';

    jsonSuccess('Login successful.', [
        'role'       => $user['role'],
        'redirect'   => $redirect,
        'csrf_token' => $_SESSION['csrf_token'],
    ]);
} catch (PDOException $e) {
    error_log('[DSS Login Error] ' . $e->getMessage());
    jsonError('Unable to complete login at this time.', 500);
}
