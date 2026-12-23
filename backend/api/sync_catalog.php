<?php


require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/AutoCatalogSync.php';

requireAdmin();

$action = strtolower(trim((string)($_GET['action'] ?? 'status')));
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($action === 'status' && $method === 'GET') {
    $counts = AutoCatalogSync::getCategoryCounts();
    sendResponse('success', [
        'counts' => $counts,
        'sync_state' => AutoCatalogSync::getSyncState(),
        'providers' => [
            'anime' => 'AniList GraphQL (Direct)',
            'manga' => 'AniList GraphQL (Direct)',
            'movie' => 'The Movie Database (TMDB API)',
            'game'  => 'RAWG Video Games Database',
            'novel' => 'Google Books API',
            'tv'    => 'The Movie Database (TMDB API)'
        ]
    ], 'Catalog sync status retrieved.');
}

if ($method !== 'POST') {
    sendResponse('error', null, 'Method not allowed. Use POST for synchronization.', 405);
}
validateCsrf();

// Read body and parameters
$rawBody = file_get_contents('php://input');
$bodyData = is_string($rawBody) ? json_decode($rawBody, true) : [];

// Mode: 'latest' (Daily New Releases & Airing) or 'popular' (All-Time Popular Classics)
$mode = strtolower(trim((string)($_GET['mode'] ?? ($bodyData['mode'] ?? 'latest'))));
if (!in_array($mode, ['latest', 'popular'], true)) {
    $mode = 'latest';
}

// Read limit parameter (0 or 'unlimited' for continuous sync, or 10-500)
$rawLimit = $_GET['limit'] ?? ($bodyData['limit'] ?? 100);
if ($rawLimit === 'unlimited' || (is_numeric($rawLimit) && ((int)$rawLimit === 0 || (int)$rawLimit >= 9999))) {
    $limit = 0; // Unlimited flag for AutoCatalogSync
} else {
    $limit = max(10, min(500, (int)$rawLimit));
}

// execution timeout for multi-page external API fetching
set_time_limit(300);

switch ($action) {
    case 'sync_all':  // Import all 5 categories
        $res = AutoCatalogSync::syncAll($limit, $mode);
        sendResponse('success', $res, "Completed automated synchronization: {$res['total_added']} new items added across all systems.");
        break;

    case 'sync_anime':  // Import from AniList
        $res = AutoCatalogSync::syncAnime($limit, $mode);
        sendResponse('success', $res, "AniList Anime sync completed: {$res['added']} new anime added ({$res['skipped']} already present).");
        break;

    case 'sync_manga':  // Import from AniList
        $res = AutoCatalogSync::syncManga($limit, $mode);
        sendResponse('success', $res, "AniList Manga sync completed: {$res['added']} new manga added ({$res['skipped']} already present).");
        break;

    case 'sync_movies':  // Import from TMDB
        $res = AutoCatalogSync::syncMovies($limit, $mode);
        sendResponse('success', $res, "TMDB Movies sync completed: {$res['added']} new movies added ({$res['skipped']} already present).");
        break;

    case 'sync_games':  // Import from RAWG
        $res = AutoCatalogSync::syncVideoGames($limit, $mode);
        sendResponse('success', $res, "RAWG Games sync completed: {$res['added']} new video games added ({$res['skipped']} already present).");
        break;

    case 'sync_novels':  // Import from Google Books
        $res = AutoCatalogSync::syncNovels($limit, $mode);
        sendResponse('success', $res, "Google Books sync completed: {$res['added']} new novels added ({$res['skipped']} already present).");
        break;

    case 'sync_tv':  // Import TV series from TMDB
        $res = AutoCatalogSync::syncTvSeries($limit, $mode);
        sendResponse('success', $res, "TMDB TV sync completed: {$res['added']} new series added ({$res['skipped']} skipped).");
        break;

    default:
        sendResponse('error', null, "Unknown sync action: {$action}. Use sync_all, sync_anime, sync_manga, sync_movies, sync_games, sync_novels, or sync_tv.", 400);
}
