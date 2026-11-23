<?php
/**
 * Unified External Metadata Gateway (Admin only)
 * GET backend/api/search_external.php?service=tmdb|rawg|jikan|books|anime|manga&query=...
 *   anime / manga -> AniList GraphQL (https://graphql.anilist.co, no API key)
 *
 * Routes the search to the selected external API via cURL (keys stay server-side)
 * and normalizes every provider's payload into ONE schema-aligned shape:
 *
 * {
 *   "status": "success",
 *   "data": {
 *     "service": "rawg", "category_name": "Video Game",
 *     "results": [{
 *       "external_id", "title", "summary", "release_date" (Y-m-d|null),
 *       "cover_image_url", "banner_image_url", "rating" (0-10), "genre",
 *       "seasons_volumes", "developer_author", "publisher_studio"
 *     }]
 *   },
 *   "message": "..."
 * }
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../config/api_keys.php';
require_once __DIR__ . '/../models/ContentGuard.php';

requireAdmin(); // protect third-party quotas

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    sendResponse('error', null, 'Method not allowed. Use GET.', 405);
}

$query   = trim((string)($_GET['query'] ?? ''));
$service = strtolower(trim((string)($_GET['service'] ?? '')));

if ($query === '' || mb_strlen($query) > 200) {
    sendResponse('error', null, 'A search query between 1 and 200 characters is required.', 400);
}
if (!function_exists('curl_init')) {
    sendResponse('error', null, 'PHP cURL extension is not enabled on the server.', 500);
}

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/** Perform a GET request and return the decoded JSON body, or abort with a JSON error. */
function fetchJson(string $url, string $label, array $headers = []): array {
    $ch = curl_init($url);
    $curlOpts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json'], $headers),
        CURLOPT_USERAGENT      => 'MCD-Platform/1.0',
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_FOLLOWLOCATION => false,
    ];

    // Auto-locate CA bundle for Windows / WAMP if not defined in php.ini
    $knownCaPaths = [
        ini_get('curl.cainfo'),
        ini_get('openssl.cafile'),
        'C:/wamp64/apps/phpmyadmin5.2.1/vendor/composer/ca-bundle/res/cacert.pem',
        'C:/wamp64/bin/php/cacert.pem',
    ];
    $caFound = false;
    foreach ($knownCaPaths as $p) {
        if ($p && file_exists($p)) {
            $curlOpts[CURLOPT_CAINFO] = $p;
            $curlOpts[CURLOPT_SSL_VERIFYPEER] = true;
            $caFound = true;
            break;
        }
    }
    if (!$caFound) {
        // Fallback for local development environments lacking root CA bundles
        $curlOpts[CURLOPT_SSL_VERIFYPEER] = false;
    }

    curl_setopt_array($ch, $curlOpts);
    $body     = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        // Never echo $url – it may contain an API key
        sendResponse('error', null, "Could not reach {$label}: {$curlErr}", 502);
    }
    $decoded = json_decode($body, true);

    if ($httpCode === 429) {
        sendResponse('error', null, "{$label} rate limit reached. Please wait a moment and retry.", 429);
    }
    if ($httpCode !== 200 || !is_array($decoded)) {
        $msg = $decoded['status_message']        // TMDB
            ?? $decoded['error']['message']      // Google
            ?? $decoded['message']               // Jikan
            ?? $decoded['error']                 // RAWG
            ?? 'Request failed.';
        if (is_array($msg)) $msg = 'Request failed.';
        sendResponse('error', null, "{$label} error ({$httpCode}): {$msg}", 502);
    }
    return $decoded;
}

/** Normalize partial/ISO dates ("2005", "2005-03", "2005-03-01T00:00:00+00:00") to Y-m-d or null. */
function normalizeDate($raw): ?string {
    $raw = trim((string)$raw);
    if ($raw === '') return null;
    if (preg_match('/^(\d{4})(?:-(\d{2}))?(?:-(\d{2}))?/', $raw, $m)) {
        $y = (int)$m[1]; $mo = (int)($m[2] ?? 1) ?: 1; $d = (int)($m[3] ?? 1) ?: 1;
        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }
    return null;
}

