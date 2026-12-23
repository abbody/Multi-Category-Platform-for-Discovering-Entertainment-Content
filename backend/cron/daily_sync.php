<?php
/**
 * Daily catalog job, run by Windows Task Scheduler (task "MCD Daily Catalog Sync").
 * Adds new releases, re-ranks Trending Now and fills in missing ratings of recent releases.
 *
 * Run by hand:  C:\wamp64\bin\php\php8.3.14\php.exe C:\wamp64\www\FYP\backend\cron\daily_sync.php
 */

// Command line only: never run from a browser
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../models/AutoCatalogSync.php';

set_time_limit(0);
$start = microtime(true);

try {
    $result = AutoCatalogSync::runDailySync();
} catch (\Throwable $e) {
    fwrite(STDERR, date('Y-m-d H:i:s') . ' Sync failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

if ($result === null) {
    fwrite(STDERR, date('Y-m-d H:i:s') . ' Skipped: MySQL is not running (start WAMP).' . PHP_EOL);
    exit(1);
}

printf(
    "%s Done in %ds: %d new items, %d ratings filled in.\n",
    date('Y-m-d H:i:s'),
    (int)(microtime(true) - $start),
    $result['total_added'],
    count($result['ratings_updated'])
);
