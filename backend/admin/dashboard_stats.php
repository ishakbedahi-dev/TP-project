<?php
/**
 * Admin Dashboard Statistics Endpoint
 * GET: Returns system-wide counts, completion metrics, and summary statistics.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['GET']);
requireAdmin();

$pdo = getDbConnection();

try {
    $totalStudents = (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
    $activeStudents = (int)$pdo->query(
        "SELECT COUNT(*) FROM students s INNER JOIN users u ON u.id = s.user_id WHERE u.is_active = 1"
    )->fetchColumn();

    $totalSpecializations = (int)$pdo->query('SELECT COUNT(*) FROM specializations')->fetchColumn();
    $availableSpecializations = (int)$pdo->query(
        'SELECT COUNT(*) FROM specializations WHERE is_available = 1'
    )->fetchColumn();

    $totalSubjects = (int)$pdo->query('SELECT COUNT(*) FROM subjects')->fetchColumn();
    $totalGrades = (int)$pdo->query('SELECT COUNT(*) FROM grades')->fetchColumn();
    $totalCriteria = (int)$pdo->query('SELECT COUNT(*) FROM criteria')->fetchColumn();
    $weightSum = (float)$pdo->query('SELECT COALESCE(SUM(weight), 0) FROM criteria')->fetchColumn();

    $completedEvaluations = (int)$pdo->query('SELECT COUNT(*) FROM specialization_evaluations')->fetchColumn();
    $expectedEvaluations = $totalSpecializations * $totalCriteria;

    $studentsEvaluatedDss = (int)$pdo->query(
        'SELECT COUNT(DISTINCT student_id) FROM dss_results'
    )->fetchColumn();

    // Recommendation distribution across students
    $distStmt = $pdo->query(
        'SELECT sp.code, sp.name, COUNT(r.id) AS recommended_count
         FROM specializations sp
         LEFT JOIN dss_results r
           ON r.specialization_id = sp.id AND r.is_recommended = 1
         GROUP BY sp.id, sp.code, sp.name
         ORDER BY recommended_count DESC, sp.code ASC'
    );
    $recommendationDistribution = $distStmt->fetchAll();

    // Recent 5 students
    $recentStmt = $pdo->query(
        'SELECT s.id, s.student_code, s.full_name, s.department, s.academic_year, u.email, u.is_active, s.created_at
         FROM students s
         INNER JOIN users u ON u.id = s.user_id
         ORDER BY s.created_at DESC
         LIMIT 5'
    );
    $recentStudents = $recentStmt->fetchAll();

    jsonSuccess('Dashboard statistics loaded.', [
        'stats' => [
            'total_students'            => $totalStudents,
            'active_students'           => $activeStudents,
            'total_specializations'     => $totalSpecializations,
            'available_specializations' => $availableSpecializations,
            'total_subjects'            => $totalSubjects,
            'total_grades'              => $totalGrades,
            'total_criteria'            => $totalCriteria,
            'criteria_weight_sum'       => round($weightSum, 4),
            'completed_evaluations'     => $completedEvaluations,
            'expected_evaluations'      => $expectedEvaluations,
            'students_with_results'     => $studentsEvaluatedDss,
        ],
        'recommendation_distribution' => $recommendationDistribution,
        'recent_students'             => $recentStudents,
    ]);
} catch (PDOException $e) {
    error_log('[DSS Admin Dashboard Error] ' . $e->getMessage());
    jsonError('Failed to load dashboard statistics.', 500);
}
