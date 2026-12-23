<?php
/**
 * Automated Catalog Synchronization & Ingestion Engine
 * Supports:
 * 1. Modes: 'latest' (Daily New Releases & Trending) vs 'popular' (All-Time Acclaimed)
 * 2. Unlimited or Configurable Batch Limits with deep multi-page pagination
 * 3. Daily Automatic Background Sync (keeps MCD fresh every single day)
 * 4. Zero duplicate insertion, automated normalization across all 5 providers
 */

require_once __DIR__ . '/../../config/db_connect.php';
require_once __DIR__ . '/../config/api_keys.php';
require_once __DIR__ . '/Content.php';
require_once __DIR__ . '/ContentGuard.php';

class AutoCatalogSync {

    const CAT_VIDEO_GAME = 1;
    const CAT_MOVIE      = 2;
    const CAT_NOVEL      = 3;
    const CAT_ANIME      = 4;
    const CAT_MANGA      = 5;
    const CAT_TV_SERIES  = 6;

    /**
     * Get current catalog item counts per category.
     */
    public static function getCategoryCounts(): array {
        $pdo = DB::getConnection();
        $stmt = $pdo->query('
            SELECT cat.category_id, cat.category_name, COUNT(c.content_id) AS total_items
            FROM Category cat
            LEFT JOIN Content c ON cat.category_id = c.category_id
            GROUP BY cat.category_id, cat.category_name
            ORDER BY cat.category_id ASC
        ');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get sync state metadata (last sync time, mode, auto-daily status).
     */
    public static function getSyncState(): array {
        $file = __DIR__ . '/../config/sync_state.json';
        if (file_exists($file)) {
            $data = json_decode((string)file_get_contents($file), true);
            if (is_array($data)) return $data;
        }
        return [
            'last_sync'           => null,
            'last_sync_formatted' => 'Never',
            'last_mode'           => 'latest',
            'last_added'          => 0,
            'auto_daily_enabled'  => true
        ];
    }

    /**
     * Record sync completion timestamp.
     */
    public static function recordSync(string $mode, int $added): void {
        $file = __DIR__ . '/../config/sync_state.json';
        $data = [
            'last_sync'           => time(),
            'last_sync_formatted' => date('Y-m-d H:i:s'),
            'last_mode'           => $mode,
            'last_added'          => $added,
            'auto_daily_enabled'  => true
        ];
        @file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT));
    }

    /**
     * Automatically trigger daily new release sync if > 24 hours have passed.
     */
    /**
     * Fallback only: the daily job normally runs from Windows Task Scheduler
     * (backend/cron/daily_sync.php). If that hasn't run for $maxAgeSeconds,
     * a page visit runs it instead so the catalog never goes stale.
     */
    public static function checkAndRunDailySyncIfNeeded(int $maxAgeSeconds = 129600): bool {
        $lastSync = (int)(self::getSyncState()['last_sync'] ?? 0);
        if ((time() - $lastSync) < $maxAgeSeconds) {
            return false;
        }
        return self::runDailySync() !== null;
    }

    /**
     * The daily job: new releases (up to 50 per category), Trending Now, then
     * missing ratings of recent releases. Returns null without doing anything
     * when MySQL is down, so the SQLite fallback copy is never synced into.
     */
    public static function runDailySync(): ?array {
        if (DB::getConnection()->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            return null;
        }
        // Touch state first to prevent duplicate concurrent runs
        self::recordSync('latest', 0);
        $result = self::syncAll(50, 'latest');
        $result['ratings_updated'] = self::refreshRecentRatings();
        return $result;
    }

    // -----------------------------------------------------------------------
    // ANIME SYNC (AniList GraphQL)
    // -----------------------------------------------------------------------
    public static function syncAnime(int $limit = 100, string $mode = 'latest'): array {
        $targetAdded = ($limit > 0 && $limit < 9999) ? min($limit, 50) : 25;
        $maxPages = 25;

        $sortClause = ($mode === 'latest')
            ? '[TRENDING_DESC]'
            : '[POPULARITY_DESC]';

        $statusClause = ($mode === 'latest')
            ? ', status_in: [RELEASING, NOT_YET_RELEASED, FINISHED]'
            : '';

        $query = <<<GQL
query (\$page: Int, \$perPage: Int) {
  Page(page: \$page, perPage: \$perPage) {
    pageInfo { hasNextPage }
    media(type: ANIME, isAdult: false, sort: {$sortClause}{$statusClause}) {
      id
      title { english romaji }
      coverImage { large }
      bannerImage
      description
      averageScore
      genres
      startDate { year month day }
      episodes
      studios(isMain: true) { nodes { name } }
      staff(perPage: 15) { edges { role node { name { full } } } }
    }
  }
}
GQL;
        $added = 0;
        $skipped = 0;
        $details = [];
        $page = 1;
        $pageSize = 50;
        $emptyPages = 0;

        while ($added < $targetAdded && $page <= $maxPages) {
            $res = self::postGraphQL('https://graphql.anilist.co', $query, ['page' => $page, 'perPage' => $pageSize]);
            $items = $res['data']['Page']['media'] ?? [];
            if (empty($items)) break;

            $pageAdded = 0;
            foreach ($items as $m) {
                if ($added >= $targetAdded) break 2;

                $title = cleanAutoText($m['title']['english'] ?? '') ?: cleanAutoText($m['title']['romaji'] ?? '');
                if ($title === '') continue;

                $episodes = $m['episodes'] ?? null;
                $seasonText = $episodes ? "{$episodes} " . ($episodes == 1 ? 'Episode' : 'Episodes') : null;
                $studio = cleanAutoText($m['studios']['nodes'][0]['name'] ?? '') ?: null;
                $creator = self::staffByRole($m['staff']['edges'] ?? [], '/^(Chief )?Director|^Original Creator/i');
                $genres = !empty($m['genres']) ? implode(', ', array_slice($m['genres'], 0, 4)) : 'Anime';
                $rating = !empty($m['averageScore']) ? round((float)$m['averageScore'] / 10, 1) : null;

                $y = $m['startDate']['year'] ?? null;
                $mo = $m['startDate']['month'] ?? 1;
                $d = $m['startDate']['day'] ?? 1;
                $releaseDate = $y ? sprintf('%04d-%02d-%02d', $y, $mo ?: 1, $d ?: 1) : null;

                $inserted = self::insertIfMissing([
                    'title'            => $title,
                    'category_id'      => self::CAT_ANIME,
                    'genre'            => $genres,
                    'summary'          => cleanAutoText($m['description'] ?? ''),
                    'rating'           => $rating,
                    'release_date'     => $releaseDate,
                    'seasons_volumes'  => $seasonText,
                    'cover_image_url'  => $m['coverImage']['large'] ?? null,
                    'banner_image_url' => $m['bannerImage'] ?? null,
                    'developer_author' => $creator,
                    'publisher_studio' => $studio,
                    'is_adult'         => ContentGuard::isAdult(['genre' => implode(', ', $m['genres'] ?? [])]), // full list, not the 4 kept
                    'is_trending'      => 0,
                    'is_featured'      => 1,
                    'created_by'       => 1
                ]);

                if ($inserted) {
                    $added++;
                    $pageAdded++;
                    $details[] = $title;
                } else {
                    $skipped++;
                }
            }

            if ($pageAdded === 0) {
                $emptyPages++;
                if ($emptyPages >= 8) break;
            } else {
                $emptyPages = 0;
            }

            if (empty($res['data']['Page']['pageInfo']['hasNextPage'])) break;
            $page++;
        }

        return ['service' => 'AniList', 'category' => 'Anime', 'mode' => $mode, 'added' => $added, 'skipped' => $skipped, 'items' => $details];
    }

