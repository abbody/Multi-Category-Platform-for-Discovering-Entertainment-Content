<?php
require_once __DIR__ . '/../../config/db_connect.php';

class Content {
    public static function getAll(array $filters = []): array {
        $pdo = DB::getConnection();
        $sql = "SELECT c.*, cat.category_name, u.display_name AS creator_name 
                FROM Content c
                JOIN Category cat ON c.category_id = cat.category_id
                LEFT JOIN User u ON c.created_by = u.user_id
                WHERE 1=1";
        $params = [];

        if (!empty($filters['category_id'])) {
            $sql .= " AND c.category_id = ?";
            $params[] = $filters['category_id'];
        }

        if (!empty($filters['category_name'])) {
            $sql .= " AND LOWER(cat.category_name) = LOWER(?)";
            $params[] = $filters['category_name'];
        }

        if (!empty($filters['genres']) && is_array($filters['genres'])) {
            $genreClauses = [];
            foreach ($filters['genres'] as $g) {
                $trimmed = trim($g);
                if ($trimmed !== '' && strtolower($trimmed) !== 'all') {
                    $genreClauses[] = "LOWER(c.genre) LIKE LOWER(?)";
                    $params[] = '%' . $trimmed . '%';
                }
            }
            if (!empty($genreClauses)) {
                $sql .= " AND (" . implode(" OR ", $genreClauses) . ")";
            }
        } elseif (!empty($filters['genre'])) {
            $genreList = array_filter(array_map('trim', explode(',', $filters['genre'])));
            $genreClauses = [];
            foreach ($genreList as $g) {
                if ($g !== '' && strtolower($g) !== 'all') {
                    $genreClauses[] = "LOWER(c.genre) LIKE LOWER(?)";
                    $params[] = '%' . $g . '%';
                }
            }
            if (!empty($genreClauses)) {
                $sql .= " AND (" . implode(" OR ", $genreClauses) . ")";
            }
        }

        if (!empty($filters['query'])) {
            $sql .= " AND (LOWER(c.title) LIKE LOWER(?) OR LOWER(c.summary) LIKE LOWER(?) OR LOWER(c.genre) LIKE LOWER(?))";
            $queryParam = '%' . $filters['query'] . '%';
            $params[] = $queryParam;
            $params[] = $queryParam;
            $params[] = $queryParam;
        }

        if (!empty($filters['trending'])) {
            $sql .= " AND c.is_trending = 1";
        }

        if (!empty($filters['featured'])) {
            $sql .= " AND c.is_featured = 1";
        }

        $sql .= " ORDER BY c.rating DESC, c.created_at DESC";

        if (!empty($filters['limit'])) {
            $sql .= " LIMIT " . (int)$filters['limit'];
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function findById(int $id): ?array {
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

        return $item;
    }

    public static function create(array $data): int {
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("
            INSERT INTO Content (title, category_id, genre, summary, rating, release_date, seasons_volumes, cover_image_url, banner_image_url, developer_author, publisher_studio, is_trending, is_featured, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['title'],
            $data['category_id'],
            $data['genre'],
            $data['summary'],
            $data['rating'] ?? 0.0,
            $data['release_date'],
            $data['seasons_volumes'] ?? null,
            $data['cover_image_url'],
            $data['banner_image_url'] ?? null,
            $data['developer_author'] ?? null,
            $data['publisher_studio'] ?? null,
            !empty($data['is_trending']) ? 1 : 0,
            !empty($data['is_featured']) ? 1 : 0,
            $data['created_by']
        ]);
        return (int)$pdo->lastInsertId();
    }

    public static function update(int $id, array $data): bool {
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("
            UPDATE Content SET 
                title = ?, category_id = ?, genre = ?, summary = ?, rating = ?, 
                release_date = ?, seasons_volumes = ?, cover_image_url = ?, banner_image_url = ?, 
                developer_author = ?, publisher_studio = ?, is_trending = ?, is_featured = ?
            WHERE content_id = ?
        ");
        return $stmt->execute([
            $data['title'],
            $data['category_id'],
            $data['genre'],
            $data['summary'],
            $data['rating'] ?? 0.0,
            $data['release_date'],
            $data['seasons_volumes'] ?? null,
            $data['cover_image_url'],
            $data['banner_image_url'] ?? null,
            $data['developer_author'] ?? null,
            $data['publisher_studio'] ?? null,
            !empty($data['is_trending']) ? 1 : 0,
            !empty($data['is_featured']) ? 1 : 0,
            $id
        ]);
    }

    public static function delete(int $id): bool {
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("DELETE FROM Content WHERE content_id = ?");
        return $stmt->execute([$id]);
    }

    public static function getCategories(): array {
        $pdo = DB::getConnection();
        $stmt = $pdo->query("SELECT * FROM Category ORDER BY category_id ASC");
        return $stmt->fetchAll();
    }
}