/** Strip HTML, collapse whitespace. */
function cleanText($raw): string {
    $text = html_entity_decode(strip_tags((string)$raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $text));
}

/** Build one normalized result row. */
function normalized(array $f): array {
    $rating = isset($f['rating']) && $f['rating'] !== null ? round(max(0, min(10, (float)$f['rating'])), 1) : 0.0;
    $genre  = $f['genre'] ?? '';
    return [
        'external_id'      => (string)($f['external_id'] ?? ''),
        'title'            => cleanText($f['title'] ?? ''),
        'summary'          => cleanText($f['summary'] ?? ''),
        'release_date'     => normalizeDate($f['release_date'] ?? ''),
        'cover_image_url'  => ($f['cover_image_url'] ?? null) ?: null,
        'banner_image_url' => $f['banner_image_url'] ?? null,
        'rating'           => $rating,
        'genre'            => mb_substr($genre !== '' ? $genre : 'Uncategorized', 0, 100),
        'seasons_volumes'  => $f['seasons_volumes'] ?? null,
        'developer_author' => isset($f['developer_author']) && $f['developer_author'] !== '' ? mb_substr($f['developer_author'], 0, 150) : null,
        'publisher_studio' => isset($f['publisher_studio']) && $f['publisher_studio'] !== '' ? mb_substr($f['publisher_studio'], 0, 150) : null,
    ];
}

/** Join the 'name' field of a list of objects. */
function joinNames(array $list, int $limit = 4, string $sep = ' / '): string {
    $names = array_filter(array_map(fn($x) => is_array($x) ? ($x['name'] ?? '') : (string)$x, $list));
    return implode($sep, array_slice(array_unique($names), 0, $limit));
}

/**
 * Franchise slug generator: strips subtitles, numbers and special characters
 * into a lowercase slug, e.g. "Resident Evil 4: Remake" -> "resident-evil".
 */
function generateFranchiseKey(string $title): string {
    $parts = preg_split('/(?::\s+|\s+[\-\x{2013}\x{2014}]\s+)/u', $title);   // drop subtitle
    $main  = $parts[0] ?? $title;
    $main  = preg_replace('/\b\d+(?:st|nd|rd|th)?\b|\d+/ui', ' ', $main);      // drop numbers / ordinals
    $slug  = preg_replace('/[^a-z0-9]+/u', '-', mb_strtolower($main, 'UTF-8'));
    $slug  = trim($slug, '-');
    return $slug !== '' ? $slug : 'unknown';
}

/** POST a GraphQL query and return the decoded body, or abort with a JSON error. */
function fetchGraphQL(string $url, string $query, array $variables, string $label): array {
    $ch = curl_init($url);
    $curlOpts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode(['query' => $query, 'variables' => $variables]),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_USERAGENT      => 'MCD-Discovery-Platform/1.0',
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_FOLLOWLOCATION => false,
    ];

    // Same CA-bundle discovery as fetchJson()
    $knownCaPaths = [
        ini_get('curl.cainfo'),
        ini_get('openssl.cafile'),
        'C:/wamp64/apps/phpmyadmin5.2.1/vendor/composer/ca-bundle/res/cacert.pem',
        'C:/wamp64/bin/php/cacert.pem',
    ];
    $caFound = false;
    foreach ($knownCaPaths as $p) {
        if ($p && file_exists($p)) {
            $curlOpts[CURLOPT_CAINFO] = $p;
            $curlOpts[CURLOPT_SSL_VERIFYPEER] = true;
            $caFound = true;
            break;
        }
    }
    if (!$caFound) {
        $curlOpts[CURLOPT_SSL_VERIFYPEER] = false;
    }

    curl_setopt_array($ch, $curlOpts);
    $body     = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        sendResponse('error', null, "Could not reach {$label}: {$curlErr}", 502);
    }
    if ($httpCode === 429) {
        sendResponse('error', null, "{$label} rate limit reached. Please wait a moment and retry.", 429);
    }
    $decoded = json_decode($body, true);
    if ($httpCode !== 200 || !is_array($decoded) || !empty($decoded['errors'])) {
        $msg = $decoded['errors'][0]['message'] ?? 'Request failed.';
        sendResponse('error', null, "{$label} error ({$httpCode}): {$msg}", 502);
    }
    return $decoded;
}

