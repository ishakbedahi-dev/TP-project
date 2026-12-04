<?php
/**
 * Admin: Add Student Grade
 * POST: Adds a grade on the 0.00 - 20.00 university scale for a student and subject.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['POST']);
requireAdmin();

$data = getRequestData();
requireCsrf($data);

$studentId    = filter_var($data['student_id'] ?? null, FILTER_VALIDATE_INT);
$subjectId    = filter_var($data['subject_id'] ?? null, FILTER_VALIDATE_INT);
$score        = parseFloatInRange($data['score'] ?? null, 0.0, 20.0);
$semester     = cleanString($data['semester'] ?? 'S1', 20) ?: 'S1';
$academicYear = cleanString($data['academic_year'] ?? '2025-2026', 20) ?: '2025-2026';
$remarks      = cleanString($data['remarks'] ?? '', 255);

if (!$studentId || $studentId <= 0 || !$subjectId || $subjectId <= 0) {
    jsonError('Valid student and subject selections are required.', 400);
}

if ($score === null) {
    jsonError('Grade score must be a valid number between 0.00 and 20.00.', 400);
}

$pdo = getDbConnection();

try {
    $stCheck = $pdo->prepare('SELECT id FROM students WHERE id = ? LIMIT 1');
    $stCheck->execute([$studentId]);
    if (!$stCheck->fetch()) {
        jsonError('Selected student does not exist.', 404);
    }

    $subCheck = $pdo->prepare('SELECT id FROM subjects WHERE id = ? LIMIT 1');
    $subCheck->execute([$subjectId]);
    if (!$subCheck->fetch()) {
        jsonError('Selected subject does not exist.', 404);
    }

    $dupCheck = $pdo->prepare(
        'SELECT id FROM grades WHERE student_id = ? AND subject_id = ? AND semester = ? AND academic_year = ? LIMIT 1'
    );
    $dupCheck->execute([$studentId, $subjectId, $semester, $academicYear]);
    if ($dupCheck->fetch()) {
        jsonError('A grade for this student, subject, semester, and academic year already exists. Edit the existing grade instead.', 409);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO grades (student_id, subject_id, score, semester, academic_year, remarks)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$studentId, $subjectId, round($score, 2), $semester, $academicYear, $remarks ?: null]);

    jsonSuccess('Grade recorded successfully.', [
        'id' => (int)$pdo->lastInsertId(),
    ], 201);
} catch (PDOException $e) {
    error_log('[DSS Add Grade Error] ' . $e->getMessage());
    jsonError('Failed to record grade.', 500);
}
