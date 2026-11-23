<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/Content.php';
require_once __DIR__ . '/../models/Relation.php';

$admin = requireAdmin();
$action = inText($_GET['action'] ?? '', 30, 'Action');
$input = getJsonInput();

/** Validate and normalise the catalog fields shared by create and update. */
function validatedContentFields(array $input): array {
    $fields = [
        'title'            => inText($input['title'] ?? null, 255, 'Title', true),
        'category_id'      => inCategoryId($input['category_id'] ?? null),
        'genre'            => inText($input['genre'] ?? null, 100, 'Genre', true),
        'summary'          => inText($input['summary'] ?? null, 10000, 'Summary', true),
        'rating'           => inRating($input['rating'] ?? null) ?? 0.0,
        'release_date'     => inDate($input['release_date'] ?? null, 'Release date', true),
        'seasons_volumes'  => inText($input['seasons_volumes'] ?? null, 100, 'Seasons / volumes') ?: null,
        'cover_image_url'  => inImageUrl($input['cover_image_url'] ?? null, 'Cover image', true),
        'banner_image_url' => inImageUrl($input['banner_image_url'] ?? null, 'Banner image') ?: null,
        'developer_author' => inText($input['developer_author'] ?? null, 150, 'Developer / author') ?: null,
        'publisher_studio' => inText($input['publisher_studio'] ?? null, 150, 'Publisher / studio') ?: null,
        'is_trending'      => inFlag($input['is_trending'] ?? null, 'Trending flag'),
        'is_featured'      => inFlag($input['is_featured'] ?? null, 'Featured flag'),
    ];
    inNoAdultContent($fields); // adult content can never be added, even by an admin
    return $fields;
}

switch ($action) {
    case 'create':
        validateCsrf();
        $data = validatedContentFields($input);
        $data['created_by'] = (int)$admin['user_id'];
        $id = Content::create($data);
        sendResponse('success', ['content_id' => $id], 'Catalog item created successfully.', 201);
        break;

    case 'update':
        validateCsrf();
        $id = inInt($input['content_id'] ?? null, 1, 2147483647, 'Content ID', true);
        if (!Content::exists($id)) {
            sendResponse('error', null, 'Catalog item not found.', 404);
        }
        $data = validatedContentFields($input);
        Content::update($id, $data);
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
