<?php
/**
 * Admin: Manage Specialization Evaluations (1 to 10 scale)
 * GET: Returns specializations, criteria, baseline matrix, and optional student overrides.
 * POST: Saves baseline matrix entries or student-specific evaluation overrides.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

$method = requireMethods(['GET', 'POST']);
requireAdmin();

$pdo = getDbConnection();

if ($method === 'GET') {
    try {
        $specializations = $pdo->query(
            'SELECT id, code, name, is_available FROM specializations ORDER BY code ASC'
        )->fetchAll();

        $criteria = $pdo->query(
            'SELECT id, name, type, weight, linked_category FROM criteria ORDER BY id ASC'
        )->fetchAll();

        $baseline = $pdo->query(
            'SELECT id, specialization_id, criterion_id, score, notes, updated_at
             FROM specialization_evaluations'
        )->fetchAll();

        $studentOverrides = [];
        $studentId = isset($_GET['student_id']) && $_GET['student_id'] !== ''
            ? filter_var($_GET['student_id'], FILTER_VALIDATE_INT)
            : null;

        if ($studentId && $studentId > 0) {
            $ovStmt = $pdo->prepare(
                'SELECT id, student_id, specialization_id, criterion_id, score, notes, updated_at
                 FROM student_evaluations
                 WHERE student_id = ?'
            );
            $ovStmt->execute([$studentId]);
            $studentOverrides = $ovStmt->fetchAll();
        }

        jsonSuccess('Evaluations loaded.', [
            'specializations'   => $specializations,
            'criteria'          => $criteria,
            'baseline'          => $baseline,
            'student_overrides' => $studentOverrides,
        ]);
    } catch (PDOException $e) {
        error_log('[DSS Get Evaluations Error] ' . $e->getMessage());
        jsonError('Failed to load specialization evaluations.', 500);
    }
}

$data = getRequestData();
requireCsrf($data);
$action = cleanString($data['action'] ?? 'save_baseline', 40);

try {
    if ($action === 'save_baseline') {
        $entries = $data['entries'] ?? null;
        if (!is_array($entries) || count($entries) === 0) {
            jsonError('No evaluation entries provided.', 400);
        }

        $pdo->beginTransaction();

        $upsert = $pdo->prepare(
            'INSERT INTO specialization_evaluations (specialization_id, criterion_id, score, notes)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE score = VALUES(score), notes = VALUES(notes)'
        );

        $savedCount = 0;
        foreach ($entries as $entry) {
            $specId = filter_var($entry['specialization_id'] ?? null, FILTER_VALIDATE_INT);
            $critId = filter_var($entry['criterion_id'] ?? null, FILTER_VALIDATE_INT);
            $score  = parseFloatInRange($entry['score'] ?? null, 1.0, 10.0);
            $notes  = cleanString($entry['notes'] ?? '', 255);

            if (!$specId || !$critId || $score === null) {
                $pdo->rollBack();
                jsonError('All evaluation scores must be between 1.00 and 10.00.', 400);
            }

            $upsert->execute([$specId, $critId, round($score, 2), $notes ?: null]);
            $savedCount++;
        }

        $pdo->commit();
        jsonSuccess("Saved {$savedCount} baseline specialization evaluation(s) successfully.");
    }

    if ($action === 'save_student_override') {
        $studentId = filter_var($data['student_id'] ?? null, FILTER_VALIDATE_INT);
        $entries   = $data['entries'] ?? null;

        if (!$studentId || $studentId <= 0 || !is_array($entries) || count($entries) === 0) {
            jsonError('Valid student ID and evaluation entries are required.', 400);
        }

        $stCheck = $pdo->prepare('SELECT id FROM students WHERE id = ? LIMIT 1');
        $stCheck->execute([$studentId]);
        if (!$stCheck->fetch()) {
            jsonError('Selected student does not exist.', 404);
        }

        $pdo->beginTransaction();

        $upsert = $pdo->prepare(
            'INSERT INTO student_evaluations (student_id, specialization_id, criterion_id, score, notes)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE score = VALUES(score), notes = VALUES(notes)'
        );
        $delete = $pdo->prepare(
            'DELETE FROM student_evaluations WHERE student_id = ? AND specialization_id = ? AND criterion_id = ?'
        );

        $updated = 0;
        foreach ($entries as $entry) {
            $specId = filter_var($entry['specialization_id'] ?? null, FILTER_VALIDATE_INT);
            $critId = filter_var($entry['criterion_id'] ?? null, FILTER_VALIDATE_INT);
            $rawScore = $entry['score'] ?? '';

            if (!$specId || !$critId) {
                $pdo->rollBack();
                jsonError('Invalid specialization or criterion ID in override entry.', 400);
            }

            // Empty score clears the student-specific override so baseline applies
            if ($rawScore === '' || $rawScore === null) {
                $delete->execute([$studentId, $specId, $critId]);
                continue;
            }

            $score = parseFloatInRange($rawScore, 1.0, 10.0);
            if ($score === null) {
                $pdo->rollBack();
                jsonError('Override scores must be between 1.00 and 10.00 (or left blank to use baseline).', 400);
            }

            $notes = cleanString($entry['notes'] ?? '', 255);
            $upsert->execute([$studentId, $specId, $critId, round($score, 2), $notes ?: null]);
            $updated++;
        }

        $pdo->commit();
        jsonSuccess("Saved student-specific evaluation overrides ({$updated} active override(s)).");
    }

    if ($action === 'clear_student_overrides') {
        $studentId = filter_var($data['student_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$studentId || $studentId <= 0) {
            jsonError('Valid student ID is required.', 400);
        }
        $stmt = $pdo->prepare('DELETE FROM student_evaluations WHERE student_id = ?');
        $stmt->execute([$studentId]);
        jsonSuccess('Cleared student-specific overrides; baseline matrix will apply.');
    }

    jsonError('Unsupported evaluation action.', 400);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[DSS Manage Evaluations Error] ' . $e->getMessage());
    jsonError('Failed to save evaluations.', 500);
}
