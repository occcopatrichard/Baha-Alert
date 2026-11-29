<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';

const VALID_DEPTH_LEVELS = ['ankle', 'knee', 'waist', 'chest', 'roof'];
const VALID_REPORT_STATUSES = ['pending', 'verified', 'rejected', 'resolved'];
const VALID_ALERT_LEVELS = ['normal', 'yellow_advisory', 'orange_warning', 'red_evacuation'];

function assertValidMapPin(string $mapPin): string
{
    $trimmed = trim($mapPin);
    if (!preg_match('/^-?\d{1,2}(\.\d+)?\s*,\s*-?\d{1,3}(\.\d+)?$/', $trimmed)) {
        sendJson(422, ['error' => 'map_pin must be formatted as "latitude,longitude"']);
    }
    [$latStr, $lngStr] = explode(',', $trimmed);
    $lat = (float) $latStr;
    $lng = (float) $lngStr;

    if ($lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
        sendJson(422, ['error' => 'map_pin coordinates are out of valid range']);
    }

    return $lat . ',' . $lng;
}

function assertAreaExists(PDO $pdo, int $areaId): array
{
    $stmt = $pdo->prepare('SELECT id, name, purok, description FROM areas WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $areaId]);
    $area = $stmt->fetch();

    if (!$area) {
        sendJson(404, ['error' => 'Area not found', 'area_id' => $areaId]);
    }

    return $area;
}

/**
 * Rule: Barangay responders can only verify or update reports
 * assigned to their designated jurisdiction_area_id.
 */
function assertResponderJurisdiction(array $user, int $targetAreaId): void
{
    if ($user['role'] === 'mdrrmo_staff') {
        return;
    }

    if ($user['role'] === 'barangay_responder') {
        $jurisdictionId = $user['jurisdiction_area_id'] !== null
            ? (int) $user['jurisdiction_area_id']
            : null;

        if ($jurisdictionId === null || $jurisdictionId !== $targetAreaId) {
            sendJson(403, [
                'error' => 'Rule violation: responder cannot access or modify reports outside their assigned jurisdiction',
                'jurisdiction_area_id' => $jurisdictionId,
                'target_area_id' => $targetAreaId,
            ]);
        }
        return;
    }

    sendJson(403, ['error' => 'Rule violation: residents cannot verify or update flood reports']);
}

/**
 * Rule: Only authorized MDRRMO staff can create, update, or delete areas
 * and post official alert levels.
 */
function assertMdrrmoOnly(array $user): void
{
    requireRole($user, ['mdrrmo_staff']);
}

/**
 * Rule: Prevent invalid report workflow transitions (e.g., rejecting an already resolved report).
 */
function assertValidReportTransition(string $currentStatus, string $nextStatus): void
{
    if (!in_array($nextStatus, VALID_REPORT_STATUSES, true)) {
        sendJson(422, ['error' => 'Invalid report status']);
    }

    if ($currentStatus === 'rejected' && $nextStatus === 'verified') {
        sendJson(409, [
            'error' => 'Conflict: a rejected report cannot be directly verified; submit a new verified report instead',
        ]);
    }
}