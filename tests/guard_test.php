<?php
/**
 * Adult-content filter checks. Run: php tests/guard_test.php   (exit code 1 on any failure)
 */
require __DIR__ . '/../backend/models/ContentGuard.php';

$failed = 0;
function check(string $label, bool $ok): void {
    global $failed;
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n";
    if (!$ok) $failed++;
}

$blocked = fn(array $i) => ContentGuard::isAdult($i);

// Must be blocked
check('genre Hentai',                  $blocked(['title' => 'A', 'genre' => 'Drama, Hentai']));
check('genre Ecchi',                   $blocked(['title' => 'A', 'genre' => 'Comedy, Ecchi']));
check('genre Fiction / Erotica',       $blocked(['title' => 'A', 'genre' => 'Fiction / Erotica']));
check('explicit word in title',        $blocked(['title' => 'Hentai Clicker', 'genre' => 'Casual']));
check('"sex" in title',                $blocked(['title' => 'Sex Rider', 'genre' => 'Thriller']));
check('explicit summary phrase',       $blocked(['title' => 'A', 'genre' => 'Drama', 'summary' => 'A sexually explicit tale.']));
check('summary "partial nudity"',        $blocked(['title' => 'A', 'genre' => 'Casual', 'summary' => 'Contains partial nudity and sexual content.']));
check('summary "18+"',                   $blocked(['title' => 'A', 'genre' => 'Casual', 'summary' => 'An 18+ visual novel.']));
check('"adult" alone in summary allowed', !$blocked(['title' => 'A', 'genre' => 'Drama', 'summary' => 'A young adult coming-of-age story.']));
check('title "Onani Master Kurosawa"',  $blocked(['title' => 'Onani Master Kurosawa', 'genre' => 'Drama, Romance']));
check('provider flag is_adult',        $blocked(['title' => 'A', 'genre' => 'Drama', 'is_adult' => true]));
check('invalid UTF-8 blocks (fail closed)', $blocked(['title' => "Fine \xC3( Story", 'genre' => 'Drama']));
check('TMDB adult flag',               ContentGuard::tmdbIsAdult(['adult' => true]));
check('RAWG Adults Only',              ContentGuard::rawgIsAdult(['esrb_rating' => ['slug' => 'adults-only']]));
check('Books MATURE',                  ContentGuard::bookIsAdult(['maturityRating' => 'MATURE']));
// AniList path: the sync checks the FULL genre list, then keeps only the first 4 for display
$aniGenres = ['Action', 'Adventure', 'Comedy', 'Drama', 'Ecchi'];
check('AniList 5th genre Ecchi (full list)', $blocked(['genre' => implode(', ', $aniGenres)]));

// The real sync gate (AutoCatalogSync::insertIfMissing) refuses adult items before touching the database
require __DIR__ . '/../backend/models/AutoCatalogSync.php';
$gate = new ReflectionMethod('AutoCatalogSync', 'insertIfMissing');
$gate->setAccessible(true);
$base = ['category_id' => 4, 'summary' => 'x', 'rating' => 7, 'release_date' => '2020-01-01'];
check('sync gate refuses 5th-genre Ecchi',  $gate->invoke(null, $base + ['title' => 'Gate A', 'genre' => 'Action, Adventure, Comedy, Drama', 'is_adult' => $blocked(['genre' => implode(', ', $aniGenres)])]) === false);
check('sync gate refuses Hentai genre',     $gate->invoke(null, $base + ['title' => 'Gate B', 'genre' => 'Drama, Hentai']) === false);
check('sync gate refuses explicit title',   $gate->invoke(null, $base + ['title' => 'Hentai Gate C', 'genre' => 'Drama']) === false);

// Must be allowed
check('Young Adult Fiction allowed',   !$blocked(['title' => 'Dystopia', 'genre' => 'Young Adult Fiction']));
check('Sussex / Middlesex allowed',    !$blocked(['title' => 'The Sussex Murders', 'genre' => 'Mystery']) && !$blocked(['title' => 'Middlesex', 'genre' => 'Fiction']));
check('normal anime allowed',          !$blocked(['title' => 'Naruto: Shippuden', 'genre' => 'Action, Adventure', 'summary' => 'A ninja story.']));
check('long benign summary allowed',   !$blocked(['title' => 'A', 'genre' => 'Drama', 'summary' => str_repeat('A calm story. ', 5000)]));
check('AniList clean genres allowed',  !$blocked(['genre' => 'Action, Adventure, Comedy, Drama, School']));

echo $failed ? "\n$failed FAILED\n" : "\nall passed\n";
exit($failed ? 1 : 0);
