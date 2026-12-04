<?php
/**
 * Student: Get Own WSM Decision Support Results (Read-Only)
 * GET: Strictly retrieves WSM rankings and recommendation for the authenticated student.
 */

declare(strict_types=1);

require_once __DIR__ . '/../wsm/ranking.php';

requireMethods(['GET']);
$pdo = getDbConnection();
$student = getAuthenticatedStudent($pdo);
$studentId = (int)$student['id'];

try {
    // Check if data is complete and compute live WSM ranking from real DB records.
    // Persist automatically only if no saved results exist yet.
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM dss_results WHERE student_id = ?');
    $countStmt->execute([$studentId]);
    $hasSaved = ((int)$countStmt->fetchColumn()) > 0;

    $wsm = computeWsmRankingForStudent($pdo, $studentId, !$hasSaved);

    if (!$wsm['can_calculate']) {
        jsonSuccess('WSM results cannot yet be calculated.', [
            'can_calculate' => false,
            'missing'       => $wsm['missing'],
            'student'       => $student,
            'academic'      => $wsm['academic'] ?? null,
            'rankings'      => [],
            'recommended'   => [],
        ]);
    }

    $timeStmt = $pdo->prepare('SELECT MAX(calculated_at) FROM dss_results WHERE student_id = ?');
    $timeStmt->execute([$studentId]);
    $lastCalculatedAt = $timeStmt->fetchColumn() ?: null;

    $wsm['last_calculated_at'] = $lastCalculatedAt;

    jsonSuccess('Student WSM results retrieved.', $wsm);
} catch (PDOException $e) {
    error_log('[DSS Student Results Error] ' . $e->getMessage());
    jsonError('Failed to load your DSS results.', 500);
}
