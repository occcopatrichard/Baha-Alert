<?php


require_once __DIR__ . '/_rules.php';

$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'];

function getAreaCoordinate(array $data, string $key, ?float $fallback = null): ?float
{
    if (!array_key_exists($key, $data)) {
        return $fallback;
    }

    if ($data[$key] === null || trim((string) $data[$key]) === '') {
        return null;
    }

    if (!is_numeric($data[$key])) {
        sendJson(422, ['error' => "$key must be a valid number"]);
    }

    $value = (float) $data[$key];

    if ($key === 'latitude' && ($value < -90 || $value > 90)) {
        sendJson(422, ['error' => 'Latitude must be between -90 and 90']);
    }

    if ($key === 'longitude' && ($value < -180 || $value > 180)) {
        sendJson(422, ['error' => 'Longitude must be between -180 and 180']);
    }

    return $value;
}

switch ($method) {
    case 'GET':
        if (!empty($_GET['id'])) {
            $area = assertAreaExists($pdo, (int) $_GET['id']);
            sendJson(200, ['data' => $area]);
        }

        $sql = 'SELECT id, name, purok, description, latitude, longitude FROM areas';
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
        $description = isset($data['description'])
            ? trim((string) $data['description'])
            : null;

        $latitude = getAreaCoordinate($data, 'latitude');
        $longitude = getAreaCoordinate($data, 'longitude');

        if ($name === '' || $purok === '') {
            sendJson(422, ['error' => 'name and purok are required']);
        }

        $dup = $pdo->prepare(
            'SELECT id FROM areas WHERE name = :name AND purok = :purok LIMIT 1'
        );
        $dup->execute(['name' => $name, 'purok' => $purok]);

        if ($dup->fetch()) {
            sendJson(409, [
                'error' => 'Conflict: an area with this barangay/zone name and purok already exists'
            ]);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO areas (name, purok, description, latitude, longitude)
             VALUES (:name, :purok, :description, :latitude, :longitude)'
        );

        $stmt->execute([
            'name' => $name,
            'purok' => $purok,
            'description' => $description !== '' ? $description : null,
            'latitude' => $latitude,
            'longitude' => $longitude,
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

        $coordinateStmt = $pdo->prepare(
            'SELECT latitude, longitude FROM areas WHERE id = :id'
        );
        $coordinateStmt->execute(['id' => $id]);
        $existingCoordinates = $coordinateStmt->fetch();

        $name = array_key_exists('name', $data)
            ? trim((string) $data['name'])
            : $existing['name'];

        $purok = array_key_exists('purok', $data)
            ? trim((string) $data['purok'])
            : $existing['purok'];

        $description = array_key_exists('description', $data)
            ? (trim((string) $data['description']) !== ''
                ? trim((string) $data['description'])
                : null)
            : $existing['description'];

        $latitude = getAreaCoordinate(
            $data,
            'latitude',
            $existingCoordinates['latitude'] !== null
                ? (float) $existingCoordinates['latitude']
                : null
        );

        $longitude = getAreaCoordinate(
            $data,
            'longitude',
            $existingCoordinates['longitude'] !== null
                ? (float) $existingCoordinates['longitude']
                : null
        );

        if ($name === '' || $purok === '') {
            sendJson(422, ['error' => 'name and purok cannot be empty']);
        }

        $dup = $pdo->prepare(
            'SELECT id FROM areas
             WHERE name = :name AND purok = :purok AND id != :id LIMIT 1'
        );
        $dup->execute([
            'name' => $name,
            'purok' => $purok,
            'id' => $id,
        ]);

        if ($dup->fetch()) {
            sendJson(409, [
                'error' => 'Conflict: another area already uses this name and purok'
            ]);
        }

        $stmt = $pdo->prepare(
            'UPDATE areas
             SET name = :name,
                 purok = :purok,
                 description = :description,
                 latitude = :latitude,
                 longitude = :longitude
             WHERE id = :id'
        );

        $stmt->execute([
            'id' => $id,
            'name' => $name,
            'purok' => $purok,
            'description' => $description,
            'latitude' => $latitude,
            'longitude' => $longitude,
        ]);

        sendJson(200, [
            'message' => 'Area updated',
            'data' => assertAreaExists($pdo, $id),
        ]);

    case 'DELETE':
        $user = requireAuth();
        assertMdrrmoOnly($user);

        $id = (int) ($_GET['id'] ?? 0);

        if ($id <= 0) {
            sendJson(422, ['error' => 'Valid area id is required']);
        }

        assertAreaExists($pdo, $id);

        $used = $pdo->prepare(
            'SELECT COUNT(*) FROM flood_reports WHERE area_id = :id'
        );
        $used->execute(['id' => $id]);

        if ((int) $used->fetchColumn() > 0) {
            sendJson(409, [
                'error' => 'This area has flood report history and cannot be deleted'
            ]);
        }

        $delete = $pdo->prepare('DELETE FROM areas WHERE id = :id');
        $delete->execute(['id' => $id]);

        sendJson(200, ['message' => 'Area deleted']);

    default:
        sendJson(405, ['error' => 'Method not allowed']);
}
