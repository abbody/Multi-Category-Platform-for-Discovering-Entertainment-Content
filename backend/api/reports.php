<?php
/**
 * Content reports
 * POST ?action=submit   (logged-in user)  body: content_id, reason
 * GET  ?action=list     (admin)           reported items with their reports
 * POST ?action=dismiss  (admin)           body: content_id  -> clears the item's reports
 * POST ?action=remove   (admin)           body: content_id, reason -> removes the item and blocks re-import
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/Report.php';
require_once __DIR__ . '/../models/Content.php';

$action = inText($_GET['action'] ?? '', 20, 'Action');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($action === 'list') {
    requireAdmin();
    sendResponse('success', Report::listOpen(), 'Reports loaded.');
}

if ($method !== 'POST') {
    sendResponse('error', null, 'POST request required.', 405);
}
validateCsrf();
$input = getJsonInput();
$contentId = inInt($input['content_id'] ?? null, 1, 2147483647, 'Content id');
if ($contentId === null) {
    inputError('Content id is required.');
}

switch ($action) {
    case 'submit':  // A user reports an item
        $user = requireAuth();
        $reason = inText($input['reason'] ?? null, 500, 'Reason', true);
        if (!Content::exists($contentId)) {
            sendResponse('error', null, 'Media item not found.', 404);
        }
        if (!Report::create($contentId, (int)$user['user_id'], $reason)) {
            sendResponse('error', null, 'You have already reported this item.', 409);
        }
        sendResponse('success', null, 'Thanks, an administrator will review this item.');
        break;

    case 'dismiss':  // Admin: the item is fine, clear its reports
        requireAdmin();
        Report::dismiss($contentId);
        sendResponse('success', null, 'Reports dismissed.');
        break;

    case 'remove':  // Admin: remove the item and stop the sync re-importing it
        $admin = requireAdmin();
        $reason = inText($input['reason'] ?? null, 500, 'Reason');
        if (!Content::removeFromCatalog($contentId, (int)$admin['user_id'], $reason)) {
            sendResponse('error', null, 'Media item not found.', 404);
        }
        sendResponse('success', null, 'Item removed from the catalog.');
        break;

    default:
        sendResponse('error', null, 'Unknown action.', 400);
}
