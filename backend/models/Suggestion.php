<?php
require_once __DIR__ . '/../../config/db_connect.php';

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
     * - Updates Suggestion status to 'Approved'
     * - Inserts into Content table
     * - Rolls back on failure
     */
    public static function approve(int $suggestionId, int $reviewerId, array $overrides = []): ?int {
        $pdo = DB::getConnection();
        $suggestion = self::findById($suggestionId);
        if (!$suggestion || $suggestion['status'] !== 'Pending') {
            return null;
        }

        $pdo->beginTransaction();
        try {
            // 1. Update Suggestion
            $stmt = $pdo->prepare("
                UPDATE Suggestion 
                SET status = 'Approved', reviewer_id = ?, reviewed_at = CURRENT_TIMESTAMP 
                WHERE suggestion_id = ?
            ");
            $stmt->execute([$reviewerId, $suggestionId]);

            // 2. Insert into Content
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
}
