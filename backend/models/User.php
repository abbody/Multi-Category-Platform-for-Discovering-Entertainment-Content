<?php
require_once __DIR__ . '/../../config/db_connect.php';

class User {
    public static function findById(int $id): ?array {  // User by id
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("SELECT user_id, email, display_name, role, facebook_id, avatar_url, created_at FROM User WHERE user_id = ?");
        $stmt->execute([$id]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public static function findByEmail(string $email): ?array {  // User by email (login)
        $pdo = DB::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM User WHERE LOWER(email) = LOWER(?)");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public static function create(string $email, string $displayName, string $password, string $role = 'User', ?string $facebookId = null, ?string $avatarUrl = null): array {  // New user with bcrypt-hashed password
        $pdo = DB::getConnection();
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $pdo->prepare("INSERT INTO User (email, display_name, password_hash, role, facebook_id, avatar_url) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$email, $displayName, $hash, $role, $facebookId, $avatarUrl]);
        $id = (int)$pdo->lastInsertId();
        return self::findById($id);
    }

    public static function verifyPassword(string $password, string $hash): bool {  // Check password against its bcrypt hash
        return password_verify($password, $hash);
    }
}
