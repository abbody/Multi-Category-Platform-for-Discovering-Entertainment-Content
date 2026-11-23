<?php
/**
 * Save Imported Content (Admin only)
 * POST backend/api/save_content.php   (JSON body)
 *
 * Receives a normalized result from search_external.php plus the target
 * `category_name`, resolves the category_id dynamically from the `Category`
 * table, and inserts the row into `Content` using PDO prepared statements.
 *
 * Expected payload:
 * {
 *   "category_name": "Video Game",
 *   "title": "...", "summary": "...", "release_date": "2017-03-03",
 *   "cover_image_url": "https://...", "banner_image_url": "https://..." | null,
 *   "rating": 9.7, "genre": "Action / Adventure",
 *   "seasons_volumes": null, "developer_author": null, "publisher_studio": null
 * }
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../config/db_connect.php';

$admin = requireAdmin();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    sendResponse('error', null, 'Method not allowed. Use POST.', 405);
}

validateCsrf();
$input = getJsonInput();
inFlatBody($input);

// ---------- Helpers ----------

/** Plain text, trimmed and length-limited; null if empty and $nullable. */
function textField(array $in, string $key, int $max, bool $nullable = false): ?string {
    $v = trim(preg_replace('/\s+/u', ' ', strip_tags((string)($in[$key] ?? ''))));
    if ($v === '') return $nullable ? null : '';
    return mb_substr($v, 0, $max);
}

/** Accept only https image URLs from the external providers we integrate with. */
function safeImageUrl($url): ?string {
    $url = trim((string)$url);
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) return null;
    $parts = parse_url($url);
    if (($parts['scheme'] ?? '') !== 'https') return null;

    $host = strtolower($parts['host'] ?? '');
    $allowedHosts = [
        'image.tmdb.org',               // TMDB
        'media.rawg.io',                // RAWG
        'cdn.myanimelist.net',          // Jikan / MAL
        's4.anilist.co',                // AniList
        'books.google.com',             // Google Books
        'books.googleusercontent.com',
    ];
    return in_array($host, $allowedHosts, true) ? $url : null;
}

// ---------- 1. Validate & sanitize ----------

$categoryName = textField($input, 'category_name', 50);
$title        = textField($input, 'title', 255);
$summary      = trim(strip_tags((string)($input['summary'] ?? '')));
$releaseDate  = trim((string)($input['release_date'] ?? ''));
$genre        = textField($input, 'genre', 100) ?: 'Uncategorized';
$rating       = round(max(0.0, min(10.0, (float)($input['rating'] ?? 0))), 1);
$seasonsVols  = textField($input, 'seasons_volumes', 100, true);
$devAuthor    = textField($input, 'developer_author', 150, true);
$pubStudio    = textField($input, 'publisher_studio', 150, true);
$coverUrl     = safeImageUrl($input['cover_image_url'] ?? '')
                ?? 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=800&q=80';
$bannerUrl    = safeImageUrl($input['banner_image_url'] ?? '');

if ($categoryName === '') {
    sendResponse('error', null, 'category_name is required.', 400);
}
if ($title === '') {
    sendResponse('error', null, 'A valid title is required.', 400);
}
$dt = DateTime::createFromFormat('!Y-m-d', $releaseDate);
if (!$dt || $dt->format('Y-m-d') !== $releaseDate) {
    sendResponse('error', null, "\"{$title}\" has no valid release date from the provider and cannot be imported.", 422);
}
if ($summary === '') {
    $summary = 'No synopsis available.';
}
inNoAdultContent(['title' => $title, 'genre' => $genre, 'summary' => $summary]);

// ---------- 2. Persist ----------

try {
    $pdo = DB::getConnection();
    $pdo->beginTransaction();

    // Dynamic category lookup (case-insensitive) – no hard-coded IDs
    $catStmt = $pdo->prepare("SELECT category_id, category_name FROM Category WHERE LOWER(category_name) = LOWER(:name) LIMIT 1");
    $catStmt->execute([':name' => $categoryName]);
    $category = $catStmt->fetch();
    if (!$category) {
        $pdo->rollBack();
        sendResponse('error', null, "Unknown category \"{$categoryName}\".", 400);
    }
    $categoryId = (int)$category['category_id'];

    // Prevent duplicate imports within the same category
    $dupStmt = $pdo->prepare("SELECT content_id FROM Content WHERE LOWER(title) = LOWER(:title) AND release_date = :rd AND category_id = :cid LIMIT 1");
    $dupStmt->execute([':title' => $title, ':rd' => $releaseDate, ':cid' => $categoryId]);
    $existingId = $dupStmt->fetchColumn();
    if ($existingId) {
        $pdo->rollBack();
        sendResponse('error', ['content_id' => (int)$existingId], "\"{$title}\" is already in the {$category['category_name']} catalog.", 409);
    }

    $insert = $pdo->prepare("
        INSERT INTO Content
            (title, category_id, genre, summary, rating, release_date, seasons_volumes,
             cover_image_url, banner_image_url, developer_author, publisher_studio, is_featured, created_by)
        VALUES
            (:title, :category_id, :genre, :summary, :rating, :release_date, :seasons_volumes,
             :cover_image_url, :banner_image_url, :developer_author, :publisher_studio, 1, :created_by)
    ");
    $insert->execute([
        ':title'            => $title,
        ':category_id'      => $categoryId,
        ':genre'            => $genre,
        ':summary'          => $summary,
        ':rating'           => $rating,
        ':release_date'     => $releaseDate,
        ':seasons_volumes'  => $seasonsVols,
        ':cover_image_url'  => $coverUrl,
        ':banner_image_url' => $bannerUrl,
        ':developer_author' => $devAuthor,
        ':publisher_studio' => $pubStudio,
        ':created_by'       => (int)$admin['user_id'],
    ]);
    $contentId = (int)$pdo->lastInsertId();
    $pdo->commit();

    sendResponse('success', [
        'content_id'    => $contentId,
        'title'         => $title,
        'category_id'   => $categoryId,
        'category_name' => $category['category_name'],
    ], "\"{$title}\" imported into the {$category['category_name']} catalog.", 201);

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[save_content] ' . $e->getMessage());
    sendResponse('error', null, 'Database error while saving content.', 500);
}
