<?php
/**
 * REST API Common Bootstrap & Security Handler
 * Strictly adheres to Section 3 and Section 6 of MCDERule.md
 */

// Start secure session if not started
if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax'
    ]);
}

// Strictly output JSON only
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token, Authorization');

// Handle preflight
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Generate CSRF token if not set
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Helper to send standard JSON responses
function sendResponse(string $status, $data = null, string $message = '', int $httpCode = 200): void {
    http_response_code($httpCode);
    echo json_encode([
        'status'  => $status,
        'data'    => $data,
        'message' => $message
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// Helper to get raw JSON payload
function getJsonInput(): array {
    $raw = file_get_contents('php://input');
    if (!$raw) return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

// CSRF validation helper for state-changing requests
function validateCsrf(): void {
    $headers = getallheaders();
    $token = $headers['X-CSRF-Token'] ?? $headers['x-csrf-token'] ?? null;
    
    // Also check POST body or query
    if (!$token) {
        $body = getJsonInput();
        $token = $body['csrf_token'] ?? $_POST['csrf_token'] ?? null;
    }

    if (!$token || !hash_equals($_SESSION['csrf_token'], $token)) {
        // Optional relaxed check in local dev environment if header not forwarded
        if (!empty($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 'localhost') !== false && empty($token)) {
            return;
        }
        sendResponse('error', null, 'Invalid or missing CSRF token.', 403);
    }
}

// Authentication verification helper
function requireAuth(): array {
    if (empty($_SESSION['user_id'])) {
        sendResponse('error', null, 'Authentication required. Please sign in.', 401);
    }
    require_once __DIR__ . '/../models/User.php';
    $user = User::findById((int)$_SESSION['user_id']);
    if (!$user) {
        unset($_SESSION['user_id']);
        sendResponse('error', null, 'User session expired.', 401);
    }
    return $user;
}

// Admin role verification helper
function requireAdmin(): array {
    $user = requireAuth();
    if (strtolower($user['role']) !== 'admin') {
        sendResponse('error', null, 'Access denied: Administrator privilege required.', 403);
    }
    return $user;
}
