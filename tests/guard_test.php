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
check('title "Onani Master Kurosawa"',  $blocked(['title' => 'Onani Master Kurosawa', 'genre' => 'Drama, Romance']));
check('provider flag is_adult',        $blocked(['title' => 'A', 'genre' => 'Drama', 'is_adult' => true]));
check('invalid UTF-8 blocks (fail closed)', $blocked(['title' => "Fine \xC3( Story", 'genre' => 'Drama']));
check('TMDB adult flag',               ContentGuard::tmdbIsAdult(['adult' => true]));
check('RAWG Adults Only',              ContentGuard::rawgIsAdult(['esrb_rating' => ['slug' => 'adults-only']]));
check('Books MATURE',                  ContentGuard::bookIsAdult(['maturityRating' => 'MATURE']));
check('Jikan Rx rating',               ContentGuard::jikanIsAdult(['rating' => 'Rx - Hentai']));
check('Jikan 5th genre Ecchi',         ContentGuard::jikanIsAdult(['genres' => [
    ['name' => 'Action'], ['name' => 'Adventure'], ['name' => 'Comedy'], ['name' => 'Fantasy'], ['name' => 'Ecchi'],
]]));

// Must be allowed
check('Young Adult Fiction allowed',   !$blocked(['title' => 'Dystopia', 'genre' => 'Young Adult Fiction']));
check('Sussex / Middlesex allowed',    !$blocked(['title' => 'The Sussex Murders', 'genre' => 'Mystery']) && !$blocked(['title' => 'Middlesex', 'genre' => 'Fiction']));
check('normal anime allowed',          !$blocked(['title' => 'Naruto: Shippuden', 'genre' => 'Action, Adventure', 'summary' => 'A ninja story.']));
check('long benign summary allowed',   !$blocked(['title' => 'A', 'genre' => 'Drama', 'summary' => str_repeat('A calm story. ', 5000)]));
check('Jikan clean genres allowed',    !ContentGuard::jikanIsAdult(['rating' => 'PG-13', 'genres' => [['name' => 'Action']], 'themes' => [['name' => 'School']]]));

echo $failed ? "\n$failed FAILED\n" : "\nall passed\n";
exit($failed ? 1 : 0);
