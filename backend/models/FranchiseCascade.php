<?php
/**
 * Franchise Cascade Engine (shared by import_item.php and franchise.php)
 * ----------------------------------------------------------------------
 * - Provider fetch helpers (TMDB / RAWG / Jikan / Google Books) via parallel cURL
 * - Normalization of provider results into Content rows
 * - Linking existing catalog items + inserting missing ones under one franchise_key
 */
require_once __DIR__ . '/../../config/db_connect.php';
require_once __DIR__ . '/../config/api_keys.php';
require_once __DIR__ . '/../api/ai_resolver.php';
require_once __DIR__ . '/ContentGuard.php';
/** AI media bucket => target catalog category + provider label. */
const CASCADE_TARGETS = [
    'movie' => ['category' => 'Movie',      'provider' => 'TMDB'],
    'game'  => ['category' => 'Video Game', 'provider' => 'RAWG'],
    'anime' => ['category' => 'Anime',      'provider' => 'Jikan'],
    'book'  => ['category' => 'Novel',      'provider' => 'Google Books'],
];

const PLACEHOLDER_COVER = 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=800&q=80';

// ===========================================================================
// Helpers
// ===========================================================================

/** Plain text, trimmed and length-limited; null if empty and $nullable. */
function impText($raw, int $max, bool $nullable = false): ?string {
    $v = html_entity_decode(strip_tags((string)$raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $v = trim(preg_replace('/\s+/u', ' ', $v));
    if ($v === '') return $nullable ? null : '';
    return mb_substr($v, 0, $max);
}

/** Accept only https image URLs from the external providers we integrate with. */
function impSafeImageUrl($url): ?string {
    $url = trim((string)$url);
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) return null;
    $parts = parse_url($url);
    if (($parts['scheme'] ?? '') !== 'https') return null;
    $allowedHosts = [
        'image.tmdb.org', 'media.rawg.io', 'cdn.myanimelist.net', 's4.anilist.co',
        'books.google.com', 'books.googleusercontent.com',
    ];
    return in_array(strtolower($parts['host'] ?? ''), $allowedHosts, true) ? $url : null;
}

/** Normalize partial/ISO dates ("2005", "2005-03", "2005-03-01T00:00:00+00:00") to Y-m-d or null. */
function impDate($raw): ?string {
    if (preg_match('/^(\d{4})(?:-(\d{2}))?(?:-(\d{2}))?/', trim((string)$raw), $m)) {
        $y = (int)$m[1]; $mo = (int)($m[2] ?? 1) ?: 1; $d = (int)($m[3] ?? 1) ?: 1;
        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }
    return null;
}

/** Join the 'name' field of a list of objects. */
function impJoinNames(array $list, int $limit = 4, string $sep = ' / '): string {
    $names = array_filter(array_map(fn($x) => is_array($x) ? ($x['name'] ?? '') : (string)$x, $list));
    return implode($sep, array_slice(array_unique($names), 0, $limit));
}

/** Local fallback slug when Gemini is unavailable: "Resident Evil 4: Remake" -> "resident-evil". */
function impLocalFranchiseKey(string $title): string {
    $parts = preg_split('/(?::\s+|\s+[\-\x{2013}\x{2014}]\s+)/u', $title);
    $main  = preg_replace('/\b\d+(?:st|nd|rd|th)?\b|\d+/ui', ' ', $parts[0] ?? $title);
    $slug  = slugifyFranchiseKey($main);
    return $slug !== '' ? $slug : 'unknown';
}

/**
 * Convert a loosely-shaped row into DB-ready Content fields, or null if it lacks title/date.
 */
function impBuildRow(array $f): ?array {
    $title = impText($f['title'] ?? '', 255);
    $date  = impDate($f['release_date'] ?? '');
    if ($title === '' || $date === null) return null;
    return [
        'title'            => $title,
        'summary'          => impText($f['summary'] ?? '', 65000) ?: 'No synopsis available.',
        'release_date'     => $date,
        'genre'            => impText($f['genre'] ?? '', 100) ?: 'Uncategorized',
        'rating'           => round(max(0.0, min(10.0, (float)($f['rating'] ?? 0))), 1),
        'seasons_volumes'  => impText($f['seasons_volumes'] ?? '', 100, true),
        'developer_author' => impText($f['developer_author'] ?? '', 150, true),
        'publisher_studio' => impText($f['publisher_studio'] ?? '', 150, true),
        'cover_image_url'  => impSafeImageUrl($f['cover_image_url'] ?? '') ?? PLACEHOLDER_COVER,
        'banner_image_url' => impSafeImageUrl($f['banner_image_url'] ?? ''),
    ];
}

/**
 * Build the provider search request for a media type.
 * @return array{url: string, headers: array}|string  request spec, or an error string if not configured
 */
function impProviderRequest(string $type, string $query) {
    switch ($type) {
        case 'movie':
            $key = getApiKey('TMDB');
            if ($key === '') return 'TMDB API key is not configured.';
            $params  = ['query' => $query, 'include_adult' => 'false', 'language' => 'en-US', 'page' => 1];
            $headers = [];
            if (str_starts_with($key, 'eyJ')) $headers[] = 'Authorization: Bearer ' . $key; // v4 token
            else $params['api_key'] = $key;                                                   // v3 key
            return ['url' => 'https://api.themoviedb.org/3/search/movie?' . http_build_query($params), 'headers' => $headers];

        case 'game':
            $key = getApiKey('RAWG');
            if ($key === '') return 'RAWG API key is not configured.';
            return ['url' => 'https://api.rawg.io/api/games?' . http_build_query([
                'key' => $key, 'search' => $query, 'page_size' => 5, 'search_precise' => 'true',
            ]), 'headers' => []];

        case 'anime':
            return ['url' => 'https://api.jikan.moe/v4/anime?' . http_build_query([
                'q' => $query, 'limit' => 5, 'sfw' => 'true',
            ]), 'headers' => []];

        case 'book':
            $params = ['q' => $query, 'maxResults' => 5, 'printType' => 'books', 'orderBy' => 'relevance'];
            $key = getApiKey('GOOGLE_BOOKS');
            if ($key !== '') $params['key'] = $key; // optional
            return ['url' => 'https://www.googleapis.com/books/v1/volumes?' . http_build_query($params), 'headers' => []];
    }
    return 'Unsupported media type.';
}

/**
 * Pick the top result from a provider response and map it to Content fields.
 * Uses the first result that has a usable title + release date (Content.release_date is NOT NULL).
 */
function impParseTopResult(string $type, array $json): ?array {
    $candidates = [];
    switch ($type) {
        case 'movie':
            $tmdbGenres = [
                28 => 'Action', 12 => 'Adventure', 16 => 'Animation', 35 => 'Comedy', 80 => 'Crime',
                99 => 'Documentary', 18 => 'Drama', 10751 => 'Family', 14 => 'Fantasy', 36 => 'History',
                27 => 'Horror', 10402 => 'Music', 9648 => 'Mystery', 10749 => 'Romance',
                878 => 'Science Fiction', 10770 => 'TV Movie', 53 => 'Thriller', 10752 => 'War', 37 => 'Western',
            ];
            foreach (array_slice($json['results'] ?? [], 0, 5) as $m) {
                $genres = array_filter(array_map(fn($id) => $tmdbGenres[(int)$id] ?? null, $m['genre_ids'] ?? []));
                $candidates[] = [
                    'title'            => $m['title'] ?? '',
                    'summary'          => $m['overview'] ?? '',
                    'release_date'     => $m['release_date'] ?? '',
                    'cover_image_url'  => !empty($m['poster_path'])   ? 'https://image.tmdb.org/t/p/w500'  . $m['poster_path']   : null,
                    'banner_image_url' => !empty($m['backdrop_path']) ? 'https://image.tmdb.org/t/p/w1280' . $m['backdrop_path'] : null,
                    'rating'           => $m['vote_average'] ?? 0,
                    'genre'            => impJoinNames($genres),
                    'seasons_volumes'  => '1 Season (Feature Film)',
                    'is_adult'         => ContentGuard::tmdbIsAdult($m),
                ];
            }
            break;

        case 'game':
            foreach (array_slice($json['results'] ?? [], 0, 5) as $g) {
                $platforms = impJoinNames(array_map(fn($p) => $p['platform'] ?? [], $g['platforms'] ?? []), 6, ', ');
                $candidates[] = [
                    'title'            => $g['name'] ?? '',
                    'summary'          => $platforms !== ''
                        ? "Available on {$platforms}. Features dynamic gameplay, immersive storytelling, and responsive mechanics."
                        : 'An acclaimed interactive video game experience.',
                    'release_date'     => $g['released'] ?? '',
                    'cover_image_url'  => $g['background_image'] ?? null,
                    'banner_image_url' => $g['background_image'] ?? null,
                    'rating'           => isset($g['rating']) ? (float)$g['rating'] * 2 : 0, // 0-5 -> 0-10
                    'genre'            => impJoinNames($g['genres'] ?? []),
                    'seasons_volumes'  => '1 Season (Base Game)',
                    'is_adult'         => ContentGuard::rawgIsAdult($g),
                ];
            }
            break;

        case 'anime':
            foreach (array_slice($json['data'] ?? [], 0, 5) as $a) {
                $eps = $a['episodes'] ?? null;
                $candidates[] = [
                    'title'            => ($a['title_english'] ?? '') ?: ($a['title'] ?? ''),
                    'summary'          => preg_replace('/\[Written by MAL Rewrite\]/i', '', (string)($a['synopsis'] ?? '')),
                    'release_date'     => $a['aired']['from'] ?? '',
                    'cover_image_url'  => $a['images']['jpg']['large_image_url'] ?? ($a['images']['jpg']['image_url'] ?? null),
                    'rating'           => $a['score'] ?? 0,
                    'genre'            => impJoinNames(array_merge($a['genres'] ?? [], $a['themes'] ?? [])),
                    'seasons_volumes'  => $eps ? ($eps > 26 ? ceil($eps / 24) . " Seasons ({$eps} Episodes)" : "1 Season ({$eps} Episodes)") : '1 Season',
                    'publisher_studio' => impJoinNames($a['studios'] ?? [], 3, ', '),
                    'is_adult'         => ContentGuard::jikanIsAdult($a),
                ];
            }
            break;

        case 'book':
            foreach (array_slice($json['items'] ?? [], 0, 5) as $b) {
                $v = $b['volumeInfo'] ?? [];
                $thumb = $v['imageLinks']['thumbnail'] ?? ($v['imageLinks']['smallThumbnail'] ?? null);
                if ($thumb) $thumb = str_replace('&edge=curl', '', preg_replace('#^http://#', 'https://', $thumb));
                $candidates[] = [
                    'title'            => trim(($v['title'] ?? '') . (!empty($v['subtitle']) ? ': ' . $v['subtitle'] : '')),
                    'summary'          => $v['description'] ?? '',
                    'release_date'     => $v['publishedDate'] ?? '',
                    'cover_image_url'  => $thumb,
                    'rating'           => isset($v['averageRating']) ? (float)$v['averageRating'] * 2 : 0,
                    'genre'            => impJoinNames($v['categories'] ?? []),
                    'seasons_volumes'  => !empty($v['pageCount']) ? "1 Volume ({$v['pageCount']} Pages)" : '1 Volume',
                    'developer_author' => impJoinNames($v['authors'] ?? [], 3, ', '),
                    'publisher_studio' => $v['publisher'] ?? '',
                    'is_adult'         => ContentGuard::bookIsAdult($v),
                ];
            }
            break;
    }

    foreach ($candidates as $c) {
        if (ContentGuard::isAdult($c)) continue; // never import adult content
        $row = impBuildRow($c);
        if ($row !== null) return $row;
    }
    return null;
}

/**
 * Fire all provider requests concurrently (curl_multi) and return decoded bodies keyed by media type.
 * @param array<string, array{url: string, headers: array}> $requests
 * @return array<string, array{ok: bool, json?: array, error?: string}>
 */
function impFetchParallel(array $requests): array {
    $mh = curl_multi_init();
    $handles = [];
    foreach ($requests as $type => $req) {
        $ch = curl_init($req['url']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json'], $req['headers']),
            CURLOPT_USERAGENT      => 'MCD-Platform/1.0',
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_FOLLOWLOCATION => false,
        ] + mcdCurlTlsOptions());
        curl_multi_add_handle($mh, $ch);
        $handles[$type] = $ch;
    }

    // curl_error() is empty for multi handles, so collect per-handle result codes here
    $results = [];
    do {
        $status = curl_multi_exec($mh, $running);
        if ($running) curl_multi_select($mh, 1.0);
        while ($info = curl_multi_info_read($mh)) {
            $results[spl_object_id($info['handle'])] = $info['result'];
        }
    } while ($running && $status === CURLM_OK);
    while ($info = curl_multi_info_read($mh)) {
        $results[spl_object_id($info['handle'])] = $info['result'];
    }

    $out = [];
    foreach ($handles as $type => $ch) {
        $body  = curl_multi_getcontent($ch);
        $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errNo = $results[spl_object_id($ch)] ?? CURLE_OK;
        $err   = $errNo !== CURLE_OK ? curl_strerror($errNo) : '';
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);

        $label = CASCADE_TARGETS[$type]['provider'];
        $json  = is_string($body) ? json_decode($body, true) : null;
        if ($err !== '' || $code === 0) {
            $out[$type] = ['ok' => false, 'error' => "Could not reach {$label}" . ($err ? ": {$err}" : '.')];
        } elseif ($code === 429) {
            $out[$type] = ['ok' => false, 'error' => "{$label} rate limit reached."];
        } elseif ($code !== 200 || !is_array($json)) {
            $out[$type] = ['ok' => false, 'error' => "{$label} returned HTTP {$code}."];
        } else {
            $out[$type] = ['ok' => true, 'json' => $json];
        }
    }
    curl_multi_close($mh);
    return $out;
}


