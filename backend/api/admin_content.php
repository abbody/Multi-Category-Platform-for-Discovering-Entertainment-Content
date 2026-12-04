<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/Content.php';

$admin = requireAdmin();
$action = inText($_GET['action'] ?? '', 30, 'Action');
$input = getJsonInput();

/** Validate and normalise the catalog fields for a new item. */
function validatedContentFields(array $input): array {
    $fields = [
        'title'            => inText($input['title'] ?? null, 255, 'Title', true),
        'category_id'      => inCategoryId($input['category_id'] ?? null),
        'genre'            => inText($input['genre'] ?? null, 100, 'Genre', true),
        'summary'          => inText($input['summary'] ?? null, 10000, 'Summary', true),
        'rating'           => inRating($input['rating'] ?? null),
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

    default:
        sendResponse('error', null, 'Invalid admin content action.', 400);
}
