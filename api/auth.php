<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        $user = currentUser();
        sendJson(200, [
            'authenticated' => $user !== null,
            'user' => $user,
        ]);

    case 'POST':
        $data = getJsonInput();
        $email = trim((string) ($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        if ($email === '' || $password === '') {
            sendJson(422, ['error' => 'email and password are required']);
        }

        $stmt = getDB()->prepare(
            'SELECT id, full_name, email, password_hash, role, jurisdiction_area_id, created_at
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            sendJson(401, ['error' => 'Invalid credentials']);
        }

        startApiSession();
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];

        unset($user['password_hash']);
        sendJson(200, [
            'message' => 'Logged in successfully',
            'user' => $user,
        ]);

    case 'DELETE':
        startApiSession();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'] ?? '',
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }
        session_destroy();
        sendJson(200, ['message' => 'Logged out']);

    default:
        sendJson(405, ['error' => 'Method not allowed']);
}