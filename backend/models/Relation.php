<?php
require_once __DIR__ . '/../../config/db_connect.php';

class Relation {
    public static function create(int $contentIdA, int $contentIdB, string $type = 'Adapted From'): bool {
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("
            INSERT INTO Content_Relations (content_id_a, content_id_b, relation_type) 
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE relation_type = VALUES(relation_type)
        ");
        return $stmt->execute([$contentIdA, $contentIdB, $type]);
    }

    public static function delete(int $contentIdA, int $contentIdB): bool {
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("
            DELETE FROM Content_Relations 
            WHERE (content_id_a = ? AND content_id_b = ?) 
               OR (content_id_a = ? AND content_id_b = ?)
        ");
        return $stmt->execute([$contentIdA, $contentIdB, $contentIdB, $contentIdA]);
    }
}
