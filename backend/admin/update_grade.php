<?php
/**
 * Admin: Update Existing Student Grade
 * POST: Modifies score (0-20), semester, academic_year, or remarks for a grade ID.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['POST']);
requireAdmin();

$data = getRequestData();
requireCsrf($data);

$gradeId      = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
$score        = parseFloatInRange($data['score'] ?? null, 0.0, 20.0);
$semester     = cleanString($data['semester'] ?? 'S1', 20) ?: 'S1';
$academicYear = cleanString($data['academic_year'] ?? '2025-2026', 20) ?: '2025-2026';
$remarks      = cleanString($data['remarks'] ?? '', 255);

if (!$gradeId || $gradeId <= 0) {
    jsonError('Valid grade ID is required.', 400);
}

if ($score === null) {
    jsonError('Grade score must be a valid number between 0.00 and 20.00.', 400);
}

$pdo = getDbConnection();

try {
    $find = $pdo->prepare('SELECT id, student_id, subject_id FROM grades WHERE id = ? LIMIT 1');
    $find->execute([$gradeId]);
    $existing = $find->fetch();

    if (!$existing) {
        jsonError('Grade record not found.', 404);
    }

    $dup = $pdo->prepare(
        'SELECT id FROM grades
         WHERE student_id = ? AND subject_id = ? AND semester = ? AND academic_year = ? AND id <> ?
         LIMIT 1'
    );
    $dup->execute([
        (int)$existing['student_id'],
        (int)$existing['subject_id'],
        $semester,
        $academicYear,
        $gradeId,
    ]);
    if ($dup->fetch()) {
        jsonError('Another grade already exists for this subject in the selected semester and year.', 409);
    }

    $stmt = $pdo->prepare(
        'UPDATE grades SET score = ?, semester = ?, academic_year = ?, remarks = ? WHERE id = ?'
    );
    $stmt->execute([round($score, 2), $semester, $academicYear, $remarks ?: null, $gradeId]);

    jsonSuccess('Grade updated successfully.');
} catch (PDOException $e) {
    error_log('[DSS Update Grade Error] ' . $e->getMessage());
    jsonError('Failed to update grade.', 500);
}
