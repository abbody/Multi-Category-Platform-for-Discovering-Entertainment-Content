<?php
/**
 * Franchise linking (used by Content.php)
 * Tags existing catalog items whose titles match a franchise slug with that franchise_key.
 */
require_once __DIR__ . '/../../config/db_connect.php';
require_once __DIR__ . '/../api/ai_resolver.php';

/**
 * Bind EXISTING, not-yet-linked catalog items to $franchiseKey when their slugified title
 * equals or starts with the franchise key (or one of the AI search queries).
 *   e.g. key "re-zero" matches "Re:ZERO -Starting Life in Another World- Season 2"
 * Very short slugs (< 4 letters) are ignored to avoid false positives.
 *
 * @return int number of items linked
 */
function franchiseLinkExisting(PDO $pdo, string $franchiseKey, array $searchQueries, int $limit = 40): int {
    $patterns = [$franchiseKey];
    foreach ($searchQueries as $q) {
        $patterns[] = slugifyFranchiseKey((string)$q);
    }
    $patterns = array_values(array_unique(array_filter($patterns, fn($p) => strlen(str_replace('-', '', $p)) >= 4)));
    if (!$patterns) return 0;

    $matches = [];
    foreach ($patterns as $pattern) {
        // Narrow candidates in SQL with each slug token, then verify the slug prefix in PHP
        $tokens = array_slice(array_filter(explode('-', $pattern), fn($t) => strlen($t) >= 2), 0, 4);
        if (!$tokens) continue;
        $where  = implode(' AND ', array_fill(0, count($tokens), 'LOWER(title) LIKE ?'));
        $stmt   = $pdo->prepare("SELECT content_id, title FROM Content WHERE (franchise_key IS NULL OR franchise_key = '') AND {$where} LIMIT 300");
        $stmt->execute(array_map(fn($t) => '%' . $t . '%', $tokens));

        foreach ($stmt->fetchAll() as $row) {
            $slug = slugifyFranchiseKey($row['title']);
            if ($slug === $pattern || str_starts_with($slug, $pattern . '-')) {
                $matches[(int)$row['content_id']] = true;
                if (count($matches) >= $limit) break 2;
            }
        }
    }
    if (!$matches) return 0;

    $ids  = array_keys($matches);
    $in   = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("UPDATE Content SET franchise_key = ? WHERE content_id IN ({$in}) AND (franchise_key IS NULL OR franchise_key = '')");
    $stmt->execute(array_merge([$franchiseKey], $ids));
    return $stmt->rowCount();
}