    // -----------------------------------------------------------------------
    // MANGA SYNC (AniList GraphQL)
    // -----------------------------------------------------------------------
    public static function syncManga(int $limit = 100, string $mode = 'latest'): array {
        $targetAdded = ($limit > 0 && $limit < 9999) ? min($limit, 50) : 25;
        $maxPages = 25;

        $sortClause = ($mode === 'latest')
            ? '[TRENDING_DESC, UPDATED_AT_DESC]'
            : '[POPULARITY_DESC]';

        $query = <<<GQL
query (\$page: Int, \$perPage: Int) {
  Page(page: \$page, perPage: \$perPage) {
    pageInfo { hasNextPage }
    media(type: MANGA, isAdult: false, sort: {$sortClause}) {
      id
      title { english romaji }
      coverImage { large }
      bannerImage
      description
      averageScore
      genres
      startDate { year month day }
      chapters
      volumes
      staff(perPage: 15) { edges { role node { name { full } } } }
    }
  }
}
GQL;
        $added = 0;
        $skipped = 0;
        $details = [];
        $page = 1;
        $pageSize = 50;
        $emptyPages = 0;

        while ($added < $targetAdded && $page <= $maxPages) {
            $res = self::postGraphQL('https://graphql.anilist.co', $query, ['page' => $page, 'perPage' => $pageSize]);
            $items = $res['data']['Page']['media'] ?? [];
            if (empty($items)) break;

            $pageAdded = 0;
            foreach ($items as $m) {
                if ($added >= $targetAdded) break 2;

                $title = cleanAutoText($m['title']['english'] ?? '') ?: cleanAutoText($m['title']['romaji'] ?? '');
                if ($title === '') continue;

                $vols = $m['volumes'] ?? null;
                $chaps = $m['chapters'] ?? null;
                $volText = $vols ? "{$vols} Volumes" : ($chaps ? "{$chaps} Chapters" : null);
                $author = self::staffByRole($m['staff']['edges'] ?? [], '/^(Story|Original)/i');
                $genres = !empty($m['genres']) ? implode(', ', array_slice($m['genres'], 0, 4)) : 'Manga';
                $rating = !empty($m['averageScore']) ? round((float)$m['averageScore'] / 10, 1) : null;

                $y = $m['startDate']['year'] ?? null;
                $mo = $m['startDate']['month'] ?? 1;
                $d = $m['startDate']['day'] ?? 1;
                $releaseDate = $y ? sprintf('%04d-%02d-%02d', $y, $mo ?: 1, $d ?: 1) : null;

                $inserted = self::insertIfMissing([
                    'title'            => $title,
                    'category_id'      => self::CAT_MANGA,
                    'genre'            => $genres,
                    'summary'          => cleanAutoText($m['description'] ?? ''),
                    'rating'           => $rating,
                    'release_date'     => $releaseDate,
                    'seasons_volumes'  => $volText,
                    'cover_image_url'  => $m['coverImage']['large'] ?? null,
                    'banner_image_url' => $m['bannerImage'] ?? null,
                    'developer_author' => $author,
                    'publisher_studio' => null,
                    'is_adult'         => ContentGuard::isAdult(['genre' => implode(', ', $m['genres'] ?? [])]),
                    'is_trending'      => 0,
                    'is_featured'      => 1,
                    'created_by'       => 1
                ]);

                if ($inserted) {
                    $added++;
                    $pageAdded++;
                    $details[] = $title;
                } else {
                    $skipped++;
                }
            }

            if ($pageAdded === 0) {
                $emptyPages++;
                if ($emptyPages >= 8) break;
            } else {
                $emptyPages = 0;
            }

            if (empty($res['data']['Page']['pageInfo']['hasNextPage'])) break;
            $page++;
        }

        return ['service' => 'AniList', 'category' => 'Manga', 'mode' => $mode, 'added' => $added, 'skipped' => $skipped, 'items' => $details];
    }

    // -----------------------------------------------------------------------
    // MOVIE SYNC (TMDB)
    // -----------------------------------------------------------------------
    public static function syncMovies(int $limit = 100, string $mode = 'latest'): array {
        $key = getApiKey('TMDB');
        if ($key === '') {
            return ['service' => 'TMDB', 'category' => 'Movie', 'error' => 'API key missing', 'added' => 0, 'skipped' => 0];
        }

        $targetAdded = ($limit > 0 && $limit < 9999) ? min($limit, 50) : 25;
        $added = 0;
        $skipped = 0;
        $details = [];

        // Cycle through endpoints to guarantee fresh content
        $endpoints = ($mode === 'latest')
            ? ['movie/now_playing', 'movie/popular', 'movie/top_rated']
            : ['movie/popular', 'movie/top_rated'];

        foreach ($endpoints as $endpoint) {
            if ($added >= $targetAdded) break;
            $page = 1;
            $maxPages = 20;
            $emptyPages = 0;

            while ($added < $targetAdded && $page <= $maxPages) {
                $url = "https://api.themoviedb.org/3/{$endpoint}?api_key={$key}&language=en-US&page={$page}";
                $data = self::fetchUrlJson($url);
                $items = $data['results'] ?? [];
                if (empty($items)) break;

                $pageAdded = 0;
                foreach ($items as $m) {
                    if ($added >= $targetAdded) break 2;

                    $title = cleanAutoText($m['title'] ?? '');
                    if ($title === '') continue;

                    if (self::isKnownTitle(self::CAT_MOVIE, $title)) {
                        $skipped++;
                        continue;
                    }
                    $extras = self::tmdbMovieExtras((int)($m['id'] ?? 0));

                    $poster = !empty($m['poster_path']) ? "https://image.tmdb.org/t/p/w500" . $m['poster_path'] : null;
                    $banner = !empty($m['backdrop_path']) ? "https://image.tmdb.org/t/p/w1280" . $m['backdrop_path'] : null;
                    $releaseDate = $m['release_date'] ?? null;
                    $rating = self::rate($m['vote_average'] ?? 0, $m['vote_count'] ?? 0, 50);

                    $inserted = self::insertIfMissing([
                        'title'            => $title,
                        'category_id'      => self::CAT_MOVIE,
                        'genre'            => self::tmdbGenres($m['genre_ids'] ?? []),
                        'summary'          => cleanAutoText($m['overview'] ?? ''),
                        'rating'           => $rating,
                        'release_date'     => $releaseDate,
                        'seasons_volumes'  => $extras['runtime'],
                        'cover_image_url'  => $poster,
                        'banner_image_url' => $banner,
                        'developer_author' => $extras['director'],
                        'publisher_studio' => $extras['studio'],
                        'is_adult'         => ContentGuard::tmdbIsAdult($m),
                        'is_trending'      => 0,
                        'is_featured'      => 1,
                        'created_by'       => 1
                    ]);

                    if ($inserted) {
                        $added++;
                        $pageAdded++;
                        $details[] = $title;
                    } else {
                        $skipped++;
                    }
                }

                if ($pageAdded === 0) {
                    $emptyPages++;
                    if ($emptyPages >= 6) break;
                } else {
                    $emptyPages = 0;
                }

                $totalPages = $data['total_pages'] ?? 1;
                if ($page >= $totalPages) break;
                $page++;
            }
        }

        return ['service' => 'TMDB', 'category' => 'Movie', 'mode' => $mode, 'added' => $added, 'skipped' => $skipped, 'items' => $details];
    }

