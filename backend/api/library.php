<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/Library.php';

$user = requireAuth();
$action = $_GET['action'] ?? 'list';

switch ($action) {
    case 'list':
        $items = Library::getUserLibrary((int)$user['user_id']);
        sendResponse('success', $items, 'User library loaded.');
        break;

    case 'toggle':
        validateCsrf();
        $input = getJsonInput();
        $contentId = !empty($input['content_id']) ? (int)$input['content_id'] : 0;
        if (!$contentId) {
            sendResponse('error', null, 'Content ID is required.', 400);
        }
        $isSaved = Library::toggle((int)$user['user_id'], $contentId);
        sendResponse('success', ['is_saved' => $isSaved], $isSaved ? 'Item added to your Obsidian Library.' : 'Item removed from your Obsidian Library.');
        break;

    case 'check':
        $contentId = !empty($_GET['content_id']) ? (int)$_GET['content_id'] : 0;
        $isSaved = Library::isSaved((int)$user['user_id'], $contentId);
        sendResponse('success', ['is_saved' => $isSaved], 'Status checked.');
        break;

    default:
        sendResponse('error', null, 'Invalid library action.', 400);
}
