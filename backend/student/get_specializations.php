<?php
/**
 * Student: View Available University Specializations & Comparison Matrix (Read-Only)
 * GET: Returns available specializations, criteria, baseline scores, and student's GPA eligibility.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

requireMethods(['GET']);
$pdo = getDbConnection();
$student = getAuthenticatedStudent($pdo);

try {
    $academic = calculateStudentAcademicSummary($pdo, (int)$student['id']);
    $studentGpa = $academic['gpa'];

    $specializations = $pdo->query(
        'SELECT id, code, name, description, department, min_gpa, required_background, career_prospects
         FROM specializations
         WHERE is_available = 1
         ORDER BY code ASC'
    )->fetchAll();

    $criteria = $pdo->query(
        'SELECT id, name, description, type, weight, linked_category
         FROM criteria
         ORDER BY id ASC'
    )->fetchAll();

    $evalRows = $pdo->query(
        'SELECT specialization_id, criterion_id, score, notes
         FROM specialization_evaluations'
    )->fetchAll();

    $evalMap = [];
    foreach ($evalRows as $ev) {
        $evalMap[(int)$ev['specialization_id']][(int)$ev['criterion_id']] = [
            'score' => (float)$ev['score'],
            'notes' => $ev['notes'],
        ];
    }

    foreach ($specializations as &$sp) {
        $spId = (int)$sp['id'];
        $minGpa = (float)$sp['min_gpa'];
        $sp['min_gpa'] = round($minGpa, 2);
        $sp['meets_min_gpa'] = $studentGpa !== null ? ($studentGpa >= $minGpa) : null;
        $sp['criterion_scores'] = [];
        foreach ($criteria as $cr) {
            $crId = (int)$cr['id'];
            $sp['criterion_scores'][$crId] = $evalMap[$spId][$crId] ?? null;
        }
    }
    unset($sp);

    jsonSuccess('Available specializations retrieved.', [
        'student_gpa'     => $studentGpa,
        'specializations' => $specializations,
        'criteria'        => $criteria,
    ]);
} catch (PDOException $e) {
    error_log('[DSS Student Specializations Error] ' . $e->getMessage());
    jsonError('Failed to load specializations.', 500);
}
