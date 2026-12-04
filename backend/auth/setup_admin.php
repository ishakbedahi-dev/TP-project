<?php
/**
 * One-Time Initial Administrator Setup Script
 *
 * SECURITY:
 * - Only operates when ZERO admin accounts exist in the database.
 * - Once an admin account is created, all requests to create another admin
 *   via this script are permanently rejected (403 Forbidden).
 * - Administrators should also remove or restrict this file after setup.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

$method = requireMethods(['GET', 'POST']);
$pdo = getDbConnection();

if ($method === 'GET') {
    startSecureSession();
    $count = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    jsonSuccess('Setup status retrieved.', [
        'admin_exists' => $count > 0,
        'csrf_token'   => getCsrfToken(),
    ]);
}

$data = getRequestData();
requireCsrf($data);

$email           = strtolower(cleanString($data['email'] ?? '', 150));
$password        = is_string($data['password'] ?? null) ? $data['password'] : '';
$confirmPassword = is_string($data['confirm_password'] ?? null) ? $data['confirm_password'] : '';

if (!isValidEmail($email)) {
    jsonError('Please enter a valid administrator email address.', 400);
}

if (strlen($password) < 8) {
    jsonError('Administrator password must be at least 8 characters long.', 400);
}

if ($password !== $confirmPassword) {
    jsonError('Password and confirmation password do not match.', 400);
}

try {
    $pdo->beginTransaction();

    // Lock check inside transaction to prevent race-condition double creation
    $countStmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' FOR UPDATE");
    $adminCount = (int)$countStmt->fetchColumn();

    if ($adminCount > 0) {
        $pdo->rollBack();
        jsonError('Setup is locked: an administrator account already exists.', 403);
    }

    $dupStmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $dupStmt->execute([$email]);
    if ($dupStmt->fetch()) {
        $pdo->rollBack();
        jsonError('An account with this email already exists.', 409);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $insert = $pdo->prepare(
        "INSERT INTO users (email, password_hash, role, is_active) VALUES (?, ?, 'admin', 1)"
    );
    $insert->execute([$email, $hash]);

    $pdo->commit();

    jsonSuccess('Administrator account created successfully. Please remove or disable setup_admin.php after verification.', [
        'redirect' => 'login.html',
    ], 201);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[DSS Setup Admin Error] ' . $e->getMessage());
    jsonError('Failed to initialize administrator account.', 500);
}
