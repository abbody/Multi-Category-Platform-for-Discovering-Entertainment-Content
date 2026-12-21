<?php
require_once __DIR__ . '/../../config/db_connect.php';

class Library {
    public static function getUserLibrary(int $userId): array {  // User's saved items, newest first
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("
            SELECT c.*, cat.category_name, l.saved_at
            FROM User_Library l
            JOIN Content c ON l.content_id = c.content_id
            JOIN Category cat ON c.category_id = cat.category_id
            WHERE l.user_id = ?
            ORDER BY l.saved_at DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public static function isSaved(int $userId, int $contentId): bool {  // Is this item saved?
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("SELECT library_id FROM User_Library WHERE user_id = ? AND content_id = ?");
        $stmt->execute([$userId, $contentId]);
        return (bool)$stmt->fetch();
    }

    public static function toggle(int $userId, int $contentId): bool {  // Add if missing, remove if saved
        $pdo = DB::getConnection();
        if (self::isSaved($userId, $contentId)) {
            $stmt = $pdo->prepare("DELETE FROM User_Library WHERE user_id = ? AND content_id = ?");
            $stmt->execute([$userId, $contentId]);
            return false; // Removed
        } else {
            $stmt = $pdo->prepare("INSERT INTO User_Library (user_id, content_id) VALUES (?, ?)");
            $stmt->execute([$userId, $contentId]);
            return true; // Added
        }
    }
}
