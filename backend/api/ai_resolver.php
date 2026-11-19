<?php
/**
 * AI Franchise Resolver (library - include only, not an endpoint)
 * ----------------------------------------------------------------
 * Uses the Gemini API (pure cURL, no SDK) to map a media title to:
 *   - franchise_key  : a lowercase, hyphenated root slug shared across media (e.g. "resident-evil")
 *   - search_queries : exact search strings for a related movie / game / anime / book
 *
 * Usage:
 *   require_once __DIR__ . '/ai_resolver.php';
 *   $map = getFranchiseMap('Resident Evil 4', 'Video Game');
 *   // ['franchise_key' => 'resident-evil', 'search_queries' => ['movie' => '...', 'game' => '', ...]]
 *
 * Throws RuntimeException on network / API / parsing failures so callers can fall back gracefully.
 */

// Defense in depth: refuse to run when requested directly over HTTP
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../config/api_keys.php';

const GEMINI_MODELS = [
    'gemini-3.8-flash',
    'gemini-2.5-flash',
    'gemini-3.5-flash',
    'gemini-2.5-flash-lite',
    'gemini-flash-latest',
];

/** Max seconds for one Gemini request, and for all model attempts combined. */
const GEMINI_ATTEMPT_TIMEOUT = 6;
const GEMINI_TOTAL_BUDGET    = 8;

const GEMINI_ENDPOINT_BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';

/** The four cross-media buckets the resolver returns queries for. */
const FRANCHISE_MEDIA_TYPES = ['movie', 'game', 'anime', 'book'];

if (!function_exists('mcdCurlTlsOptions')) {
    /**
     * TLS options shared by all outbound cURL calls.
     * Auto-locates a CA bundle on Windows / WAMP when php.ini does not define one.
     */
    function mcdCurlTlsOptions(): array {
        $knownCaPaths = [
            ini_get('curl.cainfo'),
            ini_get('openssl.cafile'),
            'C:/wamp64/apps/phpmyadmin5.2.1/vendor/composer/ca-bundle/res/cacert.pem',
            'C:/wamp64/bin/php/cacert.pem',
        ];
        foreach ($knownCaPaths as $p) {
            if ($p && file_exists($p)) {
                return [CURLOPT_CAINFO => $p, CURLOPT_SSL_VERIFYPEER => true];
            }
        }
        // Fallback for local development environments lacking root CA bundles
        return [CURLOPT_SSL_VERIFYPEER => false];
    }
}

if (!function_exists('slugifyFranchiseKey')) {
    /** Force any string into a safe lowercase, hyphenated slug (max 100 chars). */
    function slugifyFranchiseKey(string $raw): string {
        $slug = preg_replace('/[^a-z0-9]+/', '-', mb_strtolower(trim($raw), 'UTF-8'));
        return mb_substr(trim((string)$slug, '-'), 0, 100);
    }
}

/**
 * Ask Gemini to resolve the franchise for a title.
 *
 * @param string $title    Media title, e.g. "Resident Evil 4"
 * @param string $category Category label, e.g. "Video Game", "Movie", "Anime", "Novel"
 * @return array{franchise_key: string, search_queries: array{movie: string, game: string, anime: string, book: string}}
 * @throws RuntimeException
 */
function getFranchiseMap(string $title, string $category): array {
    $apiKey = getApiKey('GEMINI');
    if ($apiKey === '') {
        throw new RuntimeException('Gemini API key is not configured (set GEMINI in backend/config/api_keys.php or GEMINI_API_KEY env var).');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL extension is not enabled on the server.');
    }

    $prompt = "Analyze the media title: '{$title}' ({$category}). Respond strictly in JSON with two keys: "
            . "'franchise_key' (a lowercase, hyphenated root slug, e.g., 'resident-evil') and 'search_queries' "
            . "(an object with optimal exact search strings to find a related 'movie', 'game', 'anime', and 'book' "
            . "for this IP. Leave empty if none exists).";

    $payload = [
        'contents' => [[
            'role'  => 'user',
            'parts' => [['text' => $prompt]],
        ]],
        'generationConfig' => [
            'responseMimeType' => 'application/json',
            'temperature'      => 0.2,
        ],
    ];

    $body = false;
    $httpCode = 0;
    $curlErr = '';
    $response = null;

    // Try each model in turn, falling back if deprecated or busy, but never spend more
    // than GEMINI_TOTAL_BUDGET seconds in total so a page load cannot hang on Gemini.
    $deadline = microtime(true) + GEMINI_TOTAL_BUDGET;
    foreach (GEMINI_MODELS as $model) {
        $remaining = $deadline - microtime(true);
        if ($remaining < 1.5) {
            break; // budget used up
        }
        $endpoint = GEMINI_ENDPOINT_BASE . $model . ':generateContent?key=' . urlencode($apiKey);
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_USERAGENT      => 'MCD-Platform/1.0',
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => max(2, (int)ceil(min($remaining, GEMINI_ATTEMPT_TIMEOUT))),
            CURLOPT_FOLLOWLOCATION => false,
        ] + mcdCurlTlsOptions());

        $body     = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($body !== false && $httpCode === 200) {
            $response = json_decode($body, true);
            if (is_array($response) && !empty($response['candidates'])) {
                break; // Succeeded
            }
        }
    }

    if ($body === false) {
        throw new RuntimeException("Could not reach Gemini API: {$curlErr}");
    }
    if (!is_array($response)) {
        $errResp = json_decode((string)$body, true);
        $msg = $errResp['error']['message'] ?? 'Request failed.';
        throw new RuntimeException("Gemini API error ({$httpCode}): {$msg}");
    }

    // Concatenate all non-thought text parts of the first candidate
    $text = '';
    foreach ($response['candidates'][0]['content']['parts'] ?? [] as $part) {
        if (empty($part['thought']) && isset($part['text'])) {
            $text .= $part['text'];
        }
    }
    // Strip accidental ```json fences just in case
    $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($text)));

    $decoded = json_decode($text, true);
    if (!is_array($decoded)) {
        $reason = $response['candidates'][0]['finishReason'] ?? ($response['promptFeedback']['blockReason'] ?? 'unknown');
        throw new RuntimeException("Gemini returned no valid JSON (finish reason: {$reason}).");
    }

    // ---- Normalize / harden the AI output before anything touches the DB ----
    $franchiseKey = slugifyFranchiseKey((string)($decoded['franchise_key'] ?? ''));
    if ($franchiseKey === '') {
        throw new RuntimeException('Gemini response did not include a usable franchise_key.');
    }

    $rawQueries = is_array($decoded['search_queries'] ?? null) ? $decoded['search_queries'] : [];
    $queries = [];
    foreach (FRANCHISE_MEDIA_TYPES as $type) {
        $q = $rawQueries[$type] ?? '';
        $q = is_string($q) ? trim(strip_tags($q)) : '';
        // Treat "none"/"n/a"/"null" style answers as empty
        if (preg_match('/^(none|n\/?a|null|-|empty)$/i', $q)) $q = '';
        $queries[$type] = mb_substr($q, 0, 200);
    }

    return [
        'franchise_key'  => $franchiseKey,
        'search_queries' => $queries,
    ];
}