    // -----------------------------------------------------------------------
    // VIDEO GAMES SYNC (RAWG)
    // -----------------------------------------------------------------------
    public static function syncVideoGames(int $limit = 100, string $mode = 'latest'): array {
        $key = getApiKey('RAWG');
        if ($key === '') {
            return ['service' => 'RAWG', 'category' => 'Video Game', 'error' => 'API key missing', 'added' => 0, 'skipped' => 0];
        }

        $targetAdded = ($limit > 0 && $limit < 9999) ? min($limit, 50) : 25;
        $added = 0;
        $skipped = 0;
        $details = [];

        $orderings = ($mode === 'latest')
            ? ['-released', '-rating', '-added']
            : ['-rating', '-added', '-released'];

        $pageSize = 40;

        foreach ($orderings as $ordering) {
            if ($added >= $targetAdded) break;
            $page = 1;
            $maxPages = 20;
            $emptyPages = 0;

            while ($added < $targetAdded && $page <= $maxPages) {
                $url = "https://api.rawg.io/api/games?key={$key}&ordering={$ordering}&page_size={$pageSize}&page={$page}";
                $data = self::fetchUrlJson($url);
                $items = $data['results'] ?? [];
                if (empty($items)) break;

                $pageAdded = 0;
                foreach ($items as $g) {
                    if ($added >= $targetAdded) break 2;

                    $title = cleanAutoText($g['name'] ?? '');
                    if ($title === '') continue;

                    $summary = self::newRawgGameSummary($g, $title);
                    if ($summary === null) {
                        $skipped++;
                        continue;
                    }

                    $genres = !empty($g['genres']) ? implode(', ', array_column($g['genres'], 'name')) : 'Video Game';
                    $rating = self::rate($g['rating'] ?? 0, $g['ratings_count'] ?? 0, 10, 2);
                    $released = $g['released'] ?? null;

                    $inserted = self::insertIfMissing([
                        'title'            => $title,
                        'category_id'      => self::CAT_VIDEO_GAME,
                        'genre'            => $genres,
                        'summary'          => $summary,
                        'rating'           => $rating,
                        'release_date'     => $released,
                        'seasons_volumes'  => null,
                        'cover_image_url'  => $g['background_image'] ?? null,
                        'banner_image_url' => $g['background_image'] ?? null,
                        'developer_author' => null,
                        'publisher_studio' => null,
                        'is_adult'         => ContentGuard::rawgIsAdult($g),
                        'is_trending'      => 0,
                        'is_featured'      => 1,
                        'created_by'       => 1
                    ]);

                    if ($inserted) {
                        $added++;
                        $pageAdded++;
                        $details[] = $title;
                    } else {
                        $skipped++;
                    }
                }

                if ($pageAdded === 0) {
                    $emptyPages++;
                    if ($emptyPages >= 6) break;
                } else {
                    $emptyPages = 0;
                }

                if (empty($data['next'])) break;
                $page++;
            }
        }

        return ['service' => 'RAWG', 'category' => 'Video Game', 'mode' => $mode, 'added' => $added, 'skipped' => $skipped, 'items' => $details];
    }

    // -----------------------------------------------------------------------
    // NOVELS SYNC (Google Books)
    // -----------------------------------------------------------------------
    public static function syncNovels(int $limit = 100, string $mode = 'latest'): array {
        $key = getApiKey('GOOGLE_BOOKS');
        $targetAdded = ($limit > 0 && $limit < 9999) ? min($limit, 50) : 25;

        $added = 0;
        $skipped = 0;
        $details = [];

        $queries = ($mode === 'latest')
            ? ['fiction bestseller', 'fantasy bestseller', 'mystery thriller novel', 'science fiction bestseller', 'historical fiction novel']
            : ['award winning fiction', 'fantasy bestseller', 'classic novel', 'thriller novel', 'science fiction novel'];

        $pageSize = 40;
        $orderBy = ($mode === 'latest') ? 'newest' : 'relevance';

        foreach ($queries as $q) {
            if ($added >= $targetAdded) break;
            $startIndex = 0;
            $maxStartIndex = 160;
            $emptyPages = 0;

            while ($added < $targetAdded && $startIndex <= $maxStartIndex) {
                $params = [
                    'q'          => 'subject:fiction ' . $q, // fiction only: drops encyclopedias and scholarship books
                    'orderBy'    => $orderBy,
                    'startIndex' => $startIndex,
                    'maxResults' => $pageSize
                ];
                if ($key !== '') $params['key'] = $key;

                $url = 'https://www.googleapis.com/books/v1/volumes?' . http_build_query($params);
                $data = self::fetchUrlJson($url);
                $items = $data['items'] ?? [];
                if (empty($items)) break;

                $pageAdded = 0;
                foreach ($items as $b) {
                    if ($added >= $targetAdded) break 2;

                    $v = $b['volumeInfo'] ?? [];
                    $title = cleanAutoText($v['title'] ?? '');
                    if ($title === '') continue;
                    if (!preg_grep('/fiction|novel/i', $v['categories'] ?? [])) continue; // the Novel category is fiction only

                    $authors = !empty($v['authors']) ? implode(', ', $v['authors']) : null;
                    $genres = !empty($v['categories']) ? implode(', ', $v['categories']) : 'Fiction, Literature';
                    $thumb = $v['imageLinks']['thumbnail'] ?? ($v['imageLinks']['smallThumbnail'] ?? null);
                    if ($thumb) {
                        $thumb = preg_replace('#^http://#', 'https://', $thumb);
                        $thumb = str_replace('&edge=curl', '', $thumb);
                    }
                    $date = $v['publishedDate'] ?? null;

                    $inserted = self::insertIfMissing([
                        'title'            => $title,
                        'category_id'      => self::CAT_NOVEL,
                        'genre'            => $genres,
                        'summary'          => cleanAutoText($v['description'] ?? ''),
                        'rating'           => self::rate($v['averageRating'] ?? 0, $v['ratingsCount'] ?? 0, 5, 2),
                        'release_date'     => $date,
                        'seasons_volumes'  => !empty($v['pageCount']) ? "1 Volume ({$v['pageCount']} Pages)" : null,
                        'cover_image_url'  => $thumb,
                        'banner_image_url' => null,
                        'developer_author' => $authors,
                        'publisher_studio' => cleanAutoText($v['publisher'] ?? '') ?: null,
                        'is_adult'         => ContentGuard::bookIsAdult($v),
                        'is_trending'      => 0,
                        'is_featured'      => 1,
                        'created_by'       => 1
                    ]);

                    if ($inserted) {
                        $added++;
                        $pageAdded++;
                        $details[] = $title;
                    } else {
                        $skipped++;
                    }
                }

                if ($pageAdded === 0) {
                    $emptyPages++;
                    if ($emptyPages >= 4) break;
                } else {
                    $emptyPages = 0;
                }

                $startIndex += $pageSize;
                if ($startIndex >= ($data['totalItems'] ?? 0)) break;
            }
        }

        return ['service' => 'Google Books', 'category' => 'Novel', 'mode' => $mode, 'added' => $added, 'skipped' => $skipped, 'items' => $details];
    }

