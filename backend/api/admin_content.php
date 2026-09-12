<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/Content.php';
require_once __DIR__ . '/../models/Relation.php';

$admin = requireAdmin();
$action = $_GET['action'] ?? '';
$input = getJsonInput();

switch ($action) {
    case 'create':
        validateCsrf();
        $title = trim($input['title'] ?? '');
        $categoryId = !empty($input['category_id']) ? (int)$input['category_id'] : 0;
        $genre = trim($input['genre'] ?? '');
        $summary = trim($input['summary'] ?? '');
        $releaseDate = trim($input['release_date'] ?? date('Y-m-d'));
        $coverImageUrl = trim($input['cover_image_url'] ?? '');

        if (empty($title) || empty($categoryId) || empty($genre) || empty($summary) || empty($coverImageUrl)) {
            sendResponse('error', null, 'Title, category, genre, summary, and cover image are required.', 400);
        }

        $input['created_by'] = $admin['user_id'];
        $id = Content::create($input);
        sendResponse('success', ['content_id' => $id], 'Catalog item created successfully.', 201);
        break;

    case 'update':
        validateCsrf();
        $id = !empty($input['content_id']) ? (int)$input['content_id'] : 0;
        if (!$id) {
            sendResponse('error', null, 'Content ID is required.', 400);
        }
        Content::update($id, $input);
        sendResponse('success', null, 'Catalog item updated successfully.');
        break;

    case 'delete':
        validateCsrf();
        $id = !empty($input['content_id']) ? (int)$input['content_id'] : 0;
        if (!$id) {
            sendResponse('error', null, 'Content ID is required.', 400);
        }
        Content::delete($id);
        sendResponse('success', null, 'Catalog item removed.');
        break;

    case 'link_relation':
        validateCsrf();
        $idA = (int)($input['content_id_a'] ?? 0);
        $idB = (int)($input['content_id_b'] ?? 0);
        $type = trim($input['relation_type'] ?? 'Related To');
        if (!$idA || !$idB || $idA === $idB) {
            sendResponse('error', null, 'Two distinct valid content IDs required.', 400);
        }
        Relation::create($idA, $idB, $type);
        sendResponse('success', null, 'Cross-category relation linked.');
        break;

    case 'unlink_relation':
        validateCsrf();
        $idA = (int)($input['content_id_a'] ?? 0);
        $idB = (int)($input['content_id_b'] ?? 0);
        Relation::delete($idA, $idB);
        sendResponse('success', null, 'Relation unlinked.');
        break;

    default:
        sendResponse('error', null, 'Invalid admin content action.', 400);
}
