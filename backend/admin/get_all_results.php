<?php
/**
 * Admin: View All Students' DSS Results
 * GET: Returns persisted WSM results across all students with summary analytics.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['GET']);
requireAdmin();

$pdo = getDbConnection();

try {
    $studentIdFilter = isset($_GET['student_id']) && $_GET['student_id'] !== ''
        ? filter_var($_GET['student_id'], FILTER_VALIDATE_INT)
        : null;
    $onlyTop = isset($_GET['only_recommended']) && $_GET['only_recommended'] === '1';

    $sql = 'SELECT r.id, r.student_id, r.specialization_id, r.final_score, r.rank_position,
                   r.is_tied, r.is_recommended, r.meets_min_gpa, r.student_gpa,
                   r.breakdown_json, r.explanation, r.calculated_at,
                   s.student_code, s.full_name, s.department, s.academic_year,
                   sp.code AS spec_code, sp.name AS spec_name, sp.min_gpa
            FROM dss_results r
            INNER JOIN students s ON s.id = r.student_id
            INNER JOIN specializations sp ON sp.id = r.specialization_id
            WHERE 1 = 1';
    $params = [];

    if ($studentIdFilter && $studentIdFilter > 0) {
        $sql .= ' AND r.student_id = ?';
        $params[] = $studentIdFilter;
    }

    if ($onlyTop) {
        $sql .= ' AND r.is_recommended = 1';
    }

    $sql .= ' ORDER BY s.full_name ASC, r.rank_position ASC, r.final_score DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['final_score'] = (float)$row['final_score'];
        $row['rank_position'] = (int)$row['rank_position'];
        $row['is_tied'] = (bool)$row['is_tied'];
        $row['is_recommended'] = (bool)$row['is_recommended'];
        $row['meets_min_gpa'] = (bool)$row['meets_min_gpa'];
        $row['breakdown'] = $row['breakdown_json'] ? json_decode($row['breakdown_json'], true) : [];
        unset($row['breakdown_json']);
    }
    unset($row);

    // Summary stats
    $totalStudents = (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
    $studentsWithResults = (int)$pdo->query('SELECT COUNT(DISTINCT student_id) FROM dss_results')->fetchColumn();
    $tiedStudents = (int)$pdo->query(
        'SELECT COUNT(DISTINCT student_id) FROM dss_results WHERE is_tied = 1 AND rank_position = 1'
    )->fetchColumn();

    $distStmt = $pdo->query(
        'SELECT sp.code, sp.name, COUNT(r.id) AS count
         FROM specializations sp
         LEFT JOIN dss_results r ON r.specialization_id = sp.id AND r.is_recommended = 1
         GROUP BY sp.id, sp.code, sp.name
         ORDER BY count DESC, sp.code ASC'
    );

    jsonSuccess('All DSS results loaded.', [
        'results' => $rows,
        'summary' => [
            'total_students'        => $totalStudents,
            'students_with_results' => $studentsWithResults,
            'students_without_results' => max(0, $totalStudents - $studentsWithResults),
            'top_rank_ties'         => $tiedStudents,
            'distribution'          => $distStmt->fetchAll(),
        ],
    ]);
} catch (PDOException $e) {
    error_log('[DSS Get All Results Error] ' . $e->getMessage());
    jsonError('Failed to retrieve DSS results.', 500);
}
