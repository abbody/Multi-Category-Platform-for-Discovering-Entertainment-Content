<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/Suggestion.php';

$action = $_GET['action'] ?? 'submit';

switch ($action) {
    case 'submit':  // User submits a suggestion (validated)
        $user = requireAuth();
        validateCsrf();
        $input = getJsonInput();

        // Every field is required: right type, bounded length, real category, real date, https/uploaded image
        $title = inText($input['title'] ?? null, 255, 'Title', true);
        $categoryId = inCategoryId($input['category_id'] ?? null);
        $genre = inText($input['genre'] ?? null, 100, 'Genre', true);
        $summary = inText($input['summary'] ?? null, 10000, 'Summary', true);
        $releaseDate = inDate($input['release_date'] ?? null, 'Release date', true);
        $seasonsVolumes = inText($input['seasons_volumes'] ?? null, 100, 'Volumes / episodes', true);
        if (!preg_match('/^[0-9]{1,6}$/', $seasonsVolumes)) {
            inputError('Volumes / episodes must be a number only.');
        }
        $developerAuthor = inText($input['developer_author'] ?? null, 150, 'Author / developer / director', true);
        $publisherStudio = inText($input['publisher_studio'] ?? null, 150, 'Publisher / studio / label', true);
        // Names only: no digits allowed in the author or publisher
        foreach (['Author / developer / director' => $developerAuthor, 'Publisher / studio / label' => $publisherStudio] as $label => $value) {
            if (preg_match('/\p{Nd}/u', $value)) {
                inputError("{$label} cannot contain numbers.");
            }
        }
        $rating = inRating($input['rating'] ?? null);
        if ($rating === null) {
            inputError('Rating is required.');
        }
        $coverImageUrl = inImageUrl($input['cover_image_url'] ?? null, 'Cover photo', true);

        // Adult content can never be suggested
        inNoAdultContent(['title' => $title, 'genre' => $genre, 'summary' => $summary]);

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

        // If submitted by an Administrator, add directly to system catalog without needing review
        if ($user['role'] === 'Admin') {
            $contentId = Suggestion::approve($suggestionId, (int)$user['user_id']);

            sendResponse('success', [
                'suggestion_id' => $suggestionId,
                'content_id' => $contentId,
                'auto_approved' => true
            ], 'Admin suggestion directly added and published to the catalog!', 201);
            break;
        }

        sendResponse('success', ['suggestion_id' => $suggestionId], 'Suggestion submitted successfully. It will be reviewed by an administrator.', 201);
        break;

    case 'my_suggestions':  // User's own suggestions
        $user = requireAuth();
        $list = Suggestion::getAll(['submitter_id' => $user['user_id']]);
        sendResponse('success', $list, 'User suggestions retrieved.');
        break;

    case 'approved_showcase':  // Approved suggestions for the home page
        // For the home page user suggestions showcase
        $list = Suggestion::getAll(['status' => 'Approved', 'published' => true]);
        sendResponse('success', array_slice($list, 0, 6), 'Approved suggestions loaded.');
        break;

    default:
        sendResponse('error', null, 'Invalid action.', 400);
}
