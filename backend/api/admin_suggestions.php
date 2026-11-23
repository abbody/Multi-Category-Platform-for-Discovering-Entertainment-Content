<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/Suggestion.php';

$admin = requireAdmin();
$action = $_GET['action'] ?? 'list';

switch ($action) {
    case 'list':
        $status = $_GET['status'] ?? null;
        $categoryId = !empty($_GET['category_id']) ? (int)$_GET['category_id'] : null;
        $filters = [];
        if ($status && $status !== 'All') {
            $filters['status'] = $status;
        }
        if ($categoryId) {
            $filters['category_id'] = $categoryId;
        }
        $suggestions = Suggestion::getAll($filters);
        sendResponse('success', $suggestions, 'Admin suggestions queue loaded.');
        break;

    case 'approve':
        validateCsrf();
        $input = getJsonInput();
        $suggestionId = !empty($input['suggestion_id']) ? (int)$input['suggestion_id'] : 0;
        if (!$suggestionId) {
            sendResponse('error', null, 'Suggestion ID is required.', 400);
        }

        try {
            $newContentId = Suggestion::approve($suggestionId, (int)$admin['user_id'], $input['overrides'] ?? []);
            if (!$newContentId) {
                sendResponse('error', null, 'Suggestion could not be approved or is not in Pending status.', 400);
            }
            sendResponse('success', ['content_id' => $newContentId], 'Suggestion approved and published to catalog successfully.');
        } catch (AdultContentException $e) {
            sendResponse('error', null, $e->getMessage() . ' Reject this suggestion instead.', 400);
        } catch (Exception $e) {
            sendResponse('error', null, 'Transaction failed: ' . $e->getMessage(), 500);
        }
        break;

    case 'reject':
        validateCsrf();
        $input = getJsonInput();
        $suggestionId = !empty($input['suggestion_id']) ? (int)$input['suggestion_id'] : 0;
        $reason = trim($input['rejection_reason'] ?? 'Submission did not meet archive standards.');

        if (!$suggestionId) {
            sendResponse('error', null, 'Suggestion ID is required.', 400);
        }

        $ok = Suggestion::reject($suggestionId, (int)$admin['user_id'], $reason);
        if (!$ok) {
            sendResponse('error', null, 'Failed to update suggestion status.', 500);
        }
        sendResponse('success', null, 'Suggestion marked as rejected.');
        break;

    case 'update':
        validateCsrf();
        $input = getJsonInput();
        $suggestionId = !empty($input['suggestion_id']) ? (int)$input['suggestion_id'] : 0;
        if (!$suggestionId) {
            sendResponse('error', null, 'Suggestion ID is required.', 400);
        }

        $existing = Suggestion::findById($suggestionId);
        if (!$existing) {
            sendResponse('error', null, 'Suggestion not found.', 404);
        }
        if ($existing['status'] !== 'Approved') {
            sendResponse('error', null, 'An item can only be edited after it has been added to the system (Approved).', 400);
        }

        try {
            $ok = Suggestion::update($suggestionId, $input);
            if (!$ok) {
                sendResponse('error', null, 'Update failed.', 500);
            }
            sendResponse('success', null, 'Suggestion updated successfully.');
        } catch (AdultContentException $e) {
            sendResponse('error', null, $e->getMessage(), 400);
        } catch (Exception $e) {
            sendResponse('error', null, 'Update failed: ' . $e->getMessage(), 500);
        }
        break;

    case 'delete':
        validateCsrf();
        $input = getJsonInput();
        $suggestionId = !empty($input['suggestion_id']) ? (int)$input['suggestion_id'] : 0;
        if (!$suggestionId) {
            sendResponse('error', null, 'Suggestion ID is required.', 400);
        }

        $existing = Suggestion::findById($suggestionId);
        if (!$existing) {
            sendResponse('error', null, 'Suggestion not found.', 404);
        }
        if ($existing['status'] !== 'Approved') {
            sendResponse('error', null, 'An item can only be deleted after it has been added to the system (Approved).', 400);
        }

        try {
            $ok = Suggestion::delete($suggestionId);
            if (!$ok) {
                sendResponse('error', null, 'Delete failed.', 500);
            }
            sendResponse('success', null, 'Suggestion deleted successfully.');
        } catch (Exception $e) {
            sendResponse('error', null, 'Delete failed: ' . $e->getMessage(), 500);
        }
        break;

    default:
        sendResponse('error', null, 'Invalid admin action.', 400);
}

