<?php
/**
 * Admin: Retrieve Students
 * GET: Returns a single student (?id=X) or searchable/filterable list of all students.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['GET']);
requireAdmin();

$pdo = getDbConnection();

try {
    if (isset($_GET['id']) && $_GET['id'] !== '') {
        $studentId = filter_var($_GET['id'], FILTER_VALIDATE_INT);
        if (!$studentId || $studentId <= 0) {
            jsonError('Invalid student ID.', 400);
        }

        $stmt = $pdo->prepare(
            'SELECT s.id, s.user_id, s.student_code, s.full_name, s.academic_year, s.department,
                    s.created_at, s.updated_at, u.email, u.is_active
             FROM students s
             INNER JOIN users u ON u.id = s.user_id
             WHERE s.id = ?
             LIMIT 1'
        );
        $stmt->execute([$studentId]);
        $student = $stmt->fetch();

        if (!$student) {
            jsonError('Student not found.', 404);
        }

        $summary = calculateStudentAcademicSummary($pdo, (int)$student['id']);
        $student['gpa'] = $summary['gpa'];
        $student['grade_count'] = $summary['grade_count'];

        jsonSuccess('Student retrieved.', [
            'student' => $student,
            'academic_summary' => $summary,
        ]);
    }

    $search       = cleanString($_GET['search'] ?? '', 120);
    $department   = cleanString($_GET['department'] ?? '', 100);
    $academicYear = cleanString($_GET['academic_year'] ?? '', 50);
    $status       = cleanString($_GET['status'] ?? '', 20);

    $sql = 'SELECT s.id, s.user_id, s.student_code, s.full_name, s.academic_year, s.department,
                   s.created_at, u.email, u.is_active,
                   COUNT(g.id) AS grade_count,
                   ROUND(SUM(g.score * sub.coefficient) / NULLIF(SUM(sub.coefficient), 0), 2) AS gpa,
                   (SELECT COUNT(*) FROM dss_results r WHERE r.student_id = s.id) AS results_count
            FROM students s
            INNER JOIN users u ON u.id = s.user_id
            LEFT JOIN grades g ON g.student_id = s.id
            LEFT JOIN subjects sub ON sub.id = g.subject_id
            WHERE 1 = 1';
    $params = [];

    if ($search !== '') {
        $sql .= ' AND (s.student_code LIKE ? OR s.full_name LIKE ? OR u.email LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    if ($department !== '') {
        $sql .= ' AND s.department = ?';
        $params[] = $department;
    }

    if ($academicYear !== '') {
        $sql .= ' AND s.academic_year = ?';
        $params[] = $academicYear;
    }

    if ($status === 'active') {
        $sql .= ' AND u.is_active = 1';
    } elseif ($status === 'inactive') {
        $sql .= ' AND u.is_active = 0';
    }

    $sql .= ' GROUP BY s.id, s.user_id, s.student_code, s.full_name, s.academic_year, s.department, s.created_at, u.email, u.is_active
              ORDER BY s.created_at DESC, s.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();

    $departments = $pdo->query('SELECT DISTINCT department FROM students ORDER BY department ASC')->fetchAll(PDO::FETCH_COLUMN);
    $years       = $pdo->query('SELECT DISTINCT academic_year FROM students ORDER BY academic_year ASC')->fetchAll(PDO::FETCH_COLUMN);

    jsonSuccess('Students retrieved.', [
        'students'    => $students,
        'departments' => $departments,
        'years'       => $years,
    ]);
} catch (PDOException $e) {
    error_log('[DSS Get Students Error] ' . $e->getMessage());
    jsonError('Failed to retrieve students.', 500);
}