    // -----------------------------------------------------------------------
    // MASTER SYNC ALL
    // -----------------------------------------------------------------------
    public static function syncAll(int $limitPerCategory = 100, string $mode = 'latest'): array {
        $results = [
            'anime' => self::syncAnime($limitPerCategory, $mode),
            'manga' => self::syncManga($limitPerCategory, $mode),
            'movie' => self::syncMovies($limitPerCategory, $mode),
            'game'  => self::syncVideoGames($limitPerCategory, $mode),
            'tv'    => self::syncTvSeries($limitPerCategory, $mode),
            'novel' => self::syncNovels($limitPerCategory, $mode),
        ];

        $totalAdded = 0;
        $totalSkipped = 0;
        foreach ($results as $r) {
            $totalAdded += ($r['added'] ?? 0);
            $totalSkipped += ($r['skipped'] ?? 0);
        }

        // Re-rank "Trending Now" from what each source says is popular this week
        self::refreshTrending();

        // Record timestamp for daily sync tracking
        self::recordSync($mode, $totalAdded);

        return [
            'mode'          => $mode,
            'limit'         => $limitPerCategory,
            'total_added'   => $totalAdded,
            'total_skipped' => $totalSkipped,
            'breakdown'     => $results,
            'counts'        => self::getCategoryCounts(),
            'sync_state'    => self::getSyncState()
        ];
    }

    // -----------------------------------------------------------------------
    // TRENDING NOW
    // -----------------------------------------------------------------------
    /**
     * Marks the catalog items that are popular right now at each source.
     * is_trending holds the rank (1 = most popular, 0 = not trending).
     * Google Books has no popularity signal, so novels are never marked.
     * A category is only re-ranked when its source answered, so a failed
     * request keeps the previous ranking instead of emptying the section.
     *
     * @return int number of items marked trending
     */
    public static function refreshTrending(int $perCategory = 20): int {
        $lists = [
            self::CAT_ANIME      => self::aniListTrendingTitles('ANIME', $perCategory),
            self::CAT_MANGA      => self::aniListTrendingTitles('MANGA', $perCategory),
            self::CAT_MOVIE      => self::tmdbTrendingTitles($perCategory),
            self::CAT_VIDEO_GAME => self::rawgTrendingTitles($perCategory),
            self::CAT_TV_SERIES  => self::tmdbTvTrendingTitles($perCategory),
        ];

        $pdo  = DB::getConnection();
        // Categories without a popularity source (novels) are never trending
        $in = implode(',', array_keys($lists));
        $pdo->exec("UPDATE Content SET is_trending = 0 WHERE is_trending <> 0 AND category_id NOT IN ({$in})");

        $find = $pdo->prepare('SELECT content_id FROM Content WHERE category_id = ? AND LOWER(title) = LOWER(?) LIMIT 1');
        $mark = $pdo->prepare('UPDATE Content SET is_trending = ? WHERE content_id = ?');
        $marked = 0;

        foreach ($lists as $catId => $titles) {
            if (!$titles) continue; // source unavailable: keep the old ranking
            $pdo->beginTransaction();
            try {
                $pdo->prepare('UPDATE Content SET is_trending = 0 WHERE category_id = ?')->execute([$catId]);
                $rank = 0;
                foreach ($titles as $title) {
                    $find->execute([$catId, $title]);
                    $id = $find->fetchColumn();
                    if ($id) {
                        $mark->execute([++$rank, $id]);
                    }
                }
                $pdo->commit();
                $marked += $rank;
            } catch (Throwable $e) {
                $pdo->rollBack();
            }
        }
        return $marked;
    }

    /** AniList titles sorted by current trend, built the same way the sync builds them. */
    private static function aniListTrendingTitles(string $type, int $limit): array {
        $gql = 'query ($type: MediaType, $perPage: Int) { Page(perPage: $perPage) { media(type: $type, isAdult: false, sort: [TRENDING_DESC]) { title { english romaji } } } }';
        $res = self::postGraphQL('https://graphql.anilist.co', $gql, ['type' => $type, 'perPage' => $limit]);
        $titles = [];
        foreach ($res['data']['Page']['media'] ?? [] as $m) {
            $t = cleanAutoText($m['title']['english'] ?? '') ?: cleanAutoText($m['title']['romaji'] ?? '');
            if ($t !== '') $titles[] = $t;
        }
        return $titles;
    }

    // -----------------------------------------------------------------------
    // RATING REFRESH
    // -----------------------------------------------------------------------
    /**
     * Items imported before they had enough votes keep a NULL rating forever,
     * because the sync never re-imports an existing title. This re-checks recent
     * unrated items at their source and fills in the rating once it exists.
     * Only an exact match (same title and release year) is accepted, and existing
     * ratings are never overwritten. Novels are skipped (Google Books search is
     * too loose to match a book reliably).
     *
     * @return array<int, float> content_id => new rating
     */
    public static function refreshRecentRatings(int $max = 50): array {
        $pdo = DB::getConnection();
        $base = 'SELECT content_id, title, category_id, YEAR(release_date) AS yr FROM Content
                 WHERE rating IS NULL AND category_id IN (?, ?, ?, ?, ?)
                 AND release_date BETWEEN CURDATE() - INTERVAL 12 MONTH AND CURDATE()';
        $cats = [self::CAT_MOVIE, self::CAT_VIDEO_GAME, self::CAT_ANIME, self::CAT_MANGA, self::CAT_TV_SERIES];
        $half = max(1, intdiv($max, 2));

        // Newest releases that are at least a week old (enough time to gather votes),
        // plus a random share so every recent item gets checked over time
        $newest = $pdo->prepare("$base AND release_date <= CURDATE() - INTERVAL 7 DAY ORDER BY release_date DESC LIMIT $half");
        $newest->execute($cats);
        $rows = $newest->fetchAll();
        $random = $pdo->prepare("$base ORDER BY RAND() LIMIT $half");
        $random->execute($cats);
        foreach ($random->fetchAll() as $r) {
            if (!in_array($r['content_id'], array_column($rows, 'content_id'))) $rows[] = $r;
        }

        $update = $pdo->prepare('UPDATE Content SET rating = ? WHERE content_id = ? AND rating IS NULL');
        $updated = [];
        foreach ($rows as $row) {
            try {
                $rating = self::sourceRating($row['title'], (int)$row['category_id'], (int)$row['yr']);
            } catch (\Throwable $e) {
                continue; // a failed lookup just leaves the item for the next run
            }
            if ($rating !== null && $update->execute([$rating, $row['content_id']]) && $update->rowCount()) {
                $updated[(int)$row['content_id']] = $rating;
            }
        }
        return $updated;
    }

