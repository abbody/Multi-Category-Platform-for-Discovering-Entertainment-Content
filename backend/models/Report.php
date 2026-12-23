<?php
require_once __DIR__ . '/../../config/db_connect.php';

/** User reports about catalog items (inappropriate or wrong content). */
class Report {
    /** Save a report. Returns false if this user already reported this item. */
    public static function create(int $contentId, int $userId, string $reason): bool {
        $stmt = DB::getConnection()->prepare(
            'INSERT IGNORE INTO Content_Report (content_id, user_id, reason) VALUES (?, ?, ?)'
        );
        $stmt->execute([$contentId, $userId, $reason]);
        return $stmt->rowCount() > 0;
    }

    /** Reported items, most-reported first, each with its individual reports. */
    public static function listOpen(): array {
        $pdo = DB::getConnection();
        $rows = $pdo->query("
            SELECT r.report_id, r.content_id, r.reason, r.created_at, u.display_name AS reporter,
                   c.title, c.cover_image_url, cat.category_name
            FROM Content_Report r
            JOIN Content c ON c.content_id = r.content_id
            JOIN Category cat ON cat.category_id = c.category_id
            JOIN User u ON u.user_id = r.user_id
            ORDER BY r.created_at DESC
        ")->fetchAll();

        $items = [];
        foreach ($rows as $r) {
            $id = (int)$r['content_id'];
            $items[$id] ??= [
                'content_id'      => $id,
                'title'           => $r['title'],
                'category_name'   => $r['category_name'],
                'cover_image_url' => $r['cover_image_url'],
                'reports'         => [],
            ];
            $items[$id]['reports'][] = [
                'reporter'   => $r['reporter'],
                'reason'     => $r['reason'],
                'created_at' => $r['created_at'],
            ];
        }
        usort($items, fn($a, $b) => count($b['reports']) <=> count($a['reports']));
        return $items;
    }

    /** Admin decided the item is fine: clear its reports. */
    public static function dismiss(int $contentId): bool {
        $stmt = DB::getConnection()->prepare('DELETE FROM Content_Report WHERE content_id = ?');
        $stmt->execute([$contentId]);
        return $stmt->rowCount() > 0;
    }
}
