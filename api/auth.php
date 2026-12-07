
<?php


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

        // Registration action
        if (($data['action'] ?? '') === 'signup') {
            $fullName = trim((string) ($data['full_name'] ?? ''));
            $email = strtolower(trim((string) ($data['email'] ?? '')));
            $password = (string) ($data['password'] ?? '');

            if ($fullName === '' || $email === '' || $password === '') {
                sendJson(422, [
                    'error' => 'Full name, email, and password are required.'
                ]);
            }

            if (strlen($fullName) > 120) {
                sendJson(422, [
                    'error' => 'Full name must not exceed 120 characters.'
                ]);
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
                sendJson(422, [
                    'error' => 'Please enter a valid email address.'
                ]);
            }

            if (strlen($password) < 8) {
                sendJson(422, [
                    'error' => 'Password must be at least 8 characters.'
                ]);
            }

            try {
                $stmt = getDB()->prepare(
                    'INSERT INTO users
                        (full_name, email, password_hash, role)
                     VALUES
                        (:full_name, :email, :password_hash, :role)'
                );

                $stmt->execute([
                    'full_name' => $fullName,
                    'email' => $email,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'role' => 'resident',
                ]);

                $userId = (int) getDB()->lastInsertId();

                startApiSession();
                session_regenerate_id(true);
                $_SESSION['user_id'] = $userId;

                $user = currentUser();

                sendJson(201, [
                    'message' => 'Account created successfully.',
                    'user' => $user,
                ]);

            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    sendJson(409, [
                        'error' => 'This email address is already registered.'
                    ]);
                }

                sendJson(500, [
                    'error' => 'Unable to create account. Please try again.'
                ]);
            }
        }

        // Existing login action
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');

        if ($email === '' || $password === '') {
            sendJson(422, [
                'error' => 'email and password are required'
            ]);
        }

        $stmt = getDB()->prepare(
            'SELECT id, full_name, email, password_hash, role,
                    jurisdiction_area_id, created_at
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
