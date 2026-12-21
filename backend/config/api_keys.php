<?php
/**
 * Centralized Third-Party API Credentials (SERVER-SIDE ONLY)
 * -----------------------------------------------------------
 * - Never echo/include this in frontend assets; never commit real keys (.gitignore'd).
 * - Direct HTTP access is blocked by backend/config/.htaccess AND the guard below.
 * - An environment variable named <SERVICE>_API_KEY (e.g. RAWG_API_KEY) overrides
 *   the value in this file, so production servers don't need keys on disk.
 *
 * Services:
 *   TMDB         - required (v3 API key or v4 Read Access Token)   https://www.themoviedb.org/settings/api
 *   RAWG         - required                                         https://rawg.io/apidocs
 *   GOOGLE_BOOKS - optional (works keyless with a low daily quota) https://console.cloud.google.com/
 *   GEMINI       - required for AI franchise resolver               https://aistudio.google.com/apikey
 */

// Defense in depth: refuse to run when requested directly (even if .htaccess is bypassed)
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit;
}

if (!defined('API_KEYS')) {
    define('API_KEYS', [
        'TMDB'         => '5cb41b9881417281d7d55763afd2ff41',
        'RAWG'         => '29b5a0c4fe834e6abd1f5a05423440b0',
        'GOOGLE_BOOKS' => '[AIzaSyBMb7ncHIdiJIpXlNAyBIRYbiLS50m9KEQ]',
        'GEMINI'       => 'AQ.Ab8RN6KgILVAHzVYErXzwUZhpyTfp7ckpDSPe_L2yuBtM4Yflw',
    ]);
}

/**
 * Resolve an API key: env var first, then the array above.
 * Returns '' when the key is missing or still a placeholder.
 * Automatically strips accidental brackets [ ] or surrounding whitespace.
 */
if (!function_exists('getApiKey')) {
    function getApiKey(string $service): string {  // Read a key (env var first, then this file)
        $service = strtoupper($service);
        $key = getenv($service . '_API_KEY') ?: (API_KEYS[$service] ?? '');
        $key = trim((string)$key, "[] \t\n\r\0\x0B");
        return (str_starts_with($key, 'PASTE_') || $key === '') ? '' : $key;
    }
}
