<?php
/**
 * Facebook OAuth 2.0 Callback Handler
 * Backend Endpoint: backend/api/facebook_callback.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax'
    ]);
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (file_exists(__DIR__ . '/../config/db_connect.php')) {
    require_once __DIR__ . '/../config/db_connect.php';
} else {
    require_once '../config/db_connect.php';
}

// Ensure PDO instance is available
if (!isset($pdo) || !($pdo instanceof PDO)) {
    $pdo = class_exists('DB') ? DB::getConnection() : new PDO("mysql:host=127.0.0.1;dbname=mcd_db;charset=utf8mb4", "root", "");
}

// ---------------------------------------------------------------------------
// Facebook OAuth Credentials & Configuration
// ---------------------------------------------------------------------------
$appId = 'put your app id here'; // Replace with your Facebook App ID
$appSecret = 'put your appsecret here'; // Replace with your Facebook AppSecret
$redirectUri = 'http://localhost/FYP/backend/api/facebook_callback.php';

// The real App ID and App Secret live in backend/config/api_keys.php (not in Git)
// as 'FB_APP_ID' and 'FB', or in the FB_APP_ID / FB_APP_SECRET environment variables.
if (file_exists(__DIR__ . '/../config/api_keys.php')) {
    require_once __DIR__ . '/../config/api_keys.php';
    if (function_exists('getApiKey')) {
        $resolvedId = getApiKey('FB_APP_ID');
        if (!empty($resolvedId)) {
            $appId = $resolvedId;
        }
        $resolvedSecret = getApiKey('FB') ?: getApiKey('FACEBOOK');
        if (!empty($resolvedSecret)) {
            $appSecret = $resolvedSecret;
        }
    }
}
if (getenv('FB_APP_ID')) {
    $appId = getenv('FB_APP_ID');
}
if (getenv('FB_APP_SECRET')) {
    $appSecret = getenv('FB_APP_SECRET');
}

// Clean any surrounding brackets or whitespace
$appSecret = trim((string)$appSecret, "[] \t\n\r\0\x0B");
$appId = trim((string)$appId, "[] \t\n\r\0\x0B");

// ---------------------------------------------------------------------------
// Step 1: Check Authorization Code or Redirect to OAuth Dialog
// ---------------------------------------------------------------------------
if (empty($_GET['code'])) {
    if (!empty($_GET['error'])) {
        header('Location: ../../public/index.html#/login?error=' . urlencode($_GET['error_description'] ?? 'Facebook auth cancelled'));
        exit;
    }

    $dialogUrl = 'https://www.facebook.com/v19.0/dialog/oauth?' . http_build_query([
        'client_id'     => $appId,
        'redirect_uri'  => $redirectUri,
        'scope'         => 'public_profile',
        'response_type' => 'code'
    ]);

    header('Location: ' . $dialogUrl);
    exit;
}

// ---------------------------------------------------------------------------
// Helper: HTTP Request (cURL with SSL fallback & file_get_contents backup)
// ---------------------------------------------------------------------------
function httpGetJson(string $url): ?array {
    $response = null;

    if (function_exists('curl_init')) {
        $ch = curl_init();
        $options = [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Accept: application/json', 'User-Agent: MCD-Platform-OAuth/1.0'],
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_FOLLOWLOCATION => true
        ];

        // Locate CA certificates bundle for Windows / WAMP
        $knownCaPaths = [
            ini_get('curl.cainfo'),
            ini_get('openssl.cafile'),
            'C:/wamp64/apps/phpmyadmin5.2.1/vendor/composer/ca-bundle/res/cacert.pem',
            'C:/wamp64/bin/php/cacert.pem',
        ];
        $caFound = false;
        foreach ($knownCaPaths as $ca) {
            if ($ca && file_exists($ca)) {
                $options[CURLOPT_CAINFO] = $ca;
                $options[CURLOPT_SSL_VERIFYPEER] = true;
                $caFound = true;
                break;
            }
        }
        if (!$caFound) {
            // Local dev fallback if no CA bundle configured
            $options[CURLOPT_SSL_VERIFYPEER] = false;
            $options[CURLOPT_SSL_VERIFYHOST] = 0;
        }

        curl_setopt_array($ch, $options);
        $result = curl_exec($ch);
        curl_close($ch);

        if ($result !== false) {
            $response = json_decode($result, true);
        }
    }

    if ($response === null) {
        $context = stream_context_create([
            'http' => [
                'header'  => "Accept: application/json\r\nUser-Agent: MCD-Platform-OAuth/1.0\r\n",
                'timeout' => 15
            ],
            'ssl' => [
                'verify_peer'      => false,
                'verify_peer_name' => false
            ]
        ]);
        $result = @file_get_contents($url, false, $context);
        if ($result !== false) {
            $response = json_decode($result, true);
        }
    }

    return is_array($response) ? $response : null;
}

// ---------------------------------------------------------------------------
// Step 2: Exchange Authorization Code for Access Token
// ---------------------------------------------------------------------------
$code = $_GET['code'];
$tokenUrl = 'https://graph.facebook.com/v19.0/oauth/access_token?' . http_build_query([
    'client_id'     => $appId,
    'redirect_uri'  => $redirectUri,
    'client_secret' => $appSecret,
    'code'          => $code
]);

$tokenData = httpGetJson($tokenUrl);
$accessToken = $tokenData['access_token'] ?? null;

if (!$accessToken) {
    header('Location: ../../public/index.html#/login?error=token_exchange_failed');
    exit;
}

// ---------------------------------------------------------------------------
// Step 3: Fetch User Profile from Graph API (/me?fields=id,name,email)
// ---------------------------------------------------------------------------
$profileUrl = 'https://graph.facebook.com/v19.0/me?' . http_build_query([
    'fields'       => 'id,name,email',
    'access_token' => $accessToken
]);

$fbUser = httpGetJson($profileUrl);

if (!$fbUser || empty($fbUser['id'])) {
    header('Location: ../../public/index.html#/login?error=user_info_failed');
    exit;
}

$facebookId  = (string)$fbUser['id'];
$displayName = !empty($fbUser['name']) ? trim($fbUser['name']) : 'Facebook Explorer';
$email       = !empty($fbUser['email']) ? trim($fbUser['email']) : ('fb_' . substr($facebookId, 0, 8) . '@facebook.user');

// ---------------------------------------------------------------------------
// Step 4: Database Logic (Query, Insert/Update & Session Management)
// ---------------------------------------------------------------------------
try {
    // Check if user exists by facebook_id OR email
    $stmt = $pdo->prepare("SELECT user_id, email, display_name, role, facebook_id FROM User WHERE facebook_id = ? OR (email != '' AND email = ?) LIMIT 1");
    $stmt->execute([$facebookId, $email]);
    $existingUser = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existingUser) {
        $userId = (int)$existingUser['user_id'];
        $role   = $existingUser['role'] ?? 'User';

        // Update facebook_id if it wasn't linked yet
        if (empty($existingUser['facebook_id'])) {
            $updateStmt = $pdo->prepare("UPDATE User SET facebook_id = ? WHERE user_id = ?");
            $updateStmt->execute([$facebookId, $userId]);
        }

        // Set session
        $_SESSION['user_id'] = $userId;
        $_SESSION['role']    = $role;
    } else {
        // Create new user account
        $randomPassword = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
        $role = 'User';

        $insertStmt = $pdo->prepare("INSERT INTO User (email, display_name, password_hash, role, facebook_id) VALUES (?, ?, ?, ?, ?)");
        $insertStmt->execute([
            $email,
            $displayName,
            $randomPassword,
            $role,
            $facebookId
        ]);

        $newUserId = (int)$pdo->lastInsertId();

        // Set session
        $_SESSION['user_id'] = $newUserId;
        $_SESSION['role']    = $role;
    }
} catch (Exception $e) {
    error_log('Facebook callback database error: ' . $e->getMessage());
    header('Location: ../../public/index.html#/login?error=' . urlencode($e->getMessage()));
    exit;
}

// ---------------------------------------------------------------------------
// Step 5: Completion - Redirect to Frontend
// ---------------------------------------------------------------------------
header('Location: ../../public/index.html');
exit;
