<?php
/**
 * Admin: Delete Student Account
 * POST: Deletes the student's user account (cascading to student profile, grades, and results).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['POST']);
requireAdmin();

$data = getRequestData();
requireCsrf($data);

$studentId = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
if (!$studentId || $studentId <= 0) {
    jsonError('Valid student ID is required.', 400);
}

$pdo = getDbConnection();

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT user_id, full_name FROM students WHERE id = ? LIMIT 1');
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();

    if (!$student) {
        $pdo->rollBack();
        jsonError('Student not found.', 404);
    }

    // Deleting the user cascades to students, grades, student_evaluations, and dss_results
    $delStmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'student'");
    $delStmt->execute([(int)$student['user_id']]);

    $pdo->commit();

    jsonSuccess('Student account and associated academic records deleted successfully.');
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[DSS Delete Student Error] ' . $e->getMessage());
    jsonError('Failed to delete student account.', 500);
}
