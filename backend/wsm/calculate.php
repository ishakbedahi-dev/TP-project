<?php
/**
 * WSM Calculation & Persistence Endpoint
 * POST:
 *  - Admin: Calculates and saves WSM rankings for one student (student_id) or all students (mode='all').
 *  - Student: Calculates and saves WSM rankings strictly for the authenticated session student.
 */

declare(strict_types=1);

require_once __DIR__ . '/ranking.php';

requireMethods(['POST']);
$user = requireLogin();

$data = getRequestData();
requireCsrf($data);

$pdo = getDbConnection();

try {
    if ($user['role'] === 'admin') {
        $mode = cleanString($data['mode'] ?? 'single', 20);

        if ($mode === 'all') {
            $students = $pdo->query('SELECT id, student_code, full_name FROM students ORDER BY full_name ASC')->fetchAll();
            if (count($students) === 0) {
                jsonError('No registered students found to evaluate.', 404);
            }

            $succeeded = [];
            $skipped = [];

            foreach ($students as $st) {
                $res = computeWsmRankingForStudent($pdo, (int)$st['id'], true);
                if ($res['can_calculate']) {
                    $succeeded[] = [
                        'student_id'   => (int)$st['id'],
                        'student_code' => $st['student_code'],
                        'full_name'    => $st['full_name'],
                        'top_choice'   => $res['recommended'][0]['name'] ?? null,
                        'top_score'    => $res['recommended'][0]['score_percent'] ?? null,
                    ];
                } else {
                    $skipped[] = [
                        'student_id'   => (int)$st['id'],
                        'student_code' => $st['student_code'],
                        'full_name'    => $st['full_name'],
                        'reasons'      => $res['missing'],
                    ];
                }
            }

            jsonSuccess(
                sprintf(
                    'Batch WSM calculation complete: %d student(s) evaluated, %d skipped due to incomplete data.',
                    count($succeeded),
                    count($skipped)
                ),
                [
                    'evaluated_count' => count($succeeded),
                    'skipped_count'   => count($skipped),
                    'evaluated'       => $succeeded,
                    'skipped'         => $skipped,
                ]
            );
        }

        $studentId = filter_var($data['student_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$studentId || $studentId <= 0) {
            jsonError('Valid student_id is required for single-student calculation.', 400);
        }

        $result = computeWsmRankingForStudent($pdo, $studentId, true);
        if (!$result['can_calculate']) {
            jsonError(
                'Cannot calculate WSM ranking: ' . implode(' ', $result['missing']),
                422,
                ['missing' => $result['missing'], 'can_calculate' => false]
            );
        }

        jsonSuccess('WSM ranking calculated and saved successfully.', $result);
    }

    // Student role: strictly use authenticated session's student record
    $student = getAuthenticatedStudent($pdo);
    $result = computeWsmRankingForStudent($pdo, (int)$student['id'], true);

    if (!$result['can_calculate']) {
        jsonError(
            'Cannot calculate your WSM results yet: ' . implode(' ', $result['missing']),
            422,
            ['missing' => $result['missing'], 'can_calculate' => false]
        );
    }

    jsonSuccess('Your WSM specialization ranking has been calculated.', $result);
} catch (PDOException $e) {
    error_log('[DSS WSM Calculate Error] ' . $e->getMessage());
    jsonError('An error occurred while calculating WSM rankings.', 500);
}
