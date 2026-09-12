<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/User.php';

$action = $_GET['action'] ?? '';
$input = getJsonInput();

switch ($action) {
    case 'csrf':
        sendResponse('success', ['csrf_token' => $_SESSION['csrf_token']], 'CSRF token issued.');
        break;

    case 'status':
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

    case 'login':
        $email = trim($input['email'] ?? '');
        $password = $input['password'] ?? '';

        if (empty($email) || empty($password)) {
            sendResponse('error', null, 'Email and password are required.', 400);
        }

        $user = User::findByEmail($email);
        if (!$user || !User::verifyPassword($password, $user['password_hash'], (int)$user['user_id'])) {
            sendResponse('error', null, 'Invalid email or password.', 401);
        }

        $_SESSION['user_id'] = $user['user_id'];
        unset($user['password_hash']);
        sendResponse('success', ['user' => $user, 'csrf_token' => $_SESSION['csrf_token']], 'Login successful.');
        break;

    case 'register':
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
        $_SESSION['user_id'] = $newUser['user_id'];
        sendResponse('success', ['user' => $newUser, 'csrf_token' => $_SESSION['csrf_token']], 'Account created successfully.');
        break;

    case 'facebook_login':
        $facebookId = trim($input['facebook_id'] ?? '');
        $email = trim($input['email'] ?? '');
        $displayName = trim($input['display_name'] ?? '');
        $avatarUrl = $input['avatar_url'] ?? null;

        if (empty($facebookId)) {
            sendResponse('error', null, 'Facebook OAuth ID required.', 400);
        }

        // Check if user with this Facebook ID exists
        $user = User::findByFacebookId($facebookId);
        if (!$user) {
            // Check if email already registered, if so link Facebook ID
            if (!empty($email)) {
                $userByEmail = User::findByEmail($email);
                if ($userByEmail) {
                    $pdo = DB::getConnection();
                    $stmt = $pdo->prepare("UPDATE User SET facebook_id = ? WHERE user_id = ?");
                    $stmt->execute([$facebookId, $userByEmail['user_id']]);
                    $user = User::findById((int)$userByEmail['user_id']);
                }
            }
        }

        // If still no user, auto-register via Facebook OAuth
        if (!$user) {
            $effectiveEmail = !empty($email) ? $email : 'fb_' . substr($facebookId, 0, 8) . '@facebook.user';
            $effectiveName = !empty($displayName) ? $displayName : 'Facebook Explorer';
            $randomPassword = bin2hex(random_bytes(16));
            $user = User::create($effectiveEmail, $effectiveName, $randomPassword, 'User', $facebookId, $avatarUrl);
        }

        $_SESSION['user_id'] = $user['user_id'];
        sendResponse('success', ['user' => $user, 'csrf_token' => $_SESSION['csrf_token']], 'Facebook authentication successful.');
        break;

    case 'logout':
        $_SESSION['user_id'] = null;
        session_destroy();
        session_start();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        sendResponse('success', ['csrf_token' => $_SESSION['csrf_token']], 'Logged out successfully.');
        break;

    default:
        sendResponse('error', null, 'Invalid authentication action.', 400);
}
