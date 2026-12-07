<?php
declare(strict_types=1);

require_once __DIR__ . '/_rules.php';

$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        $user = currentUser();
        $scope = $_GET['scope'] ?? 'live_map';

        if ($scope === 'queue') {
            if (!$user) {
                sendJson(401, ['error' => 'Authentication required to view report review queue']);
            }
            requireRole($user, ['barangay_responder', 'mdrrmo_staff']);

            $sql = 'SELECT r.id, r.user_id, r.area_id, a.name AS area_name, a.purok,
                           r.depth_level, r.photo_url, r.map_pin, r.status, r.created_at
                    FROM flood_reports r
                    JOIN areas a ON a.id = r.area_id
                    WHERE 1=1';
            $params = [];

            if ($user['role'] === 'barangay_responder') {
                $jurisdictionId = (int) ($user['jurisdiction_area_id'] ?? 0);
                $sql .= ' AND r.area_id = :jurisdiction_area_id';
                $params['jurisdiction_area_id'] = $jurisdictionId;
            } elseif (!empty($_GET['area_id'])) {
                $sql .= ' AND r.area_id = :area_id';
                $params['area_id'] = (int) $_GET['area_id'];
            }

            if (!empty($_GET['status'])) {
                $requestedStatus = (string) $_GET['status'];
                if (!in_array($requestedStatus, VALID_REPORT_STATUSES, true)) {
                    sendJson(422, ['error' => 'Invalid status filter']);
                }
                $sql .= ' AND r.status = :status';
                $params['status'] = $requestedStatus;
            }

            $sql .= ' ORDER BY r.created_at DESC, r.id DESC';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            sendJson(200, [
                'scope' => 'queue',
                'data'  => $stmt->fetchAll(),
            ]);
        }

        $sql = 'SELECT r.id, r.area_id, a.name AS area_name, a.purok,
                       r.depth_level, r.photo_url, r.map_pin, r.status, r.created_at
                FROM flood_reports r
                JOIN areas a ON a.id = r.area_id
                WHERE r.status = :verified_status';
        $params = ['verified_status' => 'verified'];

        if (!empty($_GET['area_id'])) {
            $sql .= ' AND r.area_id = :area_id';
            $params['area_id'] = (int) $_GET['area_id'];
        }

        $sql .= ' ORDER BY r.created_at DESC, r.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        sendJson(200, [
            'scope' => 'live_map',
            'data'  => $stmt->fetchAll(),
        ]);

    case 'POST':
        $user = requireAuth();
        $data = getJsonInput();

        $areaId = (int) ($data['area_id'] ?? 0);
        $depthLevel = (string) ($data['depth_level'] ?? '');
        $photoUrl = isset($data['photo_url']) && trim((string) $data['photo_url']) !== ''
            ? trim((string) $data['photo_url'])
            : null;
        $mapPinRaw = (string) ($data['map_pin'] ?? '');

        if ($areaId <= 0 || $depthLevel === '' || $mapPinRaw === '') {
            sendJson(422, ['error' => 'area_id, depth_level, and map_pin are required']);
        }

        if (!in_array($depthLevel, VALID_DEPTH_LEVELS, true)) {
            sendJson(422, [
                'error' => 'Invalid depth_level',
                'allowed' => VALID_DEPTH_LEVELS,
            ]);
        }

        assertAreaExists($pdo, $areaId);
        $mapPin = assertValidMapPin($mapPinRaw);

        
        $stmt = $pdo->prepare(
            'INSERT INTO flood_reports (user_id, area_id, depth_level, photo_url, map_pin, status)
             VALUES (:user_id, :area_id, :depth_level, :photo_url, :map_pin, :status)'
        );
        $stmt->execute([
            'user_id'     => (int) $user['id'],
            'area_id'     => $areaId,
            'depth_level' => $depthLevel,
            'photo_url'   => $photoUrl,
            'map_pin'     => $mapPin,
            'status'      => 'pending',
        ]);

        $newId = (int) $pdo->lastInsertId();
        $fetch = $pdo->prepare(
            'SELECT id, user_id, area_id, depth_level, photo_url, map_pin, status, created_at
             FROM flood_reports WHERE id = :id'
        );
        $fetch->execute(['id' => $newId]);

        sendJson(201, [
            'message' => 'Flood report submitted and awaiting verification',
            'data'    => $fetch->fetch(),
        ]);

    case 'PUT':
        $user = requireAuth();
        requireRole($user, ['barangay_responder', 'mdrrmo_staff']);

        $data = getJsonInput();
        $id = (int) ($data['id'] ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            sendJson(422, ['error' => 'Valid report id is required']);
        }

        $find = $pdo->prepare('SELECT * FROM flood_reports WHERE id = :id LIMIT 1');
        $find->execute(['id' => $id]);
        $report = $find->fetch();

        if (!$report) {
            sendJson(404, ['error' => 'Flood report not found']);
        }

        assertResponderJurisdiction($user, (int) $report['area_id']);

        $nextStatus = isset($data['status']) ? (string) $data['status'] : (string) $report['status'];
        assertValidReportTransition((string) $report['status'], $nextStatus);

        $nextDepth = (string) $report['depth_level'];
        if (isset($data['depth_level'])) {
            $candidateDepth = (string) $data['depth_level'];
            if (!in_array($candidateDepth, VALID_DEPTH_LEVELS, true)) {
                sendJson(422, ['error' => 'Invalid depth_level']);
            }
            $nextDepth = $candidateDepth;
        }

        $stmt = $pdo->prepare(
            'UPDATE flood_reports
             SET status = :status, depth_level = :depth_level
             WHERE id = :id'
        );
        $stmt->execute([
            'id'          => $id,
            'status'      => $nextStatus,
            'depth_level' => $nextDepth,
        ]);

        $updated = $pdo->prepare(
            'SELECT id, user_id, area_id, depth_level, photo_url, map_pin, status, created_at
             FROM flood_reports WHERE id = :id'
        );
        $updated->execute(['id' => $id]);

        sendJson(200, [
            'message' => 'Flood report updated',
            'data'    => $updated->fetch(),
        ]);

    case 'DELETE':
        $user = requireAuth();
        assertMdrrmoOnly($user);
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) sendJson(422, ['error' => 'Valid report id is required']);
        $find = $pdo->prepare('SELECT id FROM flood_reports WHERE id = :id LIMIT 1');
        $find->execute(['id' => $id]);
        if (!$find->fetch()) sendJson(404, ['error' => 'Flood report not found']);
        $delete = $pdo->prepare('DELETE FROM flood_reports WHERE id = :id');
        $delete->execute(['id' => $id]);
        sendJson(200, ['message' => 'Flood report deleted']);

    default:
        sendJson(405, ['error' => 'Method not allowed']);
}