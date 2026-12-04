<?php
/**
 * Core Security, Session, Authorization, Validation, and Utility Functions
 */

declare(strict_types=1);

require_once __DIR__ . '/database.php';

/**
 * Starts a hardened PHP session suitable for XAMPP (HTTP) and HTTPS.
 */
function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    );

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_name('DSS_SESSION');
    session_start();
}

/**
 * Sends a JSON response and terminates execution.
 */
function sendJson(array $payload, int $statusCode = 200): void
{
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('X-Content-Type-Options: nosniff');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function jsonSuccess(string $message = 'OK', array $data = [], int $statusCode = 200): void
{
    sendJson(array_merge([
        'success' => true,
        'message' => $message,
    ], $data), $statusCode);
}

function jsonError(string $message, int $statusCode = 400, array $extra = []): void
{
    sendJson(array_merge([
        'success' => false,
        'message' => $message,
    ], $extra), $statusCode);
}

/**
 * Parses JSON request body safely, or falls back to $_POST.
 */
function getRequestData(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            jsonError('Invalid JSON request payload.', 400);
        }
        return $decoded;
    }
    return $_POST;
}

/**
 * Enforces allowed HTTP method(s).
 */
function requireMethods(array $allowed): string
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $allowedUpper = array_map('strtoupper', $allowed);
    if (!in_array($method, $allowedUpper, true)) {
        jsonError('Method not allowed.', 405);
    }
    return $method;
}

/**
 * Generates or returns the session CSRF token.
 */
function getCsrfToken(): string
{
    startSecureSession();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verifies CSRF token for state-changing requests.
 */
function requireCsrf(array $requestData = []): void
{
    startSecureSession();
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $headerToken  = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $bodyToken    = is_string($requestData['csrf_token'] ?? null) ? $requestData['csrf_token'] : '';
    $provided     = $headerToken !== '' ? $headerToken : $bodyToken;

    if ($sessionToken === '' || $provided === '' || !hash_equals($sessionToken, $provided)) {
        jsonError('Invalid or missing CSRF security token. Please refresh the page and try again.', 403);
    }
}

/**
 * Ensures the request is authenticated and the user account is still active.
 * Returns the authenticated user record.
 */
function requireLogin(): array
{
    startSecureSession();

    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        jsonError('Authentication required. Please log in.', 401);
    }

    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT id, email, role, is_active FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || (int)$user['is_active'] !== 1) {
        $_SESSION = [];
        session_destroy();
        jsonError('Your session is invalid or your account is inactive.', 401);
    }

    $_SESSION['role'] = $user['role'];
    $_SESSION['email'] = $user['email'];

    return $user;
}

/**
 * Enforces Administrator authorization.
 */
function requireAdmin(): array
{
    $user = requireLogin();
    if ($user['role'] !== 'admin') {
        jsonError('Forbidden: Administrator privileges are required.', 403);
    }
    return $user;
}

/**
 * Enforces Student authorization.
 */
function requireStudent(): array
{
    $user = requireLogin();
    if ($user['role'] !== 'student') {
        jsonError('Forbidden: Student account access only.', 403);
    }
    return $user;
}

/**
 * Retrieves the authenticated student's profile strictly from $_SESSION['user_id'].
 * Never accepts a student_id parameter from the client.
 */
function getAuthenticatedStudent(PDO $pdo): array
{
    $user = requireStudent();

    $stmt = $pdo->prepare(
        'SELECT s.id, s.user_id, s.student_code, s.full_name, s.academic_year, s.department,
                s.created_at, s.updated_at, u.email
         FROM students s
         INNER JOIN users u ON u.id = s.user_id
         WHERE s.user_id = ?
         LIMIT 1'
    );
    $stmt->execute([(int)$user['id']]);
    $student = $stmt->fetch();

    if (!$student) {
        jsonError('Student profile not found for this account.', 404);
    }

    return $student;
}

/**
 * Sanitizes trimmed string input.
 */
function cleanString($value, int $maxLength = 255): string
{
    if (!is_string($value) && !is_numeric($value)) {
        return '';
    }
    $str = trim((string)$value);
    if (mb_strlen($str, 'UTF-8') > $maxLength) {
        $str = mb_substr($str, 0, $maxLength, 'UTF-8');
    }
    return $str;
}

/**
 * Validates email address format.
 */
function isValidEmail(string $email): bool
{
    return $email !== '' && strlen($email) <= 150 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validates numeric range inclusively.
 */
function parseFloatInRange($value, float $min, float $max): ?float
{
    if ($value === null || $value === '' || !is_numeric($value)) {
        return null;
    }
    $num = (float)$value;
    if (!is_finite($num) || $num < $min || $num > $max) {
        return null;
    }
    return $num;
}

/**
 * Computes a student's real academic summary from recorded grades and subject coefficients.
 * Returns GPA (0-20 weighted average), grade count, pass count, and per-category averages.
 */
function calculateStudentAcademicSummary(PDO $pdo, int $studentId): array
{
    $stmt = $pdo->prepare(
        'SELECT g.id, g.score, g.semester, g.academic_year, g.remarks,
                sub.id AS subject_id, sub.code AS subject_code, sub.name AS subject_name,
                sub.coefficient, sub.category
         FROM grades g
         INNER JOIN subjects sub ON sub.id = g.subject_id
         WHERE g.student_id = ?
         ORDER BY g.academic_year DESC, g.semester ASC, sub.code ASC'
    );
    $stmt->execute([$studentId]);
    $grades = $stmt->fetchAll();

    $totalWeighted = 0.0;
    $totalCoeff = 0.0;
    $passedCount = 0;
    $highest = null;
    $lowest = null;
    $categoryTotals = [];

    foreach ($grades as $row) {
        $score = (float)$row['score'];
        $coeff = (float)$row['coefficient'];
        $category = $row['category'] ?: 'General';

        $totalWeighted += $score * $coeff;
        $totalCoeff += $coeff;

        if ($score >= 10.0) {
            $passedCount++;
        }
        if ($highest === null || $score > $highest) {
            $highest = $score;
        }
        if ($lowest === null || $score < $lowest) {
            $lowest = $score;
        }

        if (!isset($categoryTotals[$category])) {
            $categoryTotals[$category] = ['weighted' => 0.0, 'coeff' => 0.0, 'count' => 0];
        }
        $categoryTotals[$category]['weighted'] += $score * $coeff;
        $categoryTotals[$category]['coeff'] += $coeff;
        $categoryTotals[$category]['count'] += 1;
    }

    $gpa = $totalCoeff > 0 ? round($totalWeighted / $totalCoeff, 2) : null;

    $categoryAverages = [];
    foreach ($categoryTotals as $cat => $agg) {
        $categoryAverages[$cat] = [
            'average_20' => $agg['coeff'] > 0 ? round($agg['weighted'] / $agg['coeff'], 2) : 0.0,
            'average_10' => $agg['coeff'] > 0 ? round(($agg['weighted'] / $agg['coeff']) / 2.0, 2) : 0.0,
            'subject_count' => $agg['count'],
        ];
    }

    return [
        'grades'            => $grades,
        'grade_count'       => count($grades),
        'passed_count'      => $passedCount,
        'gpa'               => $gpa,
        'highest_grade'     => $highest !== null ? round($highest, 2) : null,
        'lowest_grade'      => $lowest !== null ? round($lowest, 2) : null,
        'category_averages' => $categoryAverages,
    ];
}
