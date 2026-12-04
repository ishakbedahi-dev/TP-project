<?php
/**
 * Admin: Manage Evaluation Criteria & Weights
 * GET: List all criteria, total weight sum, and available subject categories.
 * POST: Create, update, or delete a decision criterion.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

$method = requireMethods(['GET', 'POST']);
requireAdmin();

$pdo = getDbConnection();

if ($method === 'GET') {
    try {
        $criteria = $pdo->query(
            'SELECT c.*,
                    (SELECT COUNT(*) FROM specialization_evaluations se WHERE se.criterion_id = c.id) AS evaluations_count
             FROM criteria c
             ORDER BY c.id ASC'
        )->fetchAll();

        $totalWeight = 0.0;
        foreach ($criteria as $row) {
            $totalWeight += (float)$row['weight'];
        }

        $categories = $pdo->query(
            'SELECT DISTINCT category FROM subjects ORDER BY category ASC'
        )->fetchAll(PDO::FETCH_COLUMN);

        jsonSuccess('Criteria retrieved.', [
            'criteria'           => $criteria,
            'total_weight'       => round($totalWeight, 4),
            'subject_categories' => $categories,
        ]);
    } catch (PDOException $e) {
        error_log('[DSS Get Criteria Error] ' . $e->getMessage());
        jsonError('Failed to load evaluation criteria.', 500);
    }
}

$data = getRequestData();
requireCsrf($data);
$action = cleanString($data['action'] ?? '', 20);

try {
    if ($action === 'create') {
        $name           = cleanString($data['name'] ?? '', 120);
        $description    = cleanString($data['description'] ?? '', 1000);
        $type           = cleanString($data['type'] ?? 'benefit', 20);
        $weight         = parseFloatInRange($data['weight'] ?? null, 0.0001, 100.0);
        $linkedCategory = cleanString($data['linked_category'] ?? '', 60);

        if ($name === '' || !in_array($type, ['benefit', 'cost'], true) || $weight === null) {
            jsonError('Criterion name, valid type (benefit/cost), and positive weight (> 0) are required.', 400);
        }

        $dup = $pdo->prepare('SELECT id FROM criteria WHERE name = ? LIMIT 1');
        $dup->execute([$name]);
        if ($dup->fetch()) {
            jsonError('A criterion with this name already exists.', 409);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO criteria (name, description, type, weight, linked_category) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$name, $description ?: null, $type, round($weight, 4), $linkedCategory ?: null]);

        jsonSuccess('Evaluation criterion created successfully.', [
            'id' => (int)$pdo->lastInsertId(),
        ], 201);
    }

    if ($action === 'update') {
        $id             = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $name           = cleanString($data['name'] ?? '', 120);
        $description    = cleanString($data['description'] ?? '', 1000);
        $type           = cleanString($data['type'] ?? 'benefit', 20);
        $weight         = parseFloatInRange($data['weight'] ?? null, 0.0001, 100.0);
        $linkedCategory = cleanString($data['linked_category'] ?? '', 60);

        if (!$id || $id <= 0 || $name === '' || !in_array($type, ['benefit', 'cost'], true) || $weight === null) {
            jsonError('Valid criterion ID, name, type (benefit/cost), and positive weight (> 0) are required.', 400);
        }

        $dup = $pdo->prepare('SELECT id FROM criteria WHERE name = ? AND id <> ? LIMIT 1');
        $dup->execute([$name, $id]);
        if ($dup->fetch()) {
            jsonError('Another criterion already uses this name.', 409);
        }

        $stmt = $pdo->prepare(
            'UPDATE criteria SET name = ?, description = ?, type = ?, weight = ?, linked_category = ? WHERE id = ?'
        );
        $stmt->execute([$name, $description ?: null, $type, round($weight, 4), $linkedCategory ?: null, $id]);

        jsonSuccess('Evaluation criterion updated successfully.');
    }

    if ($action === 'delete') {
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id <= 0) {
            jsonError('Valid criterion ID is required.', 400);
        }

        $stmt = $pdo->prepare('DELETE FROM criteria WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            jsonError('Criterion not found.', 404);
        }

        jsonSuccess('Evaluation criterion deleted successfully.');
    }

    jsonError('Unsupported criterion action.', 400);
} catch (PDOException $e) {
    error_log('[DSS Manage Criteria Error] ' . $e->getMessage());
    jsonError('Failed to process criterion operation.', 500);
}
