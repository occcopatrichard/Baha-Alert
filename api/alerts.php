<?php
declare(strict_types=1);

require_once __DIR__ . '/_rules.php';

$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        if (!empty($_GET['latest']) && (string) $_GET['latest'] === '1') {
            $sql = 'SELECT al.id, al.area_id, a.name AS area_name, a.purok,
                           al.level, al.message, al.posted_by, u.full_name AS posted_by_name,
                           al.created_at
                    FROM alert_levels al
                    JOIN areas a ON a.id = al.area_id
                    JOIN users u ON u.id = al.posted_by
                    INNER JOIN (
                        SELECT area_id, MAX(id) AS max_id
                        FROM alert_levels
                        GROUP BY area_id
                    ) latest_al ON al.id = latest_al.max_id';
            $params = [];

            if (!empty($_GET['area_id'])) {
                $sql .= ' WHERE al.area_id = :area_id';
                $params['area_id'] = (int) $_GET['area_id'];
            }

            $sql .= ' ORDER BY al.area_id ASC';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            sendJson(200, ['data' => $stmt->fetchAll()]);
        }

        $sql = 'SELECT al.id, al.area_id, a.name AS area_name, a.purok,
                       al.level, al.message, al.posted_by, u.full_name AS posted_by_name,
                       al.created_at
                FROM alert_levels al
                JOIN areas a ON a.id = al.area_id
                JOIN users u ON u.id = al.posted_by
                WHERE 1=1';
        $params = [];

        if (!empty($_GET['area_id'])) {
            $sql .= ' AND al.area_id = :area_id';
            $params['area_id'] = (int) $_GET['area_id'];
        }

        $sql .= ' ORDER BY al.created_at DESC, al.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        sendJson(200, ['data' => $stmt->fetchAll()]);

    case 'POST':
        $user = requireAuth();
        assertMdrrmoOnly($user);

        $data = getJsonInput();
        $areaId = (int) ($data['area_id'] ?? 0);
        $level = (string) ($data['level'] ?? '');
        $message = trim((string) ($data['message'] ?? ''));

        if ($areaId <= 0 || $level === '' || $message === '') {
            sendJson(422, ['error' => 'area_id, level, and message are required']);
        }

        if (!in_array($level, VALID_ALERT_LEVELS, true)) {
            sendJson(422, [
                'error' => 'Invalid alert level',
                'allowed' => VALID_ALERT_LEVELS,
            ]);
        }

        assertAreaExists($pdo, $areaId);

        $stmt = $pdo->prepare(
            'INSERT INTO alert_levels (area_id, level, message, posted_by)
             VALUES (:area_id, :level, :message, :posted_by)'
        );
        $stmt->execute([
            'area_id'   => $areaId,
            'level'     => $level,
            'message'   => $message,
            'posted_by' => (int) $user['id'],
        ]);

        $newId = (int) $pdo->lastInsertId();
        $fetch = $pdo->prepare(
            'SELECT id, area_id, level, message, posted_by, created_at
             FROM alert_levels WHERE id = :id'
        );
        $fetch->execute(['id' => $newId]);

        sendJson(201, [
            'message' => 'Official alert level posted',
            'data'    => $fetch->fetch(),
        ]);

    case 'PUT':
        $user = requireAuth();
        assertMdrrmoOnly($user);

        $data = getJsonInput();
        $id = (int) ($data['id'] ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            sendJson(422, ['error' => 'Valid alert id is required']);
        }

        $find = $pdo->prepare('SELECT * FROM alert_levels WHERE id = :id LIMIT 1');
        $find->execute(['id' => $id]);
        $alert = $find->fetch();

        if (!$alert) {
            sendJson(404, ['error' => 'Alert level record not found']);
        }

        $nextLevel = isset($data['level']) ? (string) $data['level'] : (string) $alert['level'];
        if (!in_array($nextLevel, VALID_ALERT_LEVELS, true)) {
            sendJson(422, ['error' => 'Invalid alert level']);
        }

        $nextMessage = isset($data['message']) ? trim((string) $data['message']) : (string) $alert['message'];
        if ($nextMessage === '') {
            sendJson(422, ['error' => 'message cannot be empty']);
        }

        $nextAreaId = isset($data['area_id']) ? (int) $data['area_id'] : (int) $alert['area_id'];
        assertAreaExists($pdo, $nextAreaId);

        $stmt = $pdo->prepare(
            'UPDATE alert_levels
             SET area_id = :area_id, level = :level, message = :message
             WHERE id = :id'
        );
        $stmt->execute([
            'id'      => $id,
            'area_id' => $nextAreaId,
            'level'   => $nextLevel,
            'message' => $nextMessage,
        ]);

        $fetch = $pdo->prepare(
            'SELECT id, area_id, level, message, posted_by, created_at
             FROM alert_levels WHERE id = :id'
        );
        $fetch->execute(['id' => $id]);

        sendJson(200, [
            'message' => 'Alert level updated',
            'data'    => $fetch->fetch(),
        ]);

    case 'DELETE':
        $user = requireAuth();
        assertMdrrmoOnly($user);
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) sendJson(422, ['error' => 'Valid alert id is required']);
        $find = $pdo->prepare('SELECT id FROM alert_levels WHERE id = :id LIMIT 1');
        $find->execute(['id' => $id]);
        if (!$find->fetch()) sendJson(404, ['error' => 'Alert level record not found']);
        $delete = $pdo->prepare('DELETE FROM alert_levels WHERE id = :id');
        $delete->execute(['id' => $id]);
        sendJson(200, ['message' => 'Alert deleted']);

    default:
        sendJson(405, ['error' => 'Method not allowed']);
}