    /** Current rating of an exact title + year match at the item's source, or null. */
    private static function sourceRating(string $title, int $categoryId, int $year): ?float {
        $same = fn(string $t) => mb_strtolower($t) === mb_strtolower($title);

        if ($categoryId === self::CAT_TV_SERIES) {
            $key = getApiKey('TMDB');
            if ($key === '') return null;
            $res = self::fetchUrlJson('https://api.themoviedb.org/3/search/tv?' . http_build_query([
                'api_key' => $key, 'query' => $title, 'first_air_date_year' => $year, 'language' => 'en-US',
            ]));
            foreach ($res['results'] ?? [] as $t) {
                if ($same(cleanAutoText($t['name'] ?? '')) && (int)substr($t['first_air_date'] ?? '', 0, 4) === $year) {
                    return self::rate($t['vote_average'] ?? 0, $t['vote_count'] ?? 0, 50);
                }
            }
            return null;
        }

        if ($categoryId === self::CAT_MOVIE) {
            $key = getApiKey('TMDB');
            if ($key === '') return null;
            $res = self::fetchUrlJson('https://api.themoviedb.org/3/search/movie?' . http_build_query([
                'api_key' => $key, 'query' => $title, 'primary_release_year' => $year, 'language' => 'en-US',
            ]));
            foreach ($res['results'] ?? [] as $m) {
                if ($same(cleanAutoText($m['title'] ?? '')) && (int)substr($m['release_date'] ?? '', 0, 4) === $year) {
                    return self::rate($m['vote_average'] ?? 0, $m['vote_count'] ?? 0, 50);
                }
            }
            return null;
        }

        if ($categoryId === self::CAT_VIDEO_GAME) {
            $key = getApiKey('RAWG');
            if ($key === '') return null;
            $res = self::fetchUrlJson('https://api.rawg.io/api/games?' . http_build_query([
                'key' => $key, 'search' => $title, 'search_exact' => 'true', 'page_size' => 5,
            ]));
            foreach ($res['results'] ?? [] as $g) {
                if ($same(cleanAutoText($g['name'] ?? '')) && (int)substr($g['released'] ?? '', 0, 4) === $year) {
                    return self::rate($g['rating'] ?? 0, $g['ratings_count'] ?? 0, 10, 2);
                }
            }
            return null;
        }

        // Anime / manga (AniList)
        $gql = 'query ($search: String, $type: MediaType) { Page(perPage: 5) { media(search: $search, type: $type, isAdult: false) { title { english romaji } averageScore startDate { year } } } }';
        $type = $categoryId === self::CAT_ANIME ? 'ANIME' : 'MANGA';
        $res = self::postGraphQL('https://graphql.anilist.co', $gql, ['search' => $title, 'type' => $type]);
        foreach ($res['data']['Page']['media'] ?? [] as $m) {
            $t = cleanAutoText($m['title']['english'] ?? '') ?: cleanAutoText($m['title']['romaji'] ?? '');
            if ($same($t) && (int)($m['startDate']['year'] ?? 0) === $year) {
                return !empty($m['averageScore']) ? round((float)$m['averageScore'] / 10, 1) : null;
            }
        }
        return null;
    }

    /** TMDB movies trending this week. */
    private static function tmdbTrendingTitles(int $limit): array {
        $key = getApiKey('TMDB');
        if ($key === '') return [];
        $res = self::fetchUrlJson('https://api.themoviedb.org/3/trending/movie/week?api_key=' . urlencode($key) . '&language=en-US');
        $titles = array_map(fn($m) => cleanAutoText($m['title'] ?? ''), $res['results'] ?? []);
        return array_slice(array_values(array_filter($titles)), 0, $limit);
    }

    /** RAWG has no trending list: use the games released in the last year that the most players added. */
    private static function rawgTrendingTitles(int $limit): array {
        $key = getApiKey('RAWG');
        if ($key === '') return [];
        $dates = date('Y-m-d', strtotime('-12 months')) . ',' . date('Y-m-d');
        $res = self::fetchUrlJson('https://api.rawg.io/api/games?' . http_build_query([
            'key' => $key, 'ordering' => '-added', 'dates' => $dates, 'page_size' => $limit,
        ]));
        $titles = array_map(fn($g) => cleanAutoText($g['name'] ?? ''), $res['results'] ?? []);
        return array_values(array_filter($titles));
    }

    /**
     * Dynamic On-Demand Search Ingestion
     */
    public static function autoIngestForQuery(string $query, ?string $categoryName = null): int {
        $query = trim($query);
        if ($query === '' || mb_strlen($query) < 2) return 0;

        $catLower = strtolower(trim((string)$categoryName));
        $added = 0;

        if ($catLower === 'anime' || $catLower === '' || $catLower === 'all') {
            $added += self::searchAndIngestAniList($query, 'ANIME', self::CAT_ANIME);
        }
        if ($catLower === 'manga' || $catLower === '' || $catLower === 'all') {
            $added += self::searchAndIngestAniList($query, 'MANGA', self::CAT_MANGA);
        }
        if ($catLower === 'movie' || $catLower === 'movies' || $catLower === '' || $catLower === 'all') {
            $added += self::searchAndIngestTMDB($query);
        }
        if (in_array($catLower, ['tv series', 'tv', 'series', 'show', 'shows', '', 'all'], true)) {
            $added += self::searchAndIngestTmdbTv($query);
        }
        if ($catLower === 'video game' || $catLower === 'game' || $catLower === 'games' || $catLower === '' || $catLower === 'all') {
            $added += self::searchAndIngestRAWG($query);
        }
        if ($catLower === 'novel' || $catLower === 'novels' || $catLower === 'book' || $catLower === 'books' || $catLower === '' || $catLower === 'all') {
            $added += self::searchAndIngestBooks($query);
        }

        return $added;
    }

    private static function searchAndIngestAniList(string $query, string $type, int $catId): int {  // Search import: anime/manga
        $gql = <<<'GQL'
query ($search: String, $type: MediaType) {
  Page(page: 1, perPage: 4) {
    media(search: $search, type: $type, isAdult: false) {
      id
      title { english romaji }
      coverImage { large }
      bannerImage
      description
      averageScore
      genres
      startDate { year month day }
      episodes
      chapters
      volumes
      studios(isMain: true) { nodes { name } }
      staff(perPage: 15) { edges { role node { name { full } } } }
    }
  }
}
GQL;
        $data = self::postGraphQL('https://graphql.anilist.co', $gql, ['search' => $query, 'type' => $type]);
        $items = $data['data']['Page']['media'] ?? [];
        $added = 0;

        foreach ($items as $m) {
            $title = cleanAutoText($m['title']['english'] ?? '') ?: cleanAutoText($m['title']['romaji'] ?? '');
            if ($title === '') continue;

            $y = $m['startDate']['year'] ?? null;
            $releaseDate = $y ? sprintf('%04d-%02d-%02d', $y, $m['startDate']['month'] ?? 1, $m['startDate']['day'] ?? 1) : null;
            $genres = !empty($m['genres']) ? implode(', ', array_slice($m['genres'], 0, 3)) : ($type === 'ANIME' ? 'Anime' : 'Manga');
            $seasonVol = $type === 'ANIME'
                ? (!empty($m['episodes']) ? "{$m['episodes']} Episodes" : null)
                : (!empty($m['volumes']) ? "{$m['volumes']} Volumes" : (!empty($m['chapters']) ? "{$m['chapters']} Chapters" : null));

            if (self::insertIfMissing([
                'title'            => $title,
                'category_id'      => $catId,
                'genre'            => $genres,
                'summary'          => cleanAutoText($m['description'] ?? ''),
                'rating'           => !empty($m['averageScore']) ? round((float)$m['averageScore'] / 10, 1) : null,
                'release_date'     => $releaseDate,
                'seasons_volumes'  => $seasonVol,
                'cover_image_url'  => $m['coverImage']['large'] ?? null,
                'banner_image_url' => $m['bannerImage'] ?? null,
                'developer_author' => self::staffByRole($m['staff']['edges'] ?? [], $type === 'ANIME' ? '/^(Chief )?Director|^Original Creator/i' : '/^(Story|Original)/i'),
                'publisher_studio' => cleanAutoText($m['studios']['nodes'][0]['name'] ?? '') ?: null,
                'is_adult'         => ContentGuard::isAdult(['genre' => implode(', ', $m['genres'] ?? [])]),
                'is_trending'      => 0,
                'is_featured'      => 1,
                'created_by'       => 1
            ])) {
                $added++;
            }
        }
        return $added;
    }

