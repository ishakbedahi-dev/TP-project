<?php
/**
 * Admin: Manage Academic Subjects
 * GET: List all academic subjects and distinct categories.
 * POST: Create, update, or delete an academic subject.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

$method = requireMethods(['GET', 'POST']);
requireAdmin();

$pdo = getDbConnection();

if ($method === 'GET') {
    try {
        $search   = cleanString($_GET['search'] ?? '', 120);
        $category = cleanString($_GET['category'] ?? '', 60);

        $sql = 'SELECT sub.*, COUNT(g.id) AS grade_entries
                FROM subjects sub
                LEFT JOIN grades g ON g.subject_id = sub.id
                WHERE 1 = 1';
        $params = [];

        if ($search !== '') {
            $sql .= ' AND (sub.code LIKE ? OR sub.name LIKE ?)';
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
        }

        if ($category !== '') {
            $sql .= ' AND sub.category = ?';
            $params[] = $category;
        }

        $sql .= ' GROUP BY sub.id ORDER BY sub.code ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $subjects = $stmt->fetchAll();

        $categories = $pdo->query(
            'SELECT DISTINCT category FROM subjects ORDER BY category ASC'
        )->fetchAll(PDO::FETCH_COLUMN);

        jsonSuccess('Subjects retrieved.', [
            'subjects'   => $subjects,
            'categories' => $categories,
        ]);
    } catch (PDOException $e) {
        error_log('[DSS Get Subjects Error] ' . $e->getMessage());
        jsonError('Failed to load subjects.', 500);
    }
}

$data = getRequestData();
requireCsrf($data);
$action = cleanString($data['action'] ?? '', 20);

try {
    if ($action === 'create') {
        $code        = strtoupper(cleanString($data['code'] ?? '', 20));
        $name        = cleanString($data['name'] ?? '', 120);
        $coefficient = parseFloatInRange($data['coefficient'] ?? null, 0.25, 20.0);
        $category    = cleanString($data['category'] ?? 'General', 60) ?: 'General';
        $description = cleanString($data['description'] ?? '', 1000);

        if ($code === '' || $name === '' || $coefficient === null) {
            jsonError('Subject code, name, and valid coefficient (0.25 - 20) are required.', 400);
        }

        $dup = $pdo->prepare('SELECT id FROM subjects WHERE code = ? LIMIT 1');
        $dup->execute([$code]);
        if ($dup->fetch()) {
            jsonError('A subject with this code already exists.', 409);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO subjects (code, name, coefficient, category, description) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$code, $name, $coefficient, $category, $description ?: null]);

        jsonSuccess('Academic subject created successfully.', [
            'id' => (int)$pdo->lastInsertId(),
        ], 201);
    }

    if ($action === 'update') {
        $id          = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $code        = strtoupper(cleanString($data['code'] ?? '', 20));
        $name        = cleanString($data['name'] ?? '', 120);
        $coefficient = parseFloatInRange($data['coefficient'] ?? null, 0.25, 20.0);
        $category    = cleanString($data['category'] ?? 'General', 60) ?: 'General';
        $description = cleanString($data['description'] ?? '', 1000);

        if (!$id || $id <= 0 || $code === '' || $name === '' || $coefficient === null) {
            jsonError('Valid subject ID, code, name, and coefficient are required.', 400);
        }

        $dup = $pdo->prepare('SELECT id FROM subjects WHERE code = ? AND id <> ? LIMIT 1');
        $dup->execute([$code, $id]);
        if ($dup->fetch()) {
            jsonError('Another subject already uses this code.', 409);
        }

        $stmt = $pdo->prepare(
            'UPDATE subjects SET code = ?, name = ?, coefficient = ?, category = ?, description = ? WHERE id = ?'
        );
        $stmt->execute([$code, $name, $coefficient, $category, $description ?: null, $id]);

        if ($stmt->rowCount() === 0) {
            $exists = $pdo->prepare('SELECT id FROM subjects WHERE id = ?');
            $exists->execute([$id]);
            if (!$exists->fetch()) {
                jsonError('Subject not found.', 404);
            }
        }

        jsonSuccess('Academic subject updated successfully.');
    }

    if ($action === 'delete') {
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id <= 0) {
            jsonError('Valid subject ID is required.', 400);
        }

        $stmt = $pdo->prepare('DELETE FROM subjects WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            jsonError('Subject not found.', 404);
        }

        jsonSuccess('Academic subject deleted successfully.');
    }

    jsonError('Unsupported subject action.', 400);
} catch (PDOException $e) {
    error_log('[DSS Manage Subjects Error] ' . $e->getMessage());
    jsonError('Failed to process subject operation.', 500);
}
