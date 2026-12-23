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

// Optional paging: ?page=N&per_page=M returns one page plus the total count
$page = inInt($_GET['page'] ?? null, 1, 100000, 'Page');
if ($page !== null) {
    $limit = inInt($_GET['per_page'] ?? null, 1, 100, 'Per page') ?? 12;
}

$filters = [
    'query' => $query,
    'category_id' => $categoryId,
    'category_name' => $categoryName,
    'genre' => $genre,
    'genres' => $genres,
    'limit' => $limit,
    'offset' => $page !== null ? ($page - 1) * $limit : 0,
];

$total = Content::countAll($filters);

// If local catalog has 0 results for a search query, automatically ingest from external APIs
if ($total === 0 && mb_strlen($query) >= 2) {
    try {
        if (AutoCatalogSync::autoIngestForQuery($query, $categoryName) > 0) {
            $total = Content::countAll($filters);
        }
    } catch (\Throwable $e) {
        // Fallback silently to empty results if third-party provider is unreachable
        error_log('[AutoIngest Error] ' . $e->getMessage());
    }
}

$results = $total > 0 ? Content::getAll($filters) : [];

sendResponse('success', [
    'query' => $query,
    'total' => $page !== null ? $total : count($results),
    'page'  => $page,
    'items' => $results
], 'Search completed.');
