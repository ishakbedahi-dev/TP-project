<?php
/**
 * Student: Get Personal Profile & Academic Summary
 * GET: Strictly returns data for the authenticated session student.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['GET']);
$pdo = getDbConnection();
$student = getAuthenticatedStudent($pdo);

try {
    $academic = calculateStudentAcademicSummary($pdo, (int)$student['id']);

    $recStmt = $pdo->prepare(
        'SELECT r.specialization_id, r.final_score, r.rank_position, r.is_tied,
                r.is_recommended, r.meets_min_gpa, r.explanation, r.calculated_at,
                sp.code AS spec_code, sp.name AS spec_name, sp.department AS spec_department
         FROM dss_results r
         INNER JOIN specializations sp ON sp.id = r.specialization_id
         WHERE r.student_id = ?
         ORDER BY r.rank_position ASC, r.final_score DESC'
    );
    $recStmt->execute([(int)$student['id']]);
    $savedResults = $recStmt->fetchAll();

    foreach ($savedResults as &$row) {
        $row['final_score'] = (float)$row['final_score'];
        $row['score_percent'] = round($row['final_score'] * 100, 2);
        $row['rank_position'] = (int)$row['rank_position'];
        $row['is_tied'] = (bool)$row['is_tied'];
        $row['is_recommended'] = (bool)$row['is_recommended'];
        $row['meets_min_gpa'] = (bool)$row['meets_min_gpa'];
    }
    unset($row);

    jsonSuccess('Student profile loaded.', [
        'profile'       => $student,
        'academic'      => $academic,
        'saved_results' => $savedResults,
    ]);
} catch (PDOException $e) {
    error_log('[DSS Student Profile Error] ' . $e->getMessage());
    jsonError('Failed to load your profile.', 500);
}
