<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/Suggestion.php';

$action = $_GET['action'] ?? 'submit';

switch ($action) {
    case 'submit':
        $user = requireAuth();
        validateCsrf();
        $input = getJsonInput();

        $title = trim($input['title'] ?? '');
        $categoryId = !empty($input['category_id']) ? (int)$input['category_id'] : 0;
        $genre = trim($input['genre'] ?? '');
        $summary = trim($input['summary'] ?? '');
        $releaseDate = trim($input['release_date'] ?? date('Y-m-d'));
        $seasonsVolumes = trim($input['seasons_volumes'] ?? '');
        $developerAuthor = trim($input['developer_author'] ?? '');
        $publisherStudio = trim($input['publisher_studio'] ?? '');
        $rating = !empty($input['rating']) ? (float)$input['rating'] : 9.0;
        $coverImageUrl = trim($input['cover_image_url'] ?? '');

        if (empty($title) || empty($categoryId) || empty($genre) || empty($summary)) {
            sendResponse('error', null, 'Title, Category, Genre, and Summary are required fields.', 400);
        }

        $suggestionId = Suggestion::create([
            'submitter_id' => $user['user_id'],
            'title' => $title,
            'category_id' => $categoryId,
            'genre' => $genre,
            'summary' => $summary,
            'rating' => $rating,
            'release_date' => $releaseDate,
            'seasons_volumes' => $seasonsVolumes,
            'developer_author' => $developerAuthor,
            'publisher_studio' => $publisherStudio,
            'cover_image_url' => $coverImageUrl
        ]);

        sendResponse('success', ['suggestion_id' => $suggestionId], 'Suggestion submitted successfully. It will be reviewed by an archivist.', 201);
        break;

    case 'my_suggestions':
        $user = requireAuth();
        $list = Suggestion::getAll(['submitter_id' => $user['user_id']]);
        sendResponse('success', $list, 'User suggestions retrieved.');
        break;

    case 'approved_showcase':
        // For the home page user suggestions showcase
        $list = Suggestion::getAll(['status' => 'Approved']);
        sendResponse('success', array_slice($list, 0, 6), 'Approved suggestions loaded.');
        break;

    default:
        sendResponse('error', null, 'Invalid action.', 400);
}
