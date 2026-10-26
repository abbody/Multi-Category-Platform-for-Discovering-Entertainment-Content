<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/Content.php';
require_once __DIR__ . '/../models/AutoCatalogSync.php';

$query = trim($_GET['q'] ?? '');
$categoryId = !empty($_GET['category_id']) ? (int)$_GET['category_id'] : null;
$categoryName = trim($_GET['category'] ?? '');
$genre = trim($_GET['genre'] ?? '');
$genresParam = $_GET['genres'] ?? null;
$genres = is_array($genresParam) ? $genresParam : (!empty($genre) ? explode(',', $genre) : []);
$limitParam = $_GET['limit'] ?? null;
if ($limitParam === null || $limitParam === '' || $limitParam === '0' || $limitParam === 'all' || $limitParam === 'unlimited') {
    $limit = null; // Unlimited: fetch full catalog without truncation
} else {
    $limit = max(1, (int)$limitParam);
}

$filters = [
    'query' => $query,
    'category_id' => $categoryId,
    'category_name' => $categoryName,
    'genre' => $genre,
    'genres' => $genres,
    'limit' => $limit
];

$results = Content::getAll($filters);

// If local catalog has 0 results for a search query, automatically ingest from external APIs
if (empty($results) && mb_strlen($query) >= 2) {
    try {
        $added = AutoCatalogSync::autoIngestForQuery($query, $categoryName);
        if ($added > 0) {
            $results = Content::getAll($filters);
        }
    } catch (\Throwable $e) {
        // Fallback silently to empty results if third-party provider is unreachable
        error_log('[AutoIngest Error] ' . $e->getMessage());
    }
}

sendResponse('success', [
    'query' => $query,
    'total' => count($results),
    'items' => $results
], 'Search completed.');