    private static function searchAndIngestTMDB(string $query): int {  // Search import: movies
        $key = getApiKey('TMDB');
        if ($key === '') return 0;
        $url = "https://api.themoviedb.org/3/search/movie?" . http_build_query([
            'api_key' => $key, 'query' => $query, 'include_adult' => 'false', 'page' => 1
        ]);
        $data = self::fetchUrlJson($url);
        $items = $data['results'] ?? [];
        $added = 0;
        foreach (array_slice($items, 0, 3) as $m) {
            $title = cleanAutoText($m['title'] ?? '');
            if ($title === '' || self::isKnownTitle(self::CAT_MOVIE, $title)) continue;
            $extras = self::tmdbMovieExtras((int)($m['id'] ?? 0));
            $poster = !empty($m['poster_path']) ? "https://image.tmdb.org/t/p/w500" . $m['poster_path'] : null;
            if (self::insertIfMissing([
                'title'            => $title,
                'category_id'      => self::CAT_MOVIE,
                'genre'            => self::tmdbGenres($m['genre_ids'] ?? []),
                'summary'          => cleanAutoText($m['overview'] ?? ''),
                'rating'           => self::rate($m['vote_average'] ?? 0, $m['vote_count'] ?? 0, 50),
                'release_date'     => $m['release_date'] ?? null,
                'seasons_volumes'  => $extras['runtime'],
                'cover_image_url'  => $poster,
                'banner_image_url' => null,
                'developer_author' => $extras['director'],
                'publisher_studio' => $extras['studio'],
                'is_adult'         => ContentGuard::tmdbIsAdult($m),
                'is_trending'      => 0,
                'is_featured'      => 1,
                'created_by'       => 1
            ])) {
                $added++;
            }
        }
        return $added;
    }

    private static function searchAndIngestRAWG(string $query): int {  // Search import: games
        $key = getApiKey('RAWG');
        if ($key === '') return 0;
        $url = "https://api.rawg.io/api/games?" . http_build_query([
            'key' => $key, 'search' => $query, 'page_size' => 3
        ]);
        $data = self::fetchUrlJson($url);
        $items = $data['results'] ?? [];
        $added = 0;
        foreach ($items as $g) {
            $title = cleanAutoText($g['name'] ?? '');
            if ($title === '') continue;
            $summary = self::newRawgGameSummary($g, $title);
            if ($summary === null) continue;
            $genres = !empty($g['genres']) ? implode(', ', array_column($g['genres'], 'name')) : 'Video Game';
            if (self::insertIfMissing([
                'title'            => $title,
                'category_id'      => self::CAT_VIDEO_GAME,
                'genre'            => $genres,
                'summary'          => $summary,
                'rating'           => self::rate($g['rating'] ?? 0, $g['ratings_count'] ?? 0, 10, 2),
                'release_date'     => $g['released'] ?? null,
                'seasons_volumes'  => null,
                'cover_image_url'  => $g['background_image'] ?? null,
                'banner_image_url' => $g['background_image'] ?? null,
                'developer_author' => null,
                'publisher_studio' => null,
                'is_adult'         => ContentGuard::rawgIsAdult($g),
                'is_trending'      => 0,
                'is_featured'      => 1,
                'created_by'       => 1
            ])) {
                $added++;
            }
        }
        return $added;
    }

    private static function searchAndIngestBooks(string $query): int {  // Search import: novels
        $key = getApiKey('GOOGLE_BOOKS');
        $params = ['q' => $query, 'maxResults' => 3, 'printType' => 'books'];
        if ($key !== '') $params['key'] = $key;
        $url = 'https://www.googleapis.com/books/v1/volumes?' . http_build_query($params);
        $data = self::fetchUrlJson($url);
        $items = $data['items'] ?? [];
        $added = 0;
        foreach ($items as $b) {
            $v = $b['volumeInfo'] ?? [];
            $title = cleanAutoText($v['title'] ?? '');
            if ($title === '') continue;
            if (!preg_grep('/fiction|novel/i', $v['categories'] ?? [])) continue; // the Novel category is fiction only
            $thumb = $v['imageLinks']['thumbnail'] ?? ($v['imageLinks']['smallThumbnail'] ?? null);
            if ($thumb) {
                $thumb = preg_replace('#^http://#', 'https://', $thumb);
                $thumb = str_replace('&edge=curl', '', $thumb);
            }
            $date = $v['publishedDate'] ?? null;

            if (self::insertIfMissing([
                'title'            => $title,
                'category_id'      => self::CAT_NOVEL,
                'genre'            => !empty($v['categories']) ? implode(', ', $v['categories']) : 'Fiction',
                'summary'          => cleanAutoText($v['description'] ?? ''),
                'rating'           => self::rate($v['averageRating'] ?? 0, $v['ratingsCount'] ?? 0, 5, 2),
                'release_date'     => $date,
                'seasons_volumes'  => !empty($v['pageCount']) ? "1 Volume ({$v['pageCount']} Pages)" : null,
                'cover_image_url'  => $thumb,
                'banner_image_url' => null,
                'developer_author' => !empty($v['authors']) ? implode(', ', $v['authors']) : null,
                'publisher_studio' => cleanAutoText($v['publisher'] ?? '') ?: null,
                'is_adult'         => ContentGuard::bookIsAdult($v),
                'is_trending'      => 0,
                'is_featured'      => 1,
                'created_by'       => 1
            ])) {
                $added++;
            }
        }
        return $added;
    }

    // -----------------------------------------------------------------------
    // TV SERIES (TMDB)
    // -----------------------------------------------------------------------
    public static function syncTvSeries(int $limit = 100, string $mode = 'latest'): array {
        $key = getApiKey('TMDB');
        if ($key === '') {
            return ['service' => 'TMDB', 'category' => 'TV Series', 'error' => 'API key missing', 'added' => 0, 'skipped' => 0];
        }

        $targetAdded = ($limit > 0 && $limit < 9999) ? min($limit, 50) : 25;
        $added = 0;
        $skipped = 0;
        $details = [];
        $endpoints = ($mode === 'latest')
            ? ['tv/on_the_air', 'tv/popular', 'tv/top_rated']
            : ['tv/popular', 'tv/top_rated'];

        foreach ($endpoints as $endpoint) {
            $emptyPages = 0;
            for ($page = 1; $page <= 20 && $added < $targetAdded; $page++) {
                $data = self::fetchUrlJson("https://api.themoviedb.org/3/{$endpoint}?api_key={$key}&language=en-US&page={$page}");
                $items = $data['results'] ?? [];
                if (empty($items)) break;

                $pageAdded = 0;
                foreach ($items as $t) {
                    if ($added >= $targetAdded) break;
                    $row = self::tmdbTvRow($t);
                    if ($row !== null && self::insertIfMissing($row)) {
                        $added++;
                        $pageAdded++;
                        $details[] = $row['title'];
                    } else {
                        $skipped++;
                    }
                }

                $emptyPages = $pageAdded === 0 ? $emptyPages + 1 : 0;
                if ($emptyPages >= 6 || $page >= ($data['total_pages'] ?? 1)) break;
            }
            if ($added >= $targetAdded) break;
        }

        return ['service' => 'TMDB', 'category' => 'TV Series', 'mode' => $mode, 'added' => $added, 'skipped' => $skipped, 'items' => $details];
    }

