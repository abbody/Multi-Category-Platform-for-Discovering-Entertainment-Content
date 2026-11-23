<?php
require_once __DIR__ . '/../../config/db_connect.php';
require_once __DIR__ . '/Content.php';

class Suggestion {
    public static function getAll(array $filters = []): array {
        $pdo = DB::getConnection();
        $sql = "SELECT s.*, cat.category_name, u.display_name AS submitter_name, u.email AS submitter_email,
                       rev.display_name AS reviewer_name
                FROM Suggestion s
                JOIN Category cat ON s.category_id = cat.category_id
                JOIN User u ON s.submitter_id = u.user_id
                LEFT JOIN User rev ON s.reviewer_id = rev.user_id
                WHERE 1=1";
        $params = [];

        if (!empty($filters['status'])) {
            $sql .= " AND s.status = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['submitter_id'])) {
            $sql .= " AND s.submitter_id = ?";
            $params[] = $filters['submitter_id'];
        }

        if (!empty($filters['category_id'])) {
            $sql .= " AND s.category_id = ?";
            $params[] = $filters['category_id'];
        }

        $sql .= " ORDER BY s.submitted_at DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function findById(int $id): ?array {
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("SELECT s.*, cat.category_name, u.display_name AS submitter_name, u.email AS submitter_email,
                                      rev.display_name AS reviewer_name
                               FROM Suggestion s
                               JOIN Category cat ON s.category_id = cat.category_id
                               JOIN User u ON s.submitter_id = u.user_id
                               LEFT JOIN User rev ON s.reviewer_id = rev.user_id
                               WHERE s.suggestion_id = ?");
        $stmt->execute([$id]);
        $res = $stmt->fetch();
        return $res ?: null;
    }

    public static function create(array $data): int {
        ContentGuard::assertAllowed($data);
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("
            INSERT INTO Suggestion (submitter_id, title, category_id, genre, summary, rating, release_date, seasons_volumes, developer_author, publisher_studio, cover_image_url, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')
        ");
        $stmt->execute([
            $data['submitter_id'],
            $data['title'],
            $data['category_id'],
            $data['genre'],
            $data['summary'],
            isset($data['rating']) ? (float)$data['rating'] : 9.0,
            $data['release_date'],
            $data['seasons_volumes'] ?? null,
            $data['developer_author'] ?? null,
            $data['publisher_studio'] ?? null,
            $data['cover_image_url'] ?? null
        ]);
        return (int)$pdo->lastInsertId();
    }

    /**
     * Approve a suggestion atomically:
     * - Inserts into Content table
     * - Updates Suggestion status to 'Approved' and links content_id
     * - Rolls back on failure
     */
    public static function approve(int $suggestionId, int $reviewerId, array $overrides = []): ?int {
        $pdo = DB::getConnection();
        $suggestion = self::findById($suggestionId);
        if (!$suggestion || $suggestion['status'] !== 'Pending') {
            return null;
        }

        // Never publish adult content, including pending suggestions and admin overrides
        ContentGuard::assertAllowed([
            'title'   => $suggestion['title'],
            'genre'   => $overrides['genre'] ?? $suggestion['genre'],
            'summary' => $overrides['summary'] ?? $suggestion['summary'],
        ]);

        $pdo->beginTransaction();
        try {
            // 1. Insert into Content
            $coverUrl = !empty($overrides['cover_image_url']) ? $overrides['cover_image_url'] : ($suggestion['cover_image_url'] ?: 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=800&q=80');
            $rating = isset($overrides['rating']) ? (float)$overrides['rating'] : (!empty($suggestion['rating']) ? (float)$suggestion['rating'] : 9.0);
            $genre = $overrides['genre'] ?? $suggestion['genre'];
            $summary = $overrides['summary'] ?? $suggestion['summary'];
            $releaseDate = $overrides['release_date'] ?? $suggestion['release_date'];
            $seasonsVolumes = $overrides['seasons_volumes'] ?? $suggestion['seasons_volumes'];
            $devAuthor = !empty($overrides['developer_author']) ? $overrides['developer_author'] : (!empty($suggestion['developer_author']) ? $suggestion['developer_author'] : 'Community Contributor');
            $pubStudio = !empty($overrides['publisher_studio']) ? $overrides['publisher_studio'] : (!empty($suggestion['publisher_studio']) ? $suggestion['publisher_studio'] : 'Archive Discovery');

            $insertStmt = $pdo->prepare("
                INSERT INTO Content (title, category_id, genre, summary, rating, release_date, seasons_volumes, cover_image_url, developer_author, publisher_studio, is_featured, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
            ");
            $insertStmt->execute([
                $suggestion['title'],
                $suggestion['category_id'],
                $genre,
                $summary,
                $rating,
                $releaseDate,
                $seasonsVolumes,
                $coverUrl,
                $devAuthor,
                $pubStudio,
                $suggestion['submitter_id']
            ]);
            $newContentId = (int)$pdo->lastInsertId();

            // 2. Update Suggestion and save linked content_id
            $stmt = $pdo->prepare("
                UPDATE Suggestion 
                SET status = 'Approved', reviewer_id = ?, reviewed_at = CURRENT_TIMESTAMP, content_id = ? 
                WHERE suggestion_id = ?
            ");
            $stmt->execute([$reviewerId, $newContentId, $suggestionId]);

            $pdo->commit();
            return $newContentId;
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function reject(int $suggestionId, int $reviewerId, string $reason): bool {
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("
            UPDATE Suggestion 
            SET status = 'Rejected', reviewer_id = ?, reviewed_at = CURRENT_TIMESTAMP, rejection_reason = ? 
            WHERE suggestion_id = ?
        ");
        return $stmt->execute([$reviewerId, $reason, $suggestionId]);
    }

    /**
     * Update a suggestion (Pending, Approved, or Rejected).
     * If already approved, also synchronizes the linked Content record.
     */
    public static function update(int $suggestionId, array $data): bool {
        $pdo = DB::getConnection();
        $suggestion = self::findById($suggestionId);
        if (!$suggestion) {
            return false;
        }

        $title = !empty($data['title']) ? trim($data['title']) : $suggestion['title'];
        $categoryId = !empty($data['category_id']) ? (int)$data['category_id'] : (int)$suggestion['category_id'];
        $genre = isset($data['genre']) ? trim($data['genre']) : $suggestion['genre'];
        $summary = isset($data['summary']) ? trim($data['summary']) : $suggestion['summary'];
        $rating = isset($data['rating']) ? (float)$data['rating'] : (float)$suggestion['rating'];
        $releaseDate = !empty($data['release_date']) ? trim($data['release_date']) : $suggestion['release_date'];
        $seasonsVolumes = array_key_exists('seasons_volumes', $data) ? $data['seasons_volumes'] : $suggestion['seasons_volumes'];
        $developerAuthor = array_key_exists('developer_author', $data) ? $data['developer_author'] : $suggestion['developer_author'];
        $publisherStudio = array_key_exists('publisher_studio', $data) ? $data['publisher_studio'] : $suggestion['publisher_studio'];
        $coverImageUrl = !empty($data['cover_image_url']) ? trim($data['cover_image_url']) : $suggestion['cover_image_url'];

        ContentGuard::assertAllowed(['title' => $title, 'genre' => $genre, 'summary' => $summary]);

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("
                UPDATE Suggestion 
                SET title = ?, category_id = ?, genre = ?, summary = ?, rating = ?, 
                    release_date = ?, seasons_volumes = ?, developer_author = ?, publisher_studio = ?, 
                    cover_image_url = ?
                WHERE suggestion_id = ?
            ");
            $stmt->execute([
                $title,
                $categoryId,
                $genre,
                $summary,
                $rating,
                $releaseDate,
                $seasonsVolumes,
                $developerAuthor,
                $publisherStudio,
                $coverImageUrl,
                $suggestionId
            ]);

            // Sync with Content if linked
            $contentId = !empty($suggestion['content_id']) ? (int)$suggestion['content_id'] : null;
            if (!$contentId && $suggestion['status'] === 'Approved') {
                $findStmt = $pdo->prepare("SELECT content_id FROM Content WHERE title = ? AND category_id = ? LIMIT 1");
                $findStmt->execute([$suggestion['title'], $suggestion['category_id']]);
                $matched = $findStmt->fetch();
                if ($matched) {
                    $contentId = (int)$matched['content_id'];
                    $pdo->prepare("UPDATE Suggestion SET content_id = ? WHERE suggestion_id = ?")->execute([$contentId, $suggestionId]);
                }
            }

            if ($contentId) {
                Content::update($contentId, [
                    'title' => $title,
                    'category_id' => $categoryId,
                    'genre' => $genre,
                    'summary' => $summary,
                    'rating' => $rating,
                    'release_date' => $releaseDate,
                    'seasons_volumes' => $seasonsVolumes,
                    'cover_image_url' => $coverImageUrl ?: 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=800&q=80',
                    'developer_author' => $developerAuthor,
                    'publisher_studio' => $publisherStudio
                ]);
            }

            $pdo->commit();
            return true;
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Delete a suggestion.
     * If the suggestion was approved and linked to a Content item, deletes the Content item too.
     */
    public static function delete(int $suggestionId): bool {
        $pdo = DB::getConnection();
        $suggestion = self::findById($suggestionId);
        if (!$suggestion) {
            return false;
        }

        $pdo->beginTransaction();
        try {
            $contentId = !empty($suggestion['content_id']) ? (int)$suggestion['content_id'] : null;
            if (!$contentId && $suggestion['status'] === 'Approved') {
                $findStmt = $pdo->prepare("SELECT content_id FROM Content WHERE title = ? AND category_id = ? LIMIT 1");
                $findStmt->execute([$suggestion['title'], $suggestion['category_id']]);
                $matched = $findStmt->fetch();
                if ($matched) {
                    $contentId = (int)$matched['content_id'];
                }
            }

            // 1. Delete from Suggestion first to avoid FK block
            $stmt = $pdo->prepare("DELETE FROM Suggestion WHERE suggestion_id = ?");
            $stmt->execute([$suggestionId]);

            // 2. If it was linked to published catalog Content, remove that Content too
            if ($contentId) {
                Content::delete($contentId);
            }

            $pdo->commit();
            return true;
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}

