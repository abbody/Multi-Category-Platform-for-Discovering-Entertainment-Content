<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/User.php';

$action = $_GET['action'] ?? '';
$input = getJsonInput();

// Every action that changes the session must carry the page's CSRF token
if (in_array($action, ['login', 'register', 'logout'], true)) {
    validateCsrf();
}

/** Failed logins for this email from this IP in the last 15 minutes. */
function recentFailedLogins(string $email): int {
    $stmt = DB::getConnection()->prepare(
        'SELECT COUNT(*) FROM Login_Attempt WHERE email = ? AND ip_address = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE'
    );
    $stmt->execute([mb_strtolower($email), $_SERVER['REMOTE_ADDR'] ?? '']);
    return (int)$stmt->fetchColumn();
}

switch ($action) {
    case 'csrf':  // Give the page its CSRF token
        sendResponse('success', ['csrf_token' => $_SESSION['csrf_token']], 'CSRF token issued.');
        break;

    case 'status':  // Who is logged in right now?
        if (!empty($_SESSION['user_id'])) {
            $user = User::findById((int)$_SESSION['user_id']);
            if ($user) {
                sendResponse('success', [
                    'user' => $user,
                    'csrf_token' => $_SESSION['csrf_token']
                ], 'Authenticated session active.');
            }
        }
        sendResponse('success', [
            'user' => null,
            'csrf_token' => $_SESSION['csrf_token']
        ], 'Guest session.');
        break;

    case 'login':  // Email + password login
        $email = trim($input['email'] ?? '');
        $password = $input['password'] ?? '';

        if (empty($email) || empty($password)) {
            sendResponse('error', null, 'Email and password are required.', 400);
        }

        // After 5 wrong passwords, this email is locked for 15 minutes from this IP
        if (recentFailedLogins($email) >= 5) {
            sendResponse('error', null, 'Too many failed attempts. Please try again in 15 minutes.', 429);
        }

        $user = User::findByEmail($email);
        if (!$user || !User::verifyPassword($password, $user['password_hash'])) {
            DB::getConnection()->prepare('INSERT INTO Login_Attempt (email, ip_address) VALUES (?, ?)')
                ->execute([mb_strtolower($email), $_SERVER['REMOTE_ADDR'] ?? '']);
            sendResponse('error', null, 'Invalid email or password.', 401);
        }

        DB::getConnection()->prepare('DELETE FROM Login_Attempt WHERE email = ? AND ip_address = ?')
            ->execute([mb_strtolower($email), $_SERVER['REMOTE_ADDR'] ?? '']);
        session_regenerate_id(true);  // new session ID after login (prevents session fixation)
        $_SESSION['user_id'] = $user['user_id'];
        unset($user['password_hash']);
        sendResponse('success', ['user' => $user, 'csrf_token' => $_SESSION['csrf_token']], 'Login successful.');
        break;

    case 'register':  // Create a new account
        $email = trim($input['email'] ?? '');
        $displayName = trim($input['display_name'] ?? '');
        $password = $input['password'] ?? '';

        if (empty($email) || empty($displayName) || empty($password)) {
            sendResponse('error', null, 'Email, display name, and password are required.', 400);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            sendResponse('error', null, 'Invalid email format.', 400);
        }

        if (strlen($password) < 6) {
            sendResponse('error', null, 'Password must be at least 6 characters.', 400);
        }

        $existing = User::findByEmail($email);
        if ($existing) {
            sendResponse('error', null, 'An account with this email already exists.', 409);
        }

        $newUser = User::create($email, $displayName, $password, 'User');
        session_regenerate_id(true);  // new session ID now that the user is signed in
        $_SESSION['user_id'] = $newUser['user_id'];
        sendResponse('success', ['user' => $newUser, 'csrf_token' => $_SESSION['csrf_token']], 'Account created successfully.');
        break;

    case 'logout':  // End the session
        $_SESSION['user_id'] = null;
        session_destroy();
        session_start();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        sendResponse('success', ['csrf_token' => $_SESSION['csrf_token']], 'Logged out successfully.');
        break;

    default:
        sendResponse('error', null, 'Invalid authentication action.', 400);
}
