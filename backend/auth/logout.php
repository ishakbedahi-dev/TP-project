<?php
/**
 * User Logout Endpoint
 * POST: Destroys the active PHP session and invalidates the session cookie.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['POST']);
$data = getRequestData();
requireCsrf($data);

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

jsonSuccess('Logged out successfully.', [
    'redirect' => 'login.html',
]);
