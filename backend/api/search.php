<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/Content.php';
require_once __DIR__ . '/../models/AutoCatalogSync.php';

// Validate every query-string input (text only, bounded length, whole numbers)
$query = inText($_GET['q'] ?? '', 200, 'Search query');
$categoryId = inInt($_GET['category_id'] ?? null, 1, 999999, 'Category id');
$categoryName = inText($_GET['category'] ?? '', 50, 'Category');
$genre = inText($_GET['genre'] ?? '', 600, 'Genre');

$genresParam = $_GET['genres'] ?? null;
$genres = [];
if ($genresParam !== null) {
    if (!is_array($genresParam) || count($genresParam) > 25) {
        inputError('Genres must be a list of at most 25 items.');
    }
    foreach ($genresParam as $g) {
        $g = inText($g, 50, 'Genre');
        if ($g !== '') {
            $genres[] = $g;
        }
    }
} elseif ($genre !== '') {
    $genres = explode(',', $genre);
}

$limitParam = $_GET['limit'] ?? null;
if ($limitParam === null || $limitParam === '' || $limitParam === '0' || $limitParam === 'all' || $limitParam === 'unlimited') {
    $limit = null; // Unlimited: fetch full catalog without truncation
} else {
    $limit = inInt($limitParam, 1, 5000, 'Limit');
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
