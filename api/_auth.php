<?php
declare(strict_types=1);

require_once __DIR__ . '/_db.php';

function sendJson(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function getJsonInput(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        sendJson(400, ['error' => 'Invalid JSON payload']);
    }
    return $decoded;
}

function startApiSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 86400,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function currentUser(): ?array
{
    startApiSession();
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = getDB()->prepare(
        'SELECT id, full_name, email, role, jurisdiction_area_id, created_at
         FROM users
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute(['id' => (int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    return $user ?: null;
}

function requireAuth(): array
{
    $user = currentUser();
    if (!$user) {
        sendJson(401, ['error' => 'Authentication required']);
    }
    return $user;
}

function requireRole(array $user, array $allowedRoles): void
{
    if (!in_array($user['role'], $allowedRoles, true)) {
        sendJson(403, [
            'error' => 'Forbidden: insufficient role permissions',
            'required_roles' => $allowedRoles,
            'your_role' => $user['role'],
        ]);
    }
}