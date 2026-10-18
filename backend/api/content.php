<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/Content.php';

$action = $_GET['action'] ?? 'list';
$id = !empty($_GET['id']) ? (int)$_GET['id'] : null;

switch ($action) {
    case 'detail':
        if (!$id) {
            sendResponse('error', null, 'Content ID required.', 400);
        }
        $item = Content::findById($id);
        if (!$item) {
            sendResponse('error', null, 'Media item not found.', 404);
        }
        sendResponse('success', $item, 'Media details loaded.');
        break;

    case 'categories':
        $categories = Content::getCategories();
        sendResponse('success', $categories, 'Categories loaded.');
        break;

    case 'trending':
        $items = Content::getAll(['trending' => true, 'limit' => 6]);
        sendResponse('success', $items, 'Trending items loaded.');
        break;

    case 'featured':
    case 'recommended':
        $userId = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
        $items = Content::getPersonalizedRecommendations($userId, 6);
        sendResponse('success', $items, 'Recommended items loaded.');
        break;

    case 'list':
    default:
        $categoryName = trim($_GET['category'] ?? '');
        $limit = !empty($_GET['limit']) ? (int)$_GET['limit'] : 50;
        $items = Content::getAll([
            'category_name' => $categoryName,
            'limit' => $limit
        ]);
        sendResponse('success', $items, 'Content catalog loaded.');
        break;
}
