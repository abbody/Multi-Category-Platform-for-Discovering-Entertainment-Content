<?php
/**
 * CLI Command-Line Automated Catalog Synchronization
 * Run with: php backend/scripts/sync_all.php [category] [limit]
 * Examples:
 *   php backend/scripts/sync_all.php all 100
 *   php backend/scripts/sync_all.php anime 150
 *   php backend/scripts/sync_all.php manga 150
 * Can be scheduled in Windows Task Scheduler or Linux Cron.
 */

require_once __DIR__ . '/../models/AutoCatalogSync.php';

echo "=====================================================\n";
echo "  MCD Automated Catalog Synchronization Engine\n";
echo "=====================================================\n\n";

echo "Current Category Counts in MCD Database:\n";
foreach (AutoCatalogSync::getCategoryCounts() as $c) {
    echo "  - {$c['category_name']}: {$c['total_items']} items\n";
}

$target = $argv[1] ?? 'all';
$limit = !empty($argv[2]) ? (int)$argv[2] : 100;

echo "\nInitiating synchronization (Target: {$target}, Limit per category: {$limit})...\n\n";

if ($target === 'anime') {
    echo "Syncing Anime from AniList GraphQL (up to {$limit})...\n";
    $r = AutoCatalogSync::syncAnime($limit);
    echo "  -> Added: {$r['added']} | Skipped: {$r['skipped']}\n";
} elseif ($target === 'manga') {
    echo "Syncing Manga from AniList GraphQL (up to {$limit})...\n";
    $r = AutoCatalogSync::syncManga($limit);
    echo "  -> Added: {$r['added']} | Skipped: {$r['skipped']}\n";
} elseif ($target === 'movie') {
    echo "Syncing Movies from TMDB (up to {$limit})...\n";
    $r = AutoCatalogSync::syncMovies($limit);
    echo "  -> Added: {$r['added']} | Skipped: {$r['skipped']}\n";
} elseif ($target === 'game') {
    echo "Syncing Video Games from RAWG (up to {$limit})...\n";
    $r = AutoCatalogSync::syncVideoGames($limit);
    echo "  -> Added: {$r['added']} | Skipped: {$r['skipped']}\n";
} elseif ($target === 'novel') {
    echo "Syncing Novels from Google Books (up to {$limit})...\n";
    $r = AutoCatalogSync::syncNovels($limit);
    echo "  -> Added: {$r['added']} | Skipped: {$r['skipped']}\n";
} else {
    echo "Executing Full Catalog Sync across All 5 Categories (up to {$limit} each)...\n";
    $res = AutoCatalogSync::syncAll($limit);
    echo "\nSync Completed!\n";
    echo "  Total New Items Added: {$res['total_added']}\n";
    echo "  Total Skipped (Duplicates): {$res['total_skipped']}\n\n";
    foreach ($res['breakdown'] as $k => $b) {
        echo "  [{$b['category']}] ({$b['service']}): +{$b['added']} added, {$b['skipped']} existing\n";
    }
}

echo "\nUpdated Category Counts in MCD Database:\n";
foreach (AutoCatalogSync::getCategoryCounts() as $c) {
    echo "  - {$c['category_name']}: {$c['total_items']} items\n";
}
echo "\nDone!\n";
