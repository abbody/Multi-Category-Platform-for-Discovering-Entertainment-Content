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

// ---------------------------------------------------------------------------
// Input validation helpers. Each one returns a clean value or ends the request
// with a JSON 400, so endpoints never see arrays/objects where text is expected.
// ---------------------------------------------------------------------------

function inputError(string $message): void {
    sendResponse('error', null, $message, 400);
}

/** Plain text: must be a scalar, valid UTF-8, no control characters, max $max chars. */
function inText($value, int $max, string $label, bool $required = false): string {
    if ($value === null) {
        $value = '';
    }
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        inputError("{$label} must be text.");
    }
    $v = trim((string)$value);
    if (!mb_check_encoding($v, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $v)) {
        inputError("{$label} contains invalid characters.");
    }
    if ($required && $v === '') {
        inputError("{$label} is required.");
    }
    if (mb_strlen($v, 'UTF-8') > $max) {
        inputError("{$label} must be at most {$max} characters.");
    }
    return $v;
}

/** Every field of a flat JSON body must be text/number/bool/null: a list or object would be saved as "Array". */
function inFlatBody(array $input): void {
    foreach ($input as $key => $value) {
        if ($value !== null && !is_scalar($value)) {
            inputError(inText($key, 60, 'Field') . ' must be text.');
        }
    }
}

/** Whole number in [$min, $max]. Returns null when absent/empty and not required. */
function inInt($value, int $min, int $max, string $label, bool $required = false): ?int {
    if ($value === null || $value === '') {
        if ($required) {
            inputError("{$label} is required.");
        }
        return null;
    }
    if (!is_int($value) && !(is_string($value) && preg_match('/^\d{1,9}$/', $value))) {
        inputError("{$label} must be a whole number.");
    }
    $n = (int)$value;
    if ($n < $min || $n > $max) {
        inputError("{$label} must be between {$min} and {$max}.");
    }
    return $n;
}

/** Rating 0-10 with one decimal. Returns null when absent/empty. */
function inRating($value, string $label = 'Rating'): ?float {
    if ($value === null || $value === '') {
        return null;
    }
    if (!(is_int($value) || is_float($value) || (is_string($value) && is_numeric($value)))) {
        inputError("{$label} must be a number.");
    }
    $n = (float)$value;
    if (!is_finite($n) || $n < 0 || $n > 10) {
        inputError("{$label} must be between 0 and 10.");
    }
    return round($n, 1);
}

/** Strict YYYY-MM-DD calendar date between 1800 and 2100. Returns '' when absent and not required. */
function inDate($value, string $label, bool $required = false): string {
    $v = inText($value, 10, $label, $required);
    if ($v === '') {
        return '';
    }
    $dt = DateTime::createFromFormat('!Y-m-d', $v);
    if (!$dt || $dt->format('Y-m-d') !== $v || (int)$dt->format('Y') < 1800 || (int)$dt->format('Y') > 2100) {
        inputError("{$label} must be a valid date (YYYY-MM-DD).");
    }
    return $v;
}

/** Image reference: an image uploaded through upload.php, or an https URL. Returns '' when absent and not required. */
function inImageUrl($value, string $label, bool $required = false): string {
    $v = inText($value, 2000, $label, $required);
    if ($v === '') {
        return '';
    }
    if (preg_match('#^\./uploads/mcd_\d{8}_\d{6}_[a-f0-9]{16}\.(jpg|png|webp|gif|avif)$#', $v)) {
        return $v;
    }
    $parts = filter_var($v, FILTER_VALIDATE_URL) ? parse_url($v) : false;
    if (!$parts || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
        inputError("{$label} must be an https image URL or an uploaded image.");
    }
    return $v;
}

/** Boolean flag: accepts true/false/1/0/"1"/"0"/absent. */
function inFlag($value, string $label): int {
    if ($value === null || $value === false || $value === 0 || $value === '0' || $value === '') {
        return 0;
    }
    if ($value === true || $value === 1 || $value === '1') {
        return 1;
    }
    inputError("{$label} must be true or false.");
    return 0;
}

/** Ends the request with a 400 if the item (title/genre/summary...) is adult content. */
function inNoAdultContent(array $item): void {
    require_once __DIR__ . '/../models/ContentGuard.php';
    if (ContentGuard::isAdult($item)) {
        inputError(ContentGuard::MESSAGE);
    }
}

/** An existing category id (checked against the Category table). */
function inCategoryId($value): int {
    $id = inInt($value, 1, 999999, 'Category', true);
    require_once __DIR__ . '/../models/Content.php';
    foreach (Content::getCategories() as $cat) {
        if ((int)$cat['category_id'] === $id) {
            return $id;
        }
    }
    inputError('Category does not exist.');
    return 0;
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
