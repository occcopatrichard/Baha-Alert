<?php
declare(strict_types=1);

require_once __DIR__ . '/_rules.php';

$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        if (!empty($_GET['id'])) {
            $area = assertAreaExists($pdo, (int) $_GET['id']);
            sendJson(200, ['data' => $area]);
        }

        $sql = 'SELECT id, name, purok, description FROM areas';
        $params = [];

        if (!empty($_GET['name'])) {
            $sql .= ' WHERE name = :name';
            $params['name'] = trim((string) $_GET['name']);
        }

        $sql .= ' ORDER BY id ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        sendJson(200, ['data' => $stmt->fetchAll()]);

    case 'POST':
        $user = requireAuth();
        assertMdrrmoOnly($user);

        $data = getJsonInput();
        $name = trim((string) ($data['name'] ?? ''));
        $purok = trim((string) ($data['purok'] ?? ''));
        $description = isset($data['description']) ? trim((string) $data['description']) : null;

        if ($name === '' || $purok === '') {
            sendJson(422, ['error' => 'name and purok are required']);
        }

        $dup = $pdo->prepare('SELECT id FROM areas WHERE name = :name AND purok = :purok LIMIT 1');
        $dup->execute(['name' => $name, 'purok' => $purok]);
        if ($dup->fetch()) {
            sendJson(409, ['error' => 'Conflict: an area with this barangay/zone name and purok already exists']);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO areas (name, purok, description) VALUES (:name, :purok, :description)'
        );
        $stmt->execute([
            'name'        => $name,
            'purok'       => $purok,
            'description' => $description !== '' ? $description : null,
        ]);

        $newId = (int) $pdo->lastInsertId();
        sendJson(201, [
            'message' => 'Area created',
            'data' => assertAreaExists($pdo, $newId),
        ]);

    case 'PUT':
        $user = requireAuth();
        assertMdrrmoOnly($user);

        $data = getJsonInput();
        $id = (int) ($data['id'] ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            sendJson(422, ['error' => 'Valid area id is required']);
        }

        $existing = assertAreaExists($pdo, $id);
        $name = array_key_exists('name', $data) ? trim((string) $data['name']) : $existing['name'];
        $purok = array_key_exists('purok', $data) ? trim((string) $data['purok']) : $existing['purok'];
        $description = array_key_exists('description', $data)
            ? (trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null)
            : $existing['description'];

        if ($name === '' || $purok === '') {
            sendJson(422, ['error' => 'name and purok cannot be empty']);
        }

        $dup = $pdo->prepare(
            'SELECT id FROM areas WHERE name = :name AND purok = :purok AND id != :id LIMIT 1'
        );
        $dup->execute(['name' => $name, 'purok' => $purok, 'id' => $id]);
        if ($dup->fetch()) {
            sendJson(409, ['error' => 'Conflict: another area already uses this name and purok']);
        }

        $stmt = $pdo->prepare(
            'UPDATE areas SET name = :name, purok = :purok, description = :description WHERE id = :id'
        );
        $stmt->execute([
            'id'          => $id,
            'name'        => $name,
            'purok'       => $purok,
            'description' => $description,
        ]);

        sendJson(200, [
            'message' => 'Area updated',
            'data' => assertAreaExists($pdo, $id),
        ]);

    default:
        sendJson(405, ['error' => 'Method not allowed']);
}