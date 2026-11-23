<?php
/**
 * AI Auto-Cascade Import (Admin only)
 * POST backend/api/import_item.php   (JSON body)
 *
 * 1. Validates the admin-selected item (normalized row from search_external.php + category_name).
 * 2. Calls getFranchiseMap() (Gemini) to resolve a shared `franchise_key` + per-media search queries.
 * 3. For every media type whose category is still MISSING for that franchise, fires the external
 *    provider requests in parallel (curl_multi): TMDB (movie), RAWG (game), Jikan/MAL (anime),
 *    Google Books (book).
 * 4. Inserts the primary item + the top result of each provider into `Content` in ONE transaction,
 *    all bound to the exact same franchise_key. Existing duplicates are linked instead of re-inserted.
 *
 * Expected payload (same as save_content.php):
 * {
 *   "category_name": "Video Game", "title": "...", "summary": "...", "release_date": "2017-03-03",
 *   "cover_image_url": "https://...", "banner_image_url": "https://..." | null, "rating": 9.7,
 *   "genre": "Action / Adventure", "seasons_volumes": null, "developer_author": null, "publisher_studio": null
 * }
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../config/db_connect.php';
require_once __DIR__ . '/../config/api_keys.php';
require_once __DIR__ . '/ai_resolver.php';
require_once __DIR__ . '/../models/Content.php';
require_once __DIR__ . '/../models/FranchiseCascade.php';

$admin = requireAdmin();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    sendResponse('error', null, 'Method not allowed. Use POST.', 405);
}
validateCsrf();
$input = getJsonInput();
inFlatBody($input);

@set_time_limit(90); // Gemini + up to 4 provider calls

// ===========================================================================
// 1. Validate & sanitize the primary item
// ===========================================================================
$categoryName = impText($input['category_name'] ?? '', 50);
if ($categoryName === '') {
    sendResponse('error', null, 'category_name is required.', 400);
}
if (impText($input['title'] ?? '', 255) === '') {
    sendResponse('error', null, 'A valid title is required.', 400);
}
$primary = impBuildRow($input);
if ($primary === null) {
    $t = impText($input['title'] ?? '', 255);
    sendResponse('error', null, "\"{$t}\" has no valid release date from the provider and cannot be imported.", 422);
}

inNoAdultContent($primary); // adult content can never be imported

try {
    $pdo = DB::getConnection();
    Content::ensureFranchiseColumn(); // DDL must run outside the transaction

    // Category lookup (case-insensitive), cached for cascade targets too
    $catStmt = $pdo->prepare("SELECT category_id, category_name FROM Category WHERE LOWER(category_name) = LOWER(?) LIMIT 1");
    $findCategory = function (string $name) use ($catStmt): ?array {
        static $cache = [];
        $k = strtolower($name);
        if (!array_key_exists($k, $cache)) {
            $catStmt->execute([$name]);
            $cache[$k] = $catStmt->fetch() ?: null;
        }
        return $cache[$k];
    };

    $category = $findCategory($categoryName);
    if (!$category) {
        sendResponse('error', null, "Unknown category \"{$categoryName}\".", 400);
    }
    $categoryId = (int)$category['category_id'];

    $dupStmt = $pdo->prepare("SELECT content_id, franchise_key FROM Content WHERE LOWER(title) = LOWER(?) AND release_date = ? AND category_id = ? LIMIT 1");
    $dupStmt->execute([$primary['title'], $primary['release_date'], $categoryId]);
    if ($existing = $dupStmt->fetch()) {
        sendResponse('error', ['content_id' => (int)$existing['content_id']],
            "\"{$primary['title']}\" is already in the {$category['category_name']} catalog.", 409);
    }

    // =======================================================================
    // 2. Resolve the franchise with Gemini (graceful local fallback)
    // =======================================================================
    $aiError = null;
    try {
        $map = getFranchiseMap($primary['title'], $category['category_name']);
    } catch (RuntimeException $e) {
        error_log('[import_item] AI resolver: ' . $e->getMessage());
        $aiError = $e->getMessage();
        $map = [
            'franchise_key'  => impLocalFranchiseKey($primary['title']),
            'search_queries' => array_fill_keys(array_keys(CASCADE_TARGETS), ''),
        ];
    }
    $franchiseKey = $map['franchise_key'];

    // =======================================================================
    // 3. Determine missing categories & fetch provider top results in parallel
    // =======================================================================
    $haveStmt = $pdo->prepare("SELECT DISTINCT LOWER(cat.category_name) FROM Content c JOIN Category cat ON c.category_id = cat.category_id WHERE c.franchise_key = ?");
    $haveStmt->execute([$franchiseKey]);
    $presentCategories = $haveStmt->fetchAll(PDO::FETCH_COLUMN);
    $presentCategories[] = strtolower($category['category_name']); // the primary item fills its own slot

    $cascade  = [];   // per-media report
    $requests = [];
    foreach (CASCADE_TARGETS as $type => $target) {
        $query  = trim((string)($map['search_queries'][$type] ?? ''));
        $report = ['media_type' => $type, 'category_name' => $target['category'], 'provider' => $target['provider'], 'query' => $query];

        if ($query === '') {
            $cascade[$type] = $report + ['status' => 'skipped', 'message' => 'No related title suggested by AI.'];
        } elseif (in_array(strtolower($target['category']), $presentCategories, true)) {
            $cascade[$type] = $report + ['status' => 'skipped', 'message' => 'Category already covered for this franchise.'];
        } else {
            $req = impProviderRequest($type, $query);
            if (is_string($req)) {
                $cascade[$type] = $report + ['status' => 'failed', 'message' => $req];
            } else {
                $requests[$type] = $req;
                $cascade[$type]  = $report;
            }
        }
    }

    $pending = []; // media type => DB-ready row
    if ($requests) {
        foreach (impFetchParallel($requests) as $type => $res) {
            if (!$res['ok']) {
                $cascade[$type] += ['status' => 'failed', 'message' => $res['error']];
                continue;
            }
            $row = impParseTopResult($type, $res['json']);
            if ($row === null) {
                $cascade[$type] += ['status' => 'skipped', 'message' => 'Provider returned no usable result.'];
                continue;
            }
            $pending[$type] = $row;
        }
    }

    // =======================================================================
    // 4. Persist primary + cascade atomically, all bound to the same franchise_key
    // =======================================================================
    $insert = $pdo->prepare("
        INSERT INTO Content
            (title, category_id, genre, summary, rating, release_date, seasons_volumes,
             cover_image_url, banner_image_url, developer_author, publisher_studio, is_featured, franchise_key, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $insertRow = function (array $r, int $catId, int $featured) use ($insert, $franchiseKey, $admin, $pdo): int {
        $insert->execute([
            $r['title'], $catId, $r['genre'], $r['summary'], $r['rating'], $r['release_date'], $r['seasons_volumes'],
            $r['cover_image_url'], $r['banner_image_url'], $r['developer_author'], $r['publisher_studio'],
            $featured, $franchiseKey, (int)$admin['user_id'],
        ]);
        return (int)$pdo->lastInsertId();
    };
    $linkStmt = $pdo->prepare("UPDATE Content SET franchise_key = ? WHERE content_id = ? AND (franchise_key IS NULL OR franchise_key = '')");

    $pdo->beginTransaction();

    $contentId = $insertRow($primary, $categoryId, 1);

    foreach ($pending as $type => $row) {
        $target = $findCategory(CASCADE_TARGETS[$type]['category']);
        if (!$target) {
            $cascade[$type] += ['status' => 'failed', 'message' => 'Target category missing in database.'];
            continue;
        }
        $targetId = (int)$target['category_id'];

        // Already in catalog? Link it to the franchise instead of duplicating
        $dupStmt->execute([$row['title'], $row['release_date'], $targetId]);
        if ($dup = $dupStmt->fetch()) {
            $linkStmt->execute([$franchiseKey, (int)$dup['content_id']]);
            $linked = $linkStmt->rowCount() > 0 || $dup['franchise_key'] === $franchiseKey;
            $cascade[$type] += [
                'status'     => $linked ? 'linked' : 'skipped',
                'content_id' => (int)$dup['content_id'],
                'title'      => $row['title'],
                'message'    => $linked ? 'Existing catalog item linked to franchise.' : 'Existing item belongs to another franchise.',
            ];
            continue;
        }

        $newId = $insertRow($row, $targetId, 0);
        $cascade[$type] += ['status' => 'inserted', 'content_id' => $newId, 'title' => $row['title'], 'message' => 'Imported automatically.'];
    }

    $pdo->commit();

    $added = count(array_filter($cascade, fn($c) => in_array($c['status'] ?? '', ['inserted', 'linked'], true)));
    $msg = "\"{$primary['title']}\" imported into the {$category['category_name']} catalog";
    $msg .= $aiError ? " (AI unavailable - used local franchise key)." : " with {$added} related item(s) in franchise \"{$franchiseKey}\".";

    sendResponse('success', [
        'content_id'    => $contentId,
        'title'         => $primary['title'],
        'category_id'   => $categoryId,
        'category_name' => $category['category_name'],
        'franchise_key' => $franchiseKey,
        'ai'            => [
            'resolved'       => $aiError === null,
            'error'          => $aiError,
            'search_queries' => $map['search_queries'],
        ],
        'cascade'       => array_values($cascade),
    ], $msg, 201);

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[import_item] ' . $e->getMessage());
    sendResponse('error', null, 'Database error while importing content.', 500);
}
