<?php
/**
 * Database Configuration (PHP PDO for MySQL / XAMPP)
 *
 * Credentials default to standard local XAMPP configuration and may be
 * overridden via environment variables for deployment flexibility.
 */

declare(strict_types=1);

define('DB_HOST', getenv('DSS_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DSS_DB_PORT') ?: '3306');
define('DB_NAME', getenv('DSS_DB_NAME') ?: 'dss_specialization');
define('DB_USER', getenv('DSS_DB_USER') ?: 'root');
define('DB_PASS', getenv('DSS_DB_PASS') !== false ? getenv('DSS_DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Returns a shared PDO database connection instance.
 */
function getDbConnection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        return $pdo;
    } catch (PDOException $e) {
        error_log('[DSS DB Connection Error] ' . $e->getMessage());
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'success' => false,
            'message' => 'Database connection failed. Please ensure MySQL is running and the database is imported.'
        ]);
        exit;
    }
}
