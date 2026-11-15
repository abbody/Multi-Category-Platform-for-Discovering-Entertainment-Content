<?php
/**
 * Migration: add `franchise_key` (AI cross-category linking) to Content and create `items` VIEW.
 * Run once from CLI:  php database/migrate_franchise_key.php
 */
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../backend/models/Content.php';
require_once __DIR__ . '/../backend/models/FranchiseCascade.php';

try {
    $pdo = DB::getConnection();
    Content::ensureFranchiseColumn();
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    echo "Content.franchise_key is present (driver: {$driver}).\n";

    // Create items VIEW for Task 3 compatibility
    if ($driver === 'mysql') {
        $pdo->exec("
            CREATE OR REPLACE VIEW items AS
            SELECT 
                c.content_id AS item_id,
                c.content_id,
                c.title,
                c.category_id,
                cat.category_name AS category,
                cat.category_name,
                c.genre,
                c.summary,
                c.rating,
                c.release_date,
                c.seasons_volumes,
                c.cover_image_url AS poster,
                c.cover_image_url,
                c.banner_image_url,
                c.developer_author,
                c.publisher_studio,
                c.is_trending,
                c.is_featured,
                c.franchise_key,
                c.created_by,
                c.created_at
            FROM Content c
            JOIN Category cat ON c.category_id = cat.category_id
        ");
        echo "Created/Updated MySQL VIEW `items`.\n";
    }

    // Auto-link prominent franchises in existing database (so all items with common titles link up immediately)
    $stmt = $pdo->query("SELECT DISTINCT title, category_id FROM Content WHERE (franchise_key IS NULL OR franchise_key = '') ORDER BY rating DESC LIMIT 150");
    $candidates = $stmt->fetchAll();
    $linkedTotal = 0;
    foreach ($candidates as $cand) {
        $clean = trim((string)preg_replace('/(?::\s+|\s+[\-\x{2013}\x{2014}]\s+|\s*\(.*?\)).*/u', '', $cand['title']));
        $clean = trim((string)preg_replace('/\b\d+(?:st|nd|rd|th)?\b|\d+/ui', ' ', $clean));
        $slug = slugifyFranchiseKey($clean);
        if (strlen($slug) >= 4) {
            $linked = franchiseLinkExisting($pdo, $slug, []);
            if ($linked > 0) {
                $linkedTotal += $linked;
            }
        }
    }
    echo "Auto-linked {$linkedTotal} existing catalog items into shared franchises.\n";

    $count = $pdo->query("SELECT COUNT(*) FROM Content WHERE franchise_key IS NOT NULL AND franchise_key <> ''")->fetchColumn();
    echo "Total content items now bound to a franchise_key: {$count}\n";

} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