    private static function searchAndIngestTmdbTv(string $query): int {  // Search import: TV series
        $key = getApiKey('TMDB');
        if ($key === '') return 0;
        $data = self::fetchUrlJson('https://api.themoviedb.org/3/search/tv?' . http_build_query([
            'api_key' => $key, 'query' => $query, 'include_adult' => 'false', 'language' => 'en-US', 'page' => 1,
        ]));
        $added = 0;
        foreach (array_slice($data['results'] ?? [], 0, 3) as $t) {
            $row = self::tmdbTvRow($t);
            if ($row !== null && self::insertIfMissing($row)) {
                $added++;
            }
        }
        return $added;
    }

    /** TMDB TV genre ids (they differ from the movie ids). */
    private const TMDB_TV_GENRES = [
        10759 => 'Action & Adventure', 16 => 'Animation', 35 => 'Comedy', 80 => 'Crime', 99 => 'Documentary',
        18 => 'Drama', 10751 => 'Family', 10762 => 'Kids', 9648 => 'Mystery', 10764 => 'Reality',
        10765 => 'Sci-Fi & Fantasy', 10766 => 'Soap', 10768 => 'War & Politics', 37 => 'Western',
    ];

    /**
     * One TMDB show as a catalog row, or null to skip it: no name, already in the
     * catalog or blocked, a daily news/talk programme, or Japanese animation
     * (that is anime, which AniList already supplies, so it would appear twice).
     */
    private static function tmdbTvRow(array $t): ?array {
        $title = cleanAutoText($t['name'] ?? '');
        $genreIds = array_map('intval', $t['genre_ids'] ?? []);
        if ($title === ''
            || array_intersect($genreIds, [10763, 10767])                                         // News, Talk
            || (in_array(16, $genreIds, true) && in_array('JP', $t['origin_country'] ?? [], true)) // anime
            || self::isKnownTitle(self::CAT_TV_SERIES, $title)) {
            return null;
        }

        $extras = self::tmdbTvExtras((int)($t['id'] ?? 0));
        $genres = array_filter(array_map(fn($id) => self::TMDB_TV_GENRES[$id] ?? null, $genreIds));

        return [
            'title'            => $title,
            'category_id'      => self::CAT_TV_SERIES,
            'genre'            => $genres ? implode(', ', $genres) : 'TV Series',
            'summary'          => cleanAutoText($t['overview'] ?? ''),
            'rating'           => self::rate($t['vote_average'] ?? 0, $t['vote_count'] ?? 0, 50),
            'release_date'     => $t['first_air_date'] ?? null,
            'seasons_volumes'  => $extras['length'],
            'cover_image_url'  => !empty($t['poster_path']) ? 'https://image.tmdb.org/t/p/w500' . $t['poster_path'] : null,
            'banner_image_url' => !empty($t['backdrop_path']) ? 'https://image.tmdb.org/t/p/w1280' . $t['backdrop_path'] : null,
            'developer_author' => $extras['creator'],
            'publisher_studio' => $extras['network'],
            'is_adult'         => ContentGuard::tmdbIsAdult($t),
            'is_trending'      => 0,
            'is_featured'      => 1,
            'created_by'       => 1,
        ];
    }

    /** Seasons/episodes, creator and network of a TMDB show; each null when unknown. */
    private static function tmdbTvExtras(int $tmdbId): array {
        $extras = ['length' => null, 'creator' => null, 'network' => null];
        $key = getApiKey('TMDB');
        if ($tmdbId <= 0 || $key === '') {
            return $extras;
        }
        $d = self::fetchUrlJson("https://api.themoviedb.org/3/tv/{$tmdbId}?" . http_build_query(['api_key' => $key, 'language' => 'en-US']));
        $seasons = (int)($d['number_of_seasons'] ?? 0);
        $episodes = (int)($d['number_of_episodes'] ?? 0);
        $parts = [];
        if ($seasons > 0)  $parts[] = $seasons . ($seasons === 1 ? ' Season' : ' Seasons');
        if ($episodes > 0) $parts[] = $episodes . ($episodes === 1 ? ' Episode' : ' Episodes');
        $extras['length'] = $parts ? implode(' · ', $parts) : null;
        $creators = array_filter(array_map(fn($c) => cleanAutoText($c['name'] ?? ''), $d['created_by'] ?? []));
        $extras['creator'] = $creators ? implode(', ', array_slice($creators, 0, 2)) : null;
        $extras['network'] = cleanAutoText($d['networks'][0]['name'] ?? ($d['production_companies'][0]['name'] ?? '')) ?: null;
        return $extras;
    }

    /** TMDB shows trending this week (same title rules as the import). */
    private static function tmdbTvTrendingTitles(int $limit): array {
        $key = getApiKey('TMDB');
        if ($key === '') return [];
        $res = self::fetchUrlJson('https://api.themoviedb.org/3/trending/tv/week?api_key=' . urlencode($key) . '&language=en-US');
        $titles = array_map(fn($t) => cleanAutoText($t['name'] ?? ''), $res['results'] ?? []);
        return array_slice(array_values(array_filter($titles)), 0, $limit);
    }

    private const TMDB_GENRES = [
        28 => 'Action', 12 => 'Adventure', 16 => 'Animation', 35 => 'Comedy', 80 => 'Crime',
        99 => 'Documentary', 18 => 'Drama', 10751 => 'Family', 14 => 'Fantasy', 36 => 'History',
        27 => 'Horror', 10402 => 'Music', 9648 => 'Mystery', 10749 => 'Romance',
        878 => 'Science Fiction', 10770 => 'TV Movie', 53 => 'Thriller', 10752 => 'War', 37 => 'Western',
    ];

    /** Real TMDB genre names for a list of genre ids, or 'Movie' when none are known. */
    private static function tmdbGenres(array $ids): string {
        $names = array_filter(array_map(fn($id) => self::TMDB_GENRES[(int)$id] ?? null, $ids));
        return $names ? implode(', ', $names) : 'Movie';
    }

    /** Rating 0-10 only when the source has a score AND at least $minVotes votes; otherwise null (never invented). */
    private static function rate($score, $votes, int $minVotes, float $scale = 1.0): ?float {
        return (!empty($score) && (int)$votes >= $minVotes) ? round((float)$score * $scale, 1) : null;
    }

