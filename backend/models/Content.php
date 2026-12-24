<?php
require_once __DIR__ . '/../../config/db_connect.php';
require_once __DIR__ . '/ContentGuard.php';

class Content {
    public static function getAll(array $filters = []): array {  // Catalog search: text, category, genres, limit, offset
        $pdo = DB::getConnection();
        $params = [];
        $sql = "SELECT c.*, cat.category_name, u.display_name AS creator_name " . self::filterSql($filters, $params)
             . " ORDER BY c.rating DESC, c.created_at DESC";

        if (!empty($filters['limit'])) {
            $sql .= " LIMIT " . (int)$filters['limit'];
            if (!empty($filters['offset'])) {
                $sql .= " OFFSET " . (int)$filters['offset'];
            }
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Number of catalog items matching the same filters as getAll (used for paging). */
    public static function countAll(array $filters = []): int {
        $params = [];
        $stmt = DB::getConnection()->prepare("SELECT COUNT(*) " . self::filterSql($filters, $params));
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    /** FROM + WHERE shared by getAll and countAll; fills $params for the placeholders. */
    private static function filterSql(array $filters, array &$params): string {
        $sql = "FROM Content c
                JOIN Category cat ON c.category_id = cat.category_id
                LEFT JOIN User u ON c.created_by = u.user_id
                WHERE 1=1";

        if (!empty($filters['category_id'])) {
            $sql .= " AND c.category_id = ?";
            $params[] = $filters['category_id'];
        }

        if (!empty($filters['category_name'])) {
            $sql .= " AND LOWER(cat.category_name) = LOWER(?)";
            $params[] = $filters['category_name'];
        }

        $genres = (!empty($filters['genres']) && is_array($filters['genres']))
            ? $filters['genres']
            : explode(',', (string)($filters['genre'] ?? ''));
        $genreClauses = [];
        foreach ($genres as $g) {
            $g = trim((string)$g);
            if ($g !== '' && strtolower($g) !== 'all') {
                $genreClauses[] = "LOWER(c.genre) LIKE LOWER(?)";
                $params[] = '%' . $g . '%';
            }
        }
        if ($genreClauses) {
            $sql .= " AND (" . implode(" OR ", $genreClauses) . ")";
        }

        if (!empty($filters['query'])) {
            $sql .= " AND LOWER(c.title) LIKE LOWER(?)";
            $params[] = '%' . $filters['query'] . '%';
        }

        if (!empty($filters['featured'])) {
            $sql .= " AND c.is_featured = 1";
        }
        return $sql;
    }

    /**
     * "Trending Now": items ranked by AutoCatalogSync::refreshTrending().
     * Ordering by rank first rotates through the categories (each category's #1, then each #2...).
     */
    public static function getTrending(int $limit = 6): array {
        $stmt = DB::getConnection()->prepare("
            SELECT c.*, cat.category_name
            FROM Content c
            JOIN Category cat ON c.category_id = cat.category_id
            WHERE c.is_trending > 0
            ORDER BY c.is_trending ASC, c.category_id ASC
            LIMIT " . max(1, $limit));
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function findById(int $id): ?array {  // One item + franchise lookup via Gemini
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("SELECT c.*, cat.category_name, u.display_name AS creator_name 
                               FROM Content c
                               JOIN Category cat ON c.category_id = cat.category_id
                               LEFT JOIN User u ON c.created_by = u.user_id
                               WHERE c.content_id = ?");
        $stmt->execute([$id]);
        $item = $stmt->fetch();
        if (!$item) return null;

        // Fetch related cross-media items
        $relStmt = $pdo->prepare("
            SELECT c2.content_id, c2.title, c2.genre, c2.rating, c2.cover_image_url, cat2.category_name, cr.relation_type
            FROM Content_Relations cr
            JOIN Content c2 ON (cr.content_id_b = c2.content_id)
            JOIN Category cat2 ON c2.category_id = cat2.category_id
            WHERE cr.content_id_a = ?
            UNION
            SELECT c1.content_id, c1.title, c1.genre, c1.rating, c1.cover_image_url, cat1.category_name, cr2.relation_type
            FROM Content_Relations cr2
            JOIN Content c1 ON (cr2.content_id_a = c1.content_id)
            JOIN Category cat1 ON c1.category_id = cat1.category_id
            WHERE cr2.content_id_b = ?
        ");
        $relStmt->execute([$id, $id]);
        $item['relations'] = $relStmt->fetchAll();

        // AI franchise auto-resolution & linking if empty
        if (empty($item['franchise_key'])) {
            require_once __DIR__ . '/../api/ai_resolver.php';
            require_once __DIR__ . '/FranchiseCascade.php';
            $fKey = '';
            $cleanTitle = trim((string)preg_replace('/(?::\s+|\s+[\-\x{2013}\x{2014}]\s+|\s*\(.*?\)).*/u', '', $item['title']));
            $localSlug  = slugifyFranchiseKey($cleanTitle ?: $item['title']);

            if (getApiKey('GEMINI') !== '') {
                try {
                    $fMap = getFranchiseMap($item['title'], $item['category_name']);
                    $fKey = $fMap['franchise_key'] ?? $localSlug;
                    franchiseLinkExisting($pdo, $fKey, $fMap['search_queries'] ?? []);
                } catch (Throwable $e) {
                    $fKey = $localSlug;
                    if ($fKey) franchiseLinkExisting($pdo, $fKey, []);
                }
            } else {
                $fKey = $localSlug;
                if ($fKey) franchiseLinkExisting($pdo, $fKey, []);
            }

            if (!empty($fKey)) {
                $pdo->prepare("UPDATE Content SET franchise_key = ? WHERE content_id = ?")->execute([$fKey, $id]);
                $item['franchise_key'] = $fKey;
            }
        }

        // Fetch cross-media content sharing the same franchise_key
        $related = !empty($item['franchise_key'])
            ? self::getFranchiseRelated((string)$item['franchise_key'], $id)
            : [];

        // If still 0 related items, attempt local link on existing catalog items
        if (empty($related) && !empty($item['franchise_key'])) {
            require_once __DIR__ . '/FranchiseCascade.php';
            franchiseLinkExisting($pdo, (string)$item['franchise_key'], []);
            $related = self::getFranchiseRelated((string)$item['franchise_key'], $id);
        }

        $item['franchise_related'] = $related;

        return $item;
    }

    /**
     * Cross-media items sharing the same AI-resolved franchise_key, excluding the current item.
     */
    public static function getFranchiseRelated(string $franchiseKey, int $contentId): array {
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("
            SELECT c.*, cat.category_name
            FROM Content c
            JOIN Category cat ON c.category_id = cat.category_id
            WHERE c.franchise_key = ? AND c.content_id != ?
            ORDER BY cat.category_name ASC, c.title ASC
        ");
        $stmt->execute([$franchiseKey, $contentId]);
        return $stmt->fetchAll();
    }

    /**
     * Admin removal: delete the item and block its title so the catalog sync
     * never imports it again. Library entries and reports are removed by the
     * database (ON DELETE CASCADE). Returns false if the item doesn't exist.
     */
    public static function removeFromCatalog(int $id, int $adminId, string $reason): bool {
        $pdo = DB::getConnection();
        $item = $pdo->prepare('SELECT title, category_id FROM Content WHERE content_id = ?');
        $item->execute([$id]);
        $row = $item->fetch();
        if (!$row) {
            return false;
        }
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT IGNORE INTO Blocked_Title (category_id, title, reason, blocked_by) VALUES (?, ?, ?, ?)')
                ->execute([$row['category_id'], $row['title'], $reason !== '' ? $reason : null, $adminId]);
            // A user suggestion that created this item is no longer "approved": mark it rejected
            // so it leaves the home page showcase and its submitter sees why
            $note = 'Removed from the catalog by an administrator' . ($reason !== '' ? ': ' . $reason : '.');
            $pdo->prepare("UPDATE Suggestion SET status = 'Rejected', rejection_reason = ?, reviewer_id = ?, reviewed_at = CURRENT_TIMESTAMP
                           WHERE content_id = ? AND status = 'Approved'")
                ->execute([mb_substr($note, 0, 500), $adminId, $id]);
            self::delete($id);
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function exists(int $id): bool {  // Is this item in the catalog?
        $stmt = DB::getConnection()->prepare('SELECT 1 FROM Content WHERE content_id = ?');
        $stmt->execute([$id]);
        return (bool)$stmt->fetchColumn();
    }

    public static function delete(int $id): bool {  // Delete one item
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("DELETE FROM Content WHERE content_id = ?");
        return $stmt->execute([$id]);
    }

    public static function getPersonalizedRecommendations(?int $userId, int $limit = 6, bool $shuffle = true): array {  // Recommendations from the user's library genres
        $pdo = DB::getConnection();
        
        // Candidate pool size to pull from before selecting/shuffling
        $poolSize = max(30, $limit * 5);

        if (!$userId) {
            // Unauthenticated guests: pool top rated featured items and shuffle
            $candidates = self::getAll(['featured' => true, 'limit' => $poolSize]);
            if ($shuffle && count($candidates) > $limit) {
                shuffle($candidates);
            }
            return array_slice($candidates, 0, $limit);
        }

        // 1. Fetch user's saved items in library
        $stmt = $pdo->prepare("
            SELECT c.content_id, c.genre, c.category_id 
            FROM User_Library ul 
            JOIN Content c ON ul.content_id = c.content_id 
            WHERE ul.user_id = ?
        ");
        $stmt->execute([$userId]);
        $libraryItems = $stmt->fetchAll();

        if (empty($libraryItems)) {
            // User has no saved items yet: return top rated items
            $candidates = self::getAll(['featured' => true, 'limit' => $poolSize]);
            if ($shuffle && count($candidates) > $limit) {
                shuffle($candidates);
            }
            return array_slice($candidates, 0, $limit);
        }

        $savedIds = array_column($libraryItems, 'content_id');

        // 2. Extract and weight user's top genres
        $genreCounts = [];
        $categoryCounts = [];
        foreach ($libraryItems as $item) {
            $catId = (int)$item['category_id'];
            $categoryCounts[$catId] = ($categoryCounts[$catId] ?? 0) + 1;

            $parts = preg_split('/[\/,]+/', $item['genre']);
            foreach ($parts as $g) {
                $g = trim($g);
                if ($g !== '' && strtolower($g) !== 'uncategorized') {
                    $genreCounts[$g] = ($genreCounts[$g] ?? 0) + 1;
                }
            }
        }

        arsort($genreCounts);
        arsort($categoryCounts);
        $topGenres = array_slice(array_keys($genreCounts), 0, 8);

        // 3. Query candidate content matching user's favorite genres (excluding already saved items)
        $placeholders = implode(',', array_fill(0, count($savedIds), '?'));
        $genreLikes = [];
        $params = $savedIds; // for NOT IN (...)

        foreach ($topGenres as $tg) {
            $genreLikes[] = "LOWER(c.genre) LIKE LOWER(?)";
            $params[] = '%' . $tg . '%';
        }

        $sql = "
            SELECT c.*, cat.category_name, u.display_name AS creator_name
            FROM Content c
            JOIN Category cat ON c.category_id = cat.category_id
            LEFT JOIN User u ON c.created_by = u.user_id
            WHERE c.content_id NOT IN ($placeholders)
        ";

        if (!empty($genreLikes)) {
            $sql .= " AND (" . implode(" OR ", $genreLikes) . ")";
        }

        $sql .= " ORDER BY c.rating DESC, c.created_at DESC LIMIT " . (int)$poolSize;

        $recStmt = $pdo->prepare($sql);
        $recStmt->execute($params);
        $candidates = $recStmt->fetchAll();

        // 4. If pool is small, backfill with top items from user's favorite categories or catalog
        if (count($candidates) < $poolSize) {
            $needed = $poolSize - count($candidates);
            $existingRecIds = array_merge($savedIds, array_column($candidates, 'content_id'));
            $fillPlaceholders = implode(',', array_fill(0, count($existingRecIds), '?'));

            $fillSql = "
                SELECT c.*, cat.category_name, u.display_name AS creator_name
                FROM Content c
                JOIN Category cat ON c.category_id = cat.category_id
                LEFT JOIN User u ON c.created_by = u.user_id
                WHERE c.content_id NOT IN ($fillPlaceholders)
                ORDER BY c.rating DESC, c.created_at DESC
                LIMIT " . (int)$needed;

            $fillStmt = $pdo->prepare($fillSql);
            $fillStmt->execute($existingRecIds);
            $fillItems = $fillStmt->fetchAll();
            $candidates = array_merge($candidates, $fillItems);
        }

        if ($shuffle && count($candidates) > $limit) {
            // Shuffle candidate pool to provide fresh items on every refresh
            shuffle($candidates);
        }

        return array_slice($candidates, 0, $limit);
    }

    public static function getCategories(): array {  // All categories
        $pdo = DB::getConnection();
        $stmt = $pdo->query("SELECT * FROM Category ORDER BY category_id ASC");
        return $stmt->fetchAll();
    }

    /**
     * Get distinct, cleaned genres from imported content catalog.
     * Optionally filtered by category name.
     */
    public static function getDistinctGenres(string $categoryName = '', int $minCount = 1): array {
        $pdo = DB::getConnection();
        $sql = "SELECT c.genre FROM Content c";
        $params = [];
        if ($categoryName !== '' && strtolower($categoryName) !== 'all') {
            $sql .= " JOIN Category cat ON c.category_id = cat.category_id WHERE LOWER(cat.category_name) = LOWER(?) AND c.genre IS NOT NULL AND c.genre != ''";
            $params[] = $categoryName;
        } else {
            $sql .= " WHERE c.genre IS NOT NULL AND c.genre != ''";
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $counts = [];
        $ignored = [
            'video game', 'movie', 'novel', 'manga', 'anime', 'cinema', 
            'book industries and trade', 'advertising', 'bibliography', 
            'social science', 'language arts & disciplines', 'libraries', 
            'reference', 'political science', 'juvenile nonfiction', 'business & economics',
            'hentai', 'literary criticism', 'performing arts', 'english', 'books', 'instrumental music'
        ];

        foreach ($rows as $genreStr) {
            foreach (preg_split('/[,;\/|]+/', (string)$genreStr) as $t) {
                $c = trim($t);
                $c = preg_replace('/\s+/', ' ', $c);
                if ($c === '' || mb_strlen($c) < 2 || in_array(strtolower($c), $ignored, true)) continue;
                $counts[$c] = ($counts[$c] ?? 0) + 1;
            }
        }

        $counts = array_filter($counts, fn($n) => $n >= $minCount);
        arsort($counts);
        return array_keys(array_slice($counts, 0, 50));
    }
}

