<?php
/**
 * Student: Get Own Academic Grades (Read-Only)
 * GET: Strictly returns grades for the authenticated session student.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['GET']);
$pdo = getDbConnection();
$student = getAuthenticatedStudent($pdo);

try {
    $academic = calculateStudentAcademicSummary($pdo, (int)$student['id']);

    jsonSuccess('Student grades retrieved.', [
        'student' => [
            'student_code'  => $student['student_code'],
            'full_name'     => $student['full_name'],
            'academic_year' => $student['academic_year'],
            'department'    => $student['department'],
        ],
        'academic' => $academic,
    ]);
} catch (PDOException $e) {
    error_log('[DSS Student Grades Error] ' . $e->getMessage());
    jsonError('Failed to load your grades.', 500);
}