// ---------------------------------------------------------------------------
// Service routing
// ---------------------------------------------------------------------------
$results = [];

switch ($service) {

    // ------------------------ ANIME / MANGA (AniList) ---------------------
    case 'anime':
    case 'manga':
        $categoryName = $service === 'anime' ? 'Anime' : 'Manga';
        $gql = <<<'GQL'
query ($search: String, $type: MediaType) {
  Page(page: 1, perPage: 10) {
    media(search: $search, type: $type, isAdult: false) {
      id
      title { romaji english }
      coverImage { large }
      bannerImage
      description
      averageScore
      genres
      startDate { year month day }
      episodes
      chapters
      volumes
      studios(isMain: true) { nodes { name } }
      staff(perPage: 3) { nodes { name { full } } }
    }
  }
}
GQL;
        $json = fetchGraphQL('https://graphql.anilist.co', $gql, [
            'search' => $query,
            'type'   => $service === 'anime' ? 'ANIME' : 'MANGA',
        ], 'AniList');

        foreach ($json['data']['Page']['media'] ?? [] as $item) {
            $title    = ($item['title']['english'] ?? '') ?: ($item['title']['romaji'] ?? '');
            $poster   = $item['coverImage']['large'] ?? null;
            $banner   = $item['bannerImage'] ?? null;
            $synopsis = cleanText(strip_tags((string)($item['description'] ?? '')));
            
            $year  = $item['startDate']['year'] ?? null;
            $month = $item['startDate']['month'] ?? 1;
            $day   = $item['startDate']['day'] ?? 1;
            $releaseDate = $year ? sprintf('%04d-%02d-%02d', $year, $month ?: 1, $day ?: 1) : '';

            $rating = !empty($item['averageScore']) ? round((float)$item['averageScore'] / 10, 1) : 0.0;
            $genres = !empty($item['genres']) ? implode(', ', array_slice($item['genres'], 0, 4)) : ($service === 'anime' ? 'Anime' : 'Manga');

            $episodes = $item['episodes'] ?? null;
            $vols = $item['volumes'] ?? null;
            $chaps = $item['chapters'] ?? null;
            if ($service === 'anime') {
                $seasonVol = $episodes ? ($episodes > 26 ? ceil($episodes / 24) . " Seasons ({$episodes} Episodes)" : "1 Season ({$episodes} Episodes)") : "1 Season";
            } else {
                $seasonVol = $vols ? "{$vols} Volumes" : ($chaps ? "{$chaps} Chapters" : "1 Volume");
            }

            $studio = $item['studios']['nodes'][0]['name'] ?? ($service === 'anime' ? 'Anime Studio' : 'Manga Serialization');
            $author = $item['staff']['nodes'][0]['name']['full'] ?? null;

            $row = normalized([
                'external_id'      => $item['id'] ?? '',
                'title'            => $title,
                'summary'          => $synopsis,
                'release_date'     => $releaseDate,
                'cover_image_url'  => $poster,
                'banner_image_url' => $banner,
                'rating'           => $rating,
                'genre'            => $genres,
                'seasons_volumes'  => $seasonVol,
                'developer_author' => $author,
                'publisher_studio' => $studio,
            ]);
            // Extra fields requested for anime/manga results
            $row['category']      = $categoryName;
            $row['poster_url']    = $poster;
            $row['synopsis']      = $synopsis;
            $row['release_year']  = $year ? (int)$year : null;
            $row['franchise_key'] = generateFranchiseKey($title);
            $results[] = $row;
        }
        break;

    // ------------------------------- MOVIES -------------------------------
    case 'tmdb':
        $categoryName = 'Movie';
        $key = getApiKey('TMDB');
        if ($key === '') sendResponse('error', null, 'TMDB API key is not configured on the server.', 500);

        $params  = ['query' => $query, 'include_adult' => 'false', 'language' => 'en-US', 'page' => 1];
        $headers = [];
        if (str_starts_with($key, 'eyJ')) {           // v4 Read Access Token
            $headers[] = 'Authorization: Bearer ' . $key;
        } else {                                       // v3 API key
            $params['api_key'] = $key;
        }
        $json = fetchJson('https://api.themoviedb.org/3/search/movie?' . http_build_query($params), 'TMDB', $headers);

        $tmdbGenres = [
            28 => 'Action', 12 => 'Adventure', 16 => 'Animation', 35 => 'Comedy', 80 => 'Crime',
            99 => 'Documentary', 18 => 'Drama', 10751 => 'Family', 14 => 'Fantasy', 36 => 'History',
            27 => 'Horror', 10402 => 'Music', 9648 => 'Mystery', 10749 => 'Romance',
            878 => 'Science Fiction', 10770 => 'TV Movie', 53 => 'Thriller', 10752 => 'War', 37 => 'Western',
        ];
        foreach ($json['results'] ?? [] as $m) {
            if (ContentGuard::tmdbIsAdult($m)) continue; // adult content is never offered for import
            $genres = array_map(fn($id) => $tmdbGenres[(int)$id] ?? null, $m['genre_ids'] ?? []);
            $results[] = normalized([
                'external_id'      => $m['id'] ?? '',
                'title'            => $m['title'] ?? '',
                'summary'          => $m['overview'] ?? '',
                'release_date'     => $m['release_date'] ?? '',
                'cover_image_url'  => !empty($m['poster_path'])   ? 'https://image.tmdb.org/t/p/w500'  . $m['poster_path']   : null,
                'banner_image_url' => !empty($m['backdrop_path']) ? 'https://image.tmdb.org/t/p/w1280' . $m['backdrop_path'] : null,
                'rating'           => $m['vote_average'] ?? 0,           // already 0-10
                'genre'            => joinNames(array_filter($genres)),
                'seasons_volumes'  => '1 Season (Feature Film)',
                'developer_author' => 'Cinematic Production Team',
                'publisher_studio' => 'Cinema Studio Release',
            ]);
        }
        break;

    // ----------------------------- VIDEO GAMES ----------------------------
    case 'rawg':
        $categoryName = 'Video Game';
        $key = getApiKey('RAWG');
        if ($key === '') sendResponse('error', null, 'RAWG API key is not configured on the server.', 500);

        $json = fetchJson('https://api.rawg.io/api/games?' . http_build_query([
            'key' => $key, 'search' => $query, 'page_size' => 20, 'search_precise' => 'true',
        ]), 'RAWG');

        foreach ($json['results'] ?? [] as $g) {
            if (ContentGuard::rawgIsAdult($g)) continue; // adult content is never offered for import
            $platforms = array_map(fn($p) => $p['platform'] ?? [], $g['platforms'] ?? []);
            $platformText = joinNames($platforms, 6, ', ');
            
            // Extract developer / publisher or tags from RAWG game
            $tags = array_map(fn($t) => $t['name'] ?? '', $g['tags'] ?? []);
            $devName = !empty($g['developers'][0]['name']) ? $g['developers'][0]['name'] : 'Game Development Studio';
            $pubName = !empty($g['publishers'][0]['name']) ? $g['publishers'][0]['name'] : 'Game Publisher';

            $gameTitle = $g['name'] ?? '';
            $isComplete = stripos($gameTitle, 'complete') !== false || stripos($gameTitle, 'goty') !== false || stripos($gameTitle, 'edition') !== false;
            $isExpansion = stripos($gameTitle, 'expansion') !== false || stripos($gameTitle, 'dlc') !== false;
            $gameSeason = $isComplete ? '1 Season (Complete Edition)' : ($isExpansion ? '1 Season (Expansion / DLC)' : '1 Season (Base Game)');

            $results[] = normalized([
                'external_id'      => $g['id'] ?? '',
                'title'            => $gameTitle,
                'summary'          => $platformText !== '' ? "Available on {$platformText}. Features dynamic gameplay, immersive storytelling, and responsive mechanics." : "An acclaimed interactive video game experience.",
                'release_date'     => $g['released'] ?? '',
                'cover_image_url'  => $g['background_image'] ?? null,
                'banner_image_url' => $g['background_image'] ?? null,
                'rating'           => isset($g['rating']) ? (float)$g['rating'] * 2 : 0,   // 0-5 -> 0-10
                'genre'            => joinNames($g['genres'] ?? []),
                'seasons_volumes'  => $gameSeason,
                'developer_author' => $devName,
                'publisher_studio' => $pubName,
            ]);
        }
        break;

    // -------------------------------- ANIME -------------------------------
    case 'jikan':
        $categoryName = 'Anime';
        $json = fetchJson('https://api.jikan.moe/v4/anime?' . http_build_query([
            'q' => $query, 'limit' => 20, 'sfw' => 'true',
        ]), 'Jikan');

        foreach ($json['data'] ?? [] as $a) {
            if (ContentGuard::jikanIsAdult($a)) continue; // adult content is never offered for import
            $episodes = $a['episodes'] ?? null;
            $animeSeason = $episodes ? ($episodes > 26 ? ceil($episodes / 24) . " Seasons ({$episodes} Episodes)" : "1 Season ({$episodes} Episodes)") : "1 Season";
            $results[] = normalized([
                'external_id'      => $a['mal_id'] ?? '',
                'title'            => ($a['title_english'] ?? '') ?: ($a['title'] ?? ''),
                'summary'          => preg_replace('/\[Written by MAL Rewrite\]/i', '', (string)($a['synopsis'] ?? '')),
                'release_date'     => $a['aired']['from'] ?? '',
                'cover_image_url'  => $a['images']['jpg']['large_image_url'] ?? ($a['images']['jpg']['image_url'] ?? null),
                'rating'           => $a['score'] ?? 0,                    // already 0-10
                'genre'            => joinNames(array_merge($a['genres'] ?? [], $a['themes'] ?? [])),
                'seasons_volumes'  => $animeSeason,
                'publisher_studio' => joinNames($a['studios'] ?? [], 3, ', '),
            ]);
        }
        break;

    // -------------------------------- NOVELS ------------------------------
    case 'books':
        $categoryName = 'Novel';
        $params = ['q' => $query, 'maxResults' => 20, 'printType' => 'books', 'orderBy' => 'relevance'];
        $key = getApiKey('GOOGLE_BOOKS');
        if ($key !== '') $params['key'] = $key;   // optional for Google Books

        $json = fetchJson('https://www.googleapis.com/books/v1/volumes?' . http_build_query($params), 'Google Books');

        foreach ($json['items'] ?? [] as $b) {
            $v = $b['volumeInfo'] ?? [];
            if (ContentGuard::bookIsAdult($v)) continue; // adult content is never offered for import
            $thumb = $v['imageLinks']['thumbnail'] ?? ($v['imageLinks']['smallThumbnail'] ?? null);
            if ($thumb) {
                $thumb = preg_replace('#^http://#', 'https://', $thumb);
                $thumb = str_replace('&edge=curl', '', $thumb);
            }
            $title = trim(($v['title'] ?? '') . (!empty($v['subtitle']) ? ': ' . $v['subtitle'] : ''));
            $bookVolume = !empty($v['pageCount']) ? "1 Volume ({$v['pageCount']} Pages)" : "1 Volume";
            $results[] = normalized([
                'external_id'      => $b['id'] ?? '',
                'title'            => $title,
                'summary'          => $v['description'] ?? '',
                'release_date'     => $v['publishedDate'] ?? '',
                'cover_image_url'  => $thumb,
                'rating'           => isset($v['averageRating']) ? (float)$v['averageRating'] * 2 : 0, // 0-5 -> 0-10
                'genre'            => joinNames($v['categories'] ?? []),
                'seasons_volumes'  => $bookVolume,
                'developer_author' => joinNames($v['authors'] ?? [], 3, ', '),
                'publisher_studio' => $v['publisher'] ?? '',
            ]);
        }
        break;

    default:
        sendResponse('error', null, 'Unsupported service. Use one of: tmdb, rawg, jikan, books, anime, manga.', 400);
}

// Drop rows without a usable title
$results = array_values(array_filter($results, fn($r) => $r['title'] !== '' && $r['external_id'] !== '' && !ContentGuard::isAdult($r)));

sendResponse('success', [
    'service'       => $service,
    'category_name' => $categoryName,
    'results'       => $results,
], count($results) . " result(s) from {$service}.");
