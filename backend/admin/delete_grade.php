<?php
/**
 * Admin: Delete Student Grade
 * POST: Removes a grade record by ID.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['POST']);
requireAdmin();

$data = getRequestData();
requireCsrf($data);

$gradeId = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
if (!$gradeId || $gradeId <= 0) {
    jsonError('Valid grade ID is required.', 400);
}

$pdo = getDbConnection();

try {
    $stmt = $pdo->prepare('DELETE FROM grades WHERE id = ?');
    $stmt->execute([$gradeId]);

    if ($stmt->rowCount() === 0) {
        jsonError('Grade record not found.', 404);
    }

    jsonSuccess('Grade deleted successfully.');
} catch (PDOException $e) {
    error_log('[DSS Delete Grade Error] ' . $e->getMessage());
    jsonError('Failed to delete grade.', 500);
}
