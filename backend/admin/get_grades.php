<?php
/**
 * Admin: Retrieve Student Grades
 * GET: Returns grades for a specific student (?student_id=X) or overview of all grades.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['GET']);
requireAdmin();

$pdo = getDbConnection();

try {
    $subjects = $pdo->query(
        'SELECT id, code, name, coefficient, category FROM subjects ORDER BY code ASC'
    )->fetchAll();

    if (isset($_GET['student_id']) && $_GET['student_id'] !== '') {
        $studentId = filter_var($_GET['student_id'], FILTER_VALIDATE_INT);
        if (!$studentId || $studentId <= 0) {
            jsonError('Invalid student ID.', 400);
        }

        $stStmt = $pdo->prepare(
            'SELECT s.id, s.student_code, s.full_name, s.academic_year, s.department, u.email
             FROM students s
             INNER JOIN users u ON u.id = s.user_id
             WHERE s.id = ? LIMIT 1'
        );
        $stStmt->execute([$studentId]);
        $student = $stStmt->fetch();

        if (!$student) {
            jsonError('Student not found.', 404);
        }

        $summary = calculateStudentAcademicSummary($pdo, $studentId);

        jsonSuccess('Student grades retrieved.', [
            'student'           => $student,
            'grades'            => $summary['grades'],
            'gpa'               => $summary['gpa'],
            'grade_count'       => $summary['grade_count'],
            'passed_count'      => $summary['passed_count'],
            'category_averages' => $summary['category_averages'],
            'subjects'          => $subjects,
        ]);
    }

    // Overview across all students if no specific student_id is selected
    $stmt = $pdo->query(
        'SELECT g.id, g.student_id, g.subject_id, g.score, g.semester, g.academic_year, g.remarks, g.updated_at,
                s.student_code, s.full_name,
                sub.code AS subject_code, sub.name AS subject_name, sub.coefficient, sub.category
         FROM grades g
         INNER JOIN students s ON s.id = g.student_id
         INNER JOIN subjects sub ON sub.id = g.subject_id
         ORDER BY s.full_name ASC, g.academic_year DESC, g.semester ASC, sub.code ASC'
    );

    jsonSuccess('All student grades retrieved.', [
        'grades'   => $stmt->fetchAll(),
        'subjects' => $subjects,
    ]);
} catch (PDOException $e) {
    error_log('[DSS Admin Get Grades Error] ' . $e->getMessage());
    jsonError('Failed to retrieve grades.', 500);
}