// ===========================================================================
// High-level cascade operations
// ===========================================================================

/** Case-insensitive category lookup with per-request cache. */
function franchiseFindCategory(PDO $pdo, string $name): ?array {
    static $cache = [];
    $k = strtolower($name);
    if (!array_key_exists($k, $cache)) {
        $stmt = $pdo->prepare("SELECT category_id, category_name FROM Category WHERE LOWER(category_name) = LOWER(?) LIMIT 1");
        $stmt->execute([$name]);
        $cache[$k] = $stmt->fetch() ?: null;
    }
    return $cache[$k];
}

/** Lowercased category names that already have an item bound to this franchise_key. */
function franchisePresentCategories(PDO $pdo, string $franchiseKey): array {
    $stmt = $pdo->prepare("SELECT DISTINCT LOWER(cat.category_name) FROM Content c JOIN Category cat ON c.category_id = cat.category_id WHERE c.franchise_key = ?");
    $stmt->execute([$franchiseKey]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * For every AI search query whose category is still missing, fetch the provider's top result in parallel.
 * Network only - no DB writes.
 *
 * @return array{0: array<string, array>, 1: array<string, array>}  [report by media type, pending DB rows by media type]
 */
function franchiseFetchMissing(array $searchQueries, array $presentCategories): array {
    $report   = [];
    $requests = [];
    foreach (CASCADE_TARGETS as $type => $target) {
        $query = trim((string)($searchQueries[$type] ?? ''));
        $base  = ['media_type' => $type, 'category_name' => $target['category'], 'provider' => $target['provider'], 'query' => $query];

        if ($query === '') {
            $report[$type] = $base + ['status' => 'skipped', 'message' => 'No related title suggested by AI.'];
        } elseif (in_array(strtolower($target['category']), $presentCategories, true)) {
            $report[$type] = $base + ['status' => 'skipped', 'message' => 'Category already covered for this franchise.'];
        } else {
            $req = impProviderRequest($type, $query);
            if (is_string($req)) {
                $report[$type] = $base + ['status' => 'failed', 'message' => $req];
            } else {
                $requests[$type] = $req;
                $report[$type]   = $base;
            }
        }
    }

    $pending = [];
    if ($requests) {
        foreach (impFetchParallel($requests) as $type => $res) {
            if (!$res['ok']) {
                $report[$type] += ['status' => 'failed', 'message' => $res['error']];
                continue;
            }
            $row = impParseTopResult($type, $res['json']);
            if ($row === null) {
                $report[$type] += ['status' => 'skipped', 'message' => 'Provider returned no usable result.'];
                continue;
            }
            $pending[$type] = $row;
        }
    }
    return [$report, $pending];
}

/**
 * Insert (or link, if already catalogued) the pending rows under $franchiseKey.
 * Call inside a transaction. Updates $report in place.
 */
function franchisePersist(PDO $pdo, array $pending, array &$report, string $franchiseKey, int $adminId): void {
    $dupStmt  = $pdo->prepare("SELECT content_id, franchise_key FROM Content WHERE LOWER(title) = LOWER(?) AND release_date = ? AND category_id = ? LIMIT 1");
    $linkStmt = $pdo->prepare("UPDATE Content SET franchise_key = ? WHERE content_id = ? AND (franchise_key IS NULL OR franchise_key = '')");

    foreach ($pending as $type => $row) {
        $target = franchiseFindCategory($pdo, CASCADE_TARGETS[$type]['category']);
        if (!$target) {
            $report[$type] += ['status' => 'failed', 'message' => 'Target category missing in database.'];
            continue;
        }
        $targetId = (int)$target['category_id'];

        // Already in catalog? Link it to the franchise instead of duplicating
        $dupStmt->execute([$row['title'], $row['release_date'], $targetId]);
        if ($dup = $dupStmt->fetch()) {
            $linkStmt->execute([$franchiseKey, (int)$dup['content_id']]);
            $linked = $linkStmt->rowCount() > 0 || $dup['franchise_key'] === $franchiseKey;
            $report[$type] += [
                'status'     => $linked ? 'linked' : 'skipped',
                'content_id' => (int)$dup['content_id'],
                'title'      => $row['title'],
                'message'    => $linked ? 'Existing catalog item linked to franchise.' : 'Existing item belongs to another franchise.',
            ];
            continue;
        }

        $newId = franchiseInsertRow($pdo, $row, $targetId, 0, $franchiseKey, $adminId);
        $report[$type] += ['status' => 'inserted', 'content_id' => $newId, 'title' => $row['title'], 'message' => 'Imported automatically.'];
    }
}

/** Insert one DB-ready row (see impBuildRow) into Content bound to $franchiseKey. */
function franchiseInsertRow(PDO $pdo, array $r, int $categoryId, int $featured, string $franchiseKey, int $createdBy): int {
    ContentGuard::assertAllowed($r);
    $stmt = $pdo->prepare("
        INSERT INTO Content
            (title, category_id, genre, summary, rating, release_date, seasons_volumes,
             cover_image_url, banner_image_url, developer_author, publisher_studio, is_featured, franchise_key, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $r['title'], $categoryId, $r['genre'], $r['summary'], $r['rating'], $r['release_date'], $r['seasons_volumes'],
        $r['cover_image_url'], $r['banner_image_url'], $r['developer_author'], $r['publisher_studio'],
        $featured, $franchiseKey, $createdBy,
    ]);
    return (int)$pdo->lastInsertId();
}

/**
 * Bind EXISTING, not-yet-linked catalog items to $franchiseKey when their slugified title
 * equals or starts with the franchise key (or one of the AI search queries).
 *   e.g. key "re-zero" matches "Re:ZERO -Starting Life in Another World- Season 2"
 * Very short slugs (< 4 letters) are ignored to avoid false positives.
 *
 * @return int number of items linked
 */
function franchiseLinkExisting(PDO $pdo, string $franchiseKey, array $searchQueries, int $limit = 40): int {
    $patterns = [$franchiseKey];
    foreach ($searchQueries as $q) {
        $patterns[] = slugifyFranchiseKey((string)$q);
    }
    $patterns = array_values(array_unique(array_filter($patterns, fn($p) => strlen(str_replace('-', '', $p)) >= 4)));
    if (!$patterns) return 0;

    $matches = [];
    foreach ($patterns as $pattern) {
        // Narrow candidates in SQL with each slug token, then verify the slug prefix in PHP
        $tokens = array_slice(array_filter(explode('-', $pattern), fn($t) => strlen($t) >= 2), 0, 4);
        if (!$tokens) continue;
        $where  = implode(' AND ', array_fill(0, count($tokens), 'LOWER(title) LIKE ?'));
        $stmt   = $pdo->prepare("SELECT content_id, title FROM Content WHERE (franchise_key IS NULL OR franchise_key = '') AND {$where} LIMIT 300");
        $stmt->execute(array_map(fn($t) => '%' . $t . '%', $tokens));

        foreach ($stmt->fetchAll() as $row) {
            $slug = slugifyFranchiseKey($row['title']);
            if ($slug === $pattern || str_starts_with($slug, $pattern . '-')) {
                $matches[(int)$row['content_id']] = true;
                if (count($matches) >= $limit) break 2;
            }
        }
    }
    if (!$matches) return 0;

    $ids  = array_keys($matches);
    $in   = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("UPDATE Content SET franchise_key = ? WHERE content_id IN ({$in}) AND (franchise_key IS NULL OR franchise_key = '')");
    $stmt->execute(array_merge([$franchiseKey], $ids));
    return $stmt->rowCount();
}