    /** Name of the first AniList staff entry whose role matches $rolePattern, or null. */
    private static function staffByRole(array $edges, string $rolePattern): ?string {
        foreach ($edges as $e) {
            if (preg_match($rolePattern, (string)($e['role'] ?? ''))) {
                return cleanAutoText($e['node']['name']['full'] ?? '') ?: null;
            }
        }
        return null;
    }

    /**
     * Source date -> Y-m-d, or null when missing, invalid, before 1800 or more than 2 years ahead.
     * shortcut: a year-only or year-month date becomes the 1st; upgrade if the schema ever stores date precision.
     */
    private static function sourceDate($raw): ?string {
        if (!preg_match('/^(\d{4})(?:-(\d{2}))?(?:-(\d{2}))?/', trim((string)$raw), $p)) return null;
        $y = (int)$p[1]; $mo = (int)($p[2] ?? 1) ?: 1; $d = (int)($p[3] ?? 1) ?: 1;
        if (!checkdate($mo, $d, $y) || $y < 1800 || $y > (int)date('Y') + 2) return null;
        return sprintf('%04d-%02d-%02d', $y, $mo, $d);
    }

    /** Already in the catalog, or removed by an admin (blocked): no need to fetch or insert it. */
    private static function isKnownTitle(int $categoryId, string $title): bool {
        $pdo = DB::getConnection();
        $inCatalog = $pdo->prepare('SELECT 1 FROM Content WHERE category_id = ? AND LOWER(title) = LOWER(?) LIMIT 1');
        $inCatalog->execute([$categoryId, $title]);
        if ($inCatalog->fetchColumn()) {
            return true;
        }
        $blocked = $pdo->prepare('SELECT 1 FROM Blocked_Title WHERE category_id = ? AND title = ? LIMIT 1');
        $blocked->execute([$categoryId, $title]);
        return (bool)$blocked->fetchColumn();
    }

    /**
     * Runtime, director and main studio of a TMDB movie (TMDB's list results don't
     * include them). Every value is null when TMDB doesn't have it or the request fails.
     */
    public static function tmdbMovieExtras(int $tmdbId): array {
        $extras = ['runtime' => null, 'director' => null, 'studio' => null];
        $key = getApiKey('TMDB');
        if ($tmdbId <= 0 || $key === '') {
            return $extras;
        }
        $d = self::fetchUrlJson("https://api.themoviedb.org/3/movie/{$tmdbId}?" . http_build_query([
            'api_key' => $key, 'append_to_response' => 'credits', 'language' => 'en-US',
        ]));
        if (!empty($d['runtime'])) {
            $extras['runtime'] = self::formatRuntime((int)$d['runtime']);
        }
        foreach ($d['credits']['crew'] ?? [] as $c) {
            if (($c['job'] ?? '') === 'Director' && !empty($c['name'])) {
                $extras['director'] = cleanAutoText($c['name']) ?: null;
                break;
            }
        }
        $extras['studio'] = cleanAutoText($d['production_companies'][0]['name'] ?? '') ?: null;
        return $extras;
    }

    /** 142 -> "2h 22m", 58 -> "58m". */
    public static function formatRuntime(int $minutes): string {
        return $minutes >= 60 ? intdiv($minutes, 60) . 'h ' . ($minutes % 60) . 'm' : $minutes . 'm';
    }

    /**
     * RAWG's game lists have no description, so adult games without an age rating
     * or adult tags used to slip through. For a game that is new to the catalog,
     * fetch its full description so ContentGuard can check it.
     * Returns the description ('' if RAWG has none), or null to skip the game:
     * already in the catalog, no release date, or the description request failed.
     */
    private static function newRawgGameSummary(array $g, string $title): ?string {
        if (self::sourceDate($g['released'] ?? null) === null || empty($g['id'])) {
            return null;
        }
        if (self::isKnownTitle(self::CAT_VIDEO_GAME, $title)) {
            return null;
        }
        $detail = self::fetchUrlJson('https://api.rawg.io/api/games/' . (int)$g['id'] . '?key=' . urlencode(getApiKey('RAWG')));
        if (!isset($detail['id'])) {
            return null; // request failed: skip rather than add the game unchecked
        }
        return cleanAutoText($detail['description_raw'] ?? ($detail['description'] ?? ''));
    }

    private static function insertIfMissing(array $data): bool {  // Insert item unless adult, undated or duplicate
        // Hard gate: adult content is never inserted, whatever provider it came from
        if (ContentGuard::isAdult($data)) {
            return false;
        }

        // No usable release date from the source: skip the item rather than invent one
        $releaseDate = self::sourceDate($data['release_date'] ?? null);
        if ($releaseDate === null) {
            return false;
        }

        $pdo = DB::getConnection();

        $check = $pdo->prepare('
            SELECT content_id FROM Content 
            WHERE category_id = ? AND LOWER(title) = LOWER(?) 
            LIMIT 1
        ');
        $check->execute([$data['category_id'], $data['title']]);
        if ($check->fetchColumn()) {
            return false;
        }

        // An admin removed this title from the catalog: never bring it back
        $blocked = $pdo->prepare('SELECT 1 FROM Blocked_Title WHERE category_id = ? AND title = ? LIMIT 1');
        $blocked->execute([$data['category_id'], $data['title']]);
        if ($blocked->fetchColumn()) {
            return false;
        }

        $cover = $data['cover_image_url'] ?? null;
        if (!$cover || !filter_var($cover, FILTER_VALIDATE_URL)) {
            $cover = 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=800&q=80';
        }

        $stmt = $pdo->prepare('
            INSERT INTO Content (
                title, category_id, genre, summary, rating, release_date, 
                seasons_volumes, cover_image_url, banner_image_url, 
                developer_author, publisher_studio, is_trending, is_featured, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        return $stmt->execute([
            mb_substr($data['title'], 0, 255),
            (int)$data['category_id'],
            mb_substr($data['genre'] ?: 'Uncategorized', 0, 100),
            $data['summary'] ?: 'No summary available.',
            isset($data['rating']) ? round(max(0.0, min(10.0, (float)$data['rating'])), 1) : null,
            $releaseDate,
            $data['seasons_volumes'] ? mb_substr($data['seasons_volumes'], 0, 100) : null,
            $cover,
            $data['banner_image_url'] ? mb_substr($data['banner_image_url'], 0, 500) : null,
            $data['developer_author'] ? mb_substr($data['developer_author'], 0, 150) : null,
            $data['publisher_studio'] ? mb_substr($data['publisher_studio'], 0, 150) : null,
            !empty($data['is_trending']) ? 1 : 0,
            !empty($data['is_featured']) ? 1 : 0,
            (int)($data['created_by'] ?? 1)
        ]);
    }

    private static function postGraphQL(string $url, string $query, array $variables): array {  // POST a GraphQL query (AniList)
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode(['query' => $query, 'variables' => $variables]),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_USERAGENT      => 'MCD-Discovery-Platform/1.0',
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $body = curl_exec($ch);
        curl_close($ch);
        return is_string($body) ? (json_decode($body, true) ?: []) : [];
    }

    private static function fetchUrlJson(string $url): array {  // GET a URL and decode the JSON
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_USERAGENT      => 'MCD-Discovery-Platform/1.0',
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $body = curl_exec($ch);
        curl_close($ch);
        return is_string($body) ? (json_decode($body, true) ?: []) : [];
    }
}

function cleanAutoText($raw): string {
    $text = html_entity_decode(strip_tags((string)$raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $text));
}
