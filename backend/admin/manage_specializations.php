<?php
/**
 * Admin: Manage University Specializations
 * GET: List all specializations with evaluation counts.
 * POST: Create, update, or delete a specialization.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

$method = requireMethods(['GET', 'POST']);
requireAdmin();

$pdo = getDbConnection();

if ($method === 'GET') {
    try {
        $stmt = $pdo->query(
            'SELECT sp.*,
                    (SELECT COUNT(*) FROM specialization_evaluations se WHERE se.specialization_id = sp.id) AS evaluations_count,
                    (SELECT COUNT(*) FROM criteria) AS total_criteria
             FROM specializations sp
             ORDER BY sp.code ASC'
        );
        jsonSuccess('Specializations retrieved.', [
            'specializations' => $stmt->fetchAll(),
        ]);
    } catch (PDOException $e) {
        error_log('[DSS Get Specializations Error] ' . $e->getMessage());
        jsonError('Failed to load specializations.', 500);
    }
}

$data = getRequestData();
requireCsrf($data);
$action = cleanString($data['action'] ?? '', 20);

try {
    if ($action === 'create') {
        $code               = strtoupper(cleanString($data['code'] ?? '', 20));
        $name               = cleanString($data['name'] ?? '', 150);
        $description        = cleanString($data['description'] ?? '', 2000);
        $department         = cleanString($data['department'] ?? '', 100);
        $minGpa             = parseFloatInRange($data['min_gpa'] ?? 10.0, 0.0, 20.0);
        $requiredBackground = cleanString($data['required_background'] ?? '', 255);
        $careerProspects    = cleanString($data['career_prospects'] ?? '', 1000);
        $isAvailable        = isset($data['is_available']) ? ((int)$data['is_available'] === 1 ? 1 : 0) : 1;

        if ($code === '' || $name === '' || $description === '' || $department === '' || $minGpa === null) {
            jsonError('Code, name, description, department, and valid minimum GPA (0 - 20) are required.', 400);
        }

        $dup = $pdo->prepare('SELECT id FROM specializations WHERE code = ? LIMIT 1');
        $dup->execute([$code]);
        if ($dup->fetch()) {
            jsonError('A specialization with this code already exists.', 409);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO specializations (code, name, description, department, min_gpa, required_background, career_prospects, is_available)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $code,
            $name,
            $description,
            $department,
            round($minGpa, 2),
            $requiredBackground ?: null,
            $careerProspects ?: null,
            $isAvailable,
        ]);

        jsonSuccess('Specialization created successfully.', [
            'id' => (int)$pdo->lastInsertId(),
        ], 201);
    }

    if ($action === 'update') {
        $id                 = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $code               = strtoupper(cleanString($data['code'] ?? '', 20));
        $name               = cleanString($data['name'] ?? '', 150);
        $description        = cleanString($data['description'] ?? '', 2000);
        $department         = cleanString($data['department'] ?? '', 100);
        $minGpa             = parseFloatInRange($data['min_gpa'] ?? 10.0, 0.0, 20.0);
        $requiredBackground = cleanString($data['required_background'] ?? '', 255);
        $careerProspects    = cleanString($data['career_prospects'] ?? '', 1000);
        $isAvailable        = isset($data['is_available']) ? ((int)$data['is_available'] === 1 ? 1 : 0) : 1;

        if (!$id || $id <= 0 || $code === '' || $name === '' || $description === '' || $department === '' || $minGpa === null) {
            jsonError('Valid ID, code, name, description, department, and minimum GPA (0 - 20) are required.', 400);
        }

        $dup = $pdo->prepare('SELECT id FROM specializations WHERE code = ? AND id <> ? LIMIT 1');
        $dup->execute([$code, $id]);
        if ($dup->fetch()) {
            jsonError('Another specialization already uses this code.', 409);
        }

        $stmt = $pdo->prepare(
            'UPDATE specializations
             SET code = ?, name = ?, description = ?, department = ?, min_gpa = ?,
                 required_background = ?, career_prospects = ?, is_available = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $code,
            $name,
            $description,
            $department,
            round($minGpa, 2),
            $requiredBackground ?: null,
            $careerProspects ?: null,
            $isAvailable,
            $id,
        ]);

        jsonSuccess('Specialization updated successfully.');
    }

    if ($action === 'delete') {
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id <= 0) {
            jsonError('Valid specialization ID is required.', 400);
        }

        $stmt = $pdo->prepare('DELETE FROM specializations WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            jsonError('Specialization not found.', 404);
        }

        jsonSuccess('Specialization deleted successfully.');
    }

    jsonError('Unsupported specialization action.', 400);
} catch (PDOException $e) {
    error_log('[DSS Manage Specializations Error] ' . $e->getMessage());
    jsonError('Failed to process specialization operation.', 500);
}
