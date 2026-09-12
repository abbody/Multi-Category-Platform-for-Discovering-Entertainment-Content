<?php
require_once __DIR__ . '/../../config/db_connect.php';

class User {
    public static function findById(int $id): ?array {
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("SELECT user_id, email, display_name, role, facebook_id, avatar_url, created_at FROM User WHERE user_id = ?");
        $stmt->execute([$id]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public static function findByEmail(string $email): ?array {
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM User WHERE LOWER(email) = LOWER(?)");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public static function findByFacebookId(string $facebookId): ?array {
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM User WHERE facebook_id = ?");
        $stmt->execute([$facebookId]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public static function create(string $email, string $displayName, string $password, string $role = 'User', ?string $facebookId = null, ?string $avatarUrl = null): array {
        $pdo = DB::getConnection();
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $pdo->prepare("INSERT INTO User (email, display_name, password_hash, role, facebook_id, avatar_url) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$email, $displayName, $hash, $role, $facebookId, $avatarUrl]);
        $id = (int)$pdo->lastInsertId();
        return self::findById($id);
    }

    public static function verifyPassword(string $password, string $hash, ?int $userId = null): bool {
        // Standard Bcrypt verification
        if (password_verify($password, $hash)) {
            return true;
        }

        // Direct comparison for plain-text entries created manually in phpMyAdmin
        if ($password === $hash) {
            // Auto-upgrade plain text to bcrypt in database if userId provided
            if ($userId) {
                try {
                    $pdo = DB::getConnection();
                    $newHash = password_hash($password, PASSWORD_BCRYPT);
                    $stmt = $pdo->prepare("UPDATE User SET password_hash = ? WHERE user_id = ?");
                    $stmt->execute([$newHash, $userId]);
                } catch (Exception $e) {
                    // Ignore upgrade failure
                }
            }
            return true;
        }

        return false;
    }
}
