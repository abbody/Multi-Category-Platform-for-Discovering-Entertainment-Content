<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/Content.php';
require_once __DIR__ . '/../models/AutoCatalogSync.php';

$action = inText($_GET['action'] ?? 'list', 30, 'Action');
$id = inInt($_GET['id'] ?? null, 1, 2147483647, 'Content id');

// Lightweight daily heartbeat: keeps MCD fresh every single day
if ($action === 'trending' || $action === 'categories') {
    @AutoCatalogSync::checkAndRunDailySyncIfNeeded();
}

switch ($action) {
    case 'detail':  // One item + related content (detail page)
        if (!$id) {
            sendResponse('error', null, 'Content ID required.', 400);
        }
        $item = Content::findById($id);
        if (!$item) {
            sendResponse('error', null, 'Media item not found.', 404);
        }
        sendResponse('success', $item, 'Media details loaded.');
        break;

    case 'categories':  // All 5 categories
        $categories = Content::getCategories();
        sendResponse('success', $categories, 'Categories loaded.');
        break;

    case 'genres':  // Genre list for filters
        $categoryName = inText($_GET['category'] ?? '', 50, 'Category');
        $minCount = inInt($_GET['min'] ?? null, 1, 1000, 'Minimum count') ?? 1;  // ?min=N: only genres used N+ times
        $genres = Content::getDistinctGenres($categoryName, $minCount);
        sendResponse('success', $genres, 'Genres loaded.');
        break;

    case 'trending':  // Home: Trending Now
        $items = Content::getTrending(6);
        sendResponse('success', $items, 'Trending items loaded.');
        break;

    case 'recommended':  // Home: Recommended For You
        $userId = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
        $items = Content::getPersonalizedRecommendations($userId, 6);
        sendResponse('success', $items, 'Recommended items loaded.');
        break;

    case 'list':  // Catalog list with filters
    default:
        $categoryName = inText($_GET['category'] ?? '', 50, 'Category');
        $limit = inInt($_GET['limit'] ?? null, 1, 200, 'Limit') ?? 50;
        $items = Content::getAll([
            'category_name' => $categoryName,
            'limit' => $limit
        ]);
        sendResponse('success', $items, 'Content catalog loaded.');
        break;
}
