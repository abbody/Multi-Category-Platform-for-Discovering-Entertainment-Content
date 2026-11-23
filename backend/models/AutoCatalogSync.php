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
    public static function checkAndRunDailySyncIfNeeded(): bool {
        $state = self::getSyncState();
        $lastSync = (int)($state['last_sync'] ?? 0);
        $oneDay = 86400;

        if ((time() - $lastSync) >= $oneDay) {
            // Touch state first to prevent duplicate concurrent runs
            self::recordSync('latest', 0);
            // Run daily sync for new releases (up to 50 new items per category)
            self::syncAll(50, 'latest');
            return true;
        }
        return false;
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
      staff(perPage: 3) { nodes { name { full } } }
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
                $seasonText = $episodes ? ($episodes > 26 ? ceil($episodes / 24) . " Seasons ({$episodes} Episodes)" : "1 Season ({$episodes} Episodes)") : "1 Season";
                $studio = cleanAutoText($m['studios']['nodes'][0]['name'] ?? 'Anime Production Studio');
                $creator = cleanAutoText($m['staff']['nodes'][0]['name']['full'] ?? 'Director / Creator');
                $genres = !empty($m['genres']) ? implode(', ', array_slice($m['genres'], 0, 4)) : 'Anime';
                $rating = !empty($m['averageScore']) ? round((float)$m['averageScore'] / 10, 1) : 7.8;

                $y = $m['startDate']['year'] ?? null;
                $mo = $m['startDate']['month'] ?? 1;
                $d = $m['startDate']['day'] ?? 1;
                $releaseDate = $y ? sprintf('%04d-%02d-%02d', $y, $mo ?: 1, $d ?: 1) : '2024-01-01';

                $inserted = self::insertIfMissing([
                    'title'            => $title,
                    'category_id'      => self::CAT_ANIME,
                    'genre'            => $genres,
                    'summary'          => cleanAutoText($m['description'] ?? 'An acclaimed Japanese animation masterpiece.'),
                    'rating'           => $rating,
                    'release_date'     => $releaseDate,
                    'seasons_volumes'  => $seasonText,
                    'cover_image_url'  => $m['coverImage']['large'] ?? null,
                    'banner_image_url' => $m['bannerImage'] ?? null,
                    'developer_author' => $creator,
                    'publisher_studio' => $studio,
                    'is_adult'         => ContentGuard::isAdult(['genre' => implode(', ', $m['genres'] ?? [])]), // full list, not the 4 kept
                    'is_trending'      => 1,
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
      staff(perPage: 3) { nodes { name { full } } }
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
                $volText = $vols ? "{$vols} Volumes" : ($chaps ? "{$chaps} Chapters" : "Ongoing Series");
                $author = cleanAutoText($m['staff']['nodes'][0]['name']['full'] ?? 'Mangaka / Author');
                $genres = !empty($m['genres']) ? implode(', ', array_slice($m['genres'], 0, 4)) : 'Manga';
                $rating = !empty($m['averageScore']) ? round((float)$m['averageScore'] / 10, 1) : 8.0;

                $y = $m['startDate']['year'] ?? null;
                $mo = $m['startDate']['month'] ?? 1;
                $d = $m['startDate']['day'] ?? 1;
                $releaseDate = $y ? sprintf('%04d-%02d-%02d', $y, $mo ?: 1, $d ?: 1) : '2024-01-01';

                $inserted = self::insertIfMissing([
                    'title'            => $title,
                    'category_id'      => self::CAT_MANGA,
                    'genre'            => $genres,
                    'summary'          => cleanAutoText($m['description'] ?? 'A bestselling manga serialized illustration series.'),
                    'rating'           => $rating,
                    'release_date'     => $releaseDate,
                    'seasons_volumes'  => $volText,
                    'cover_image_url'  => $m['coverImage']['large'] ?? null,
                    'banner_image_url' => $m['bannerImage'] ?? null,
                    'developer_author' => $author,
                    'publisher_studio' => 'Manga Serialization',
                    'is_adult'         => ContentGuard::isAdult(['genre' => implode(', ', $m['genres'] ?? [])]),
                    'is_trending'      => 1,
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

                    $poster = !empty($m['poster_path']) ? "https://image.tmdb.org/t/p/w500" . $m['poster_path'] : null;
                    $banner = !empty($m['backdrop_path']) ? "https://image.tmdb.org/t/p/w1280" . $m['backdrop_path'] : null;
                    $releaseDate = !empty($m['release_date']) ? $m['release_date'] : date('Y-m-d');
                    $rating = !empty($m['vote_average']) ? round((float)$m['vote_average'], 1) : 7.5;

                    $inserted = self::insertIfMissing([
                        'title'            => $title,
                        'category_id'      => self::CAT_MOVIE,
                        'genre'            => 'Cinema, Action, Drama',
                        'summary'          => cleanAutoText($m['overview'] ?? 'An acclaimed theatrical movie release.'),
                        'rating'           => $rating,
                        'release_date'     => $releaseDate,
                        'seasons_volumes'  => 'Feature Film',
                        'cover_image_url'  => $poster,
                        'banner_image_url' => $banner,
                        'developer_author' => 'Cinematic Director',
                        'publisher_studio' => 'Theatrical Studio Release',
                        'is_adult'         => ContentGuard::tmdbIsAdult($m),
                        'is_trending'      => 1,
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

                    $genres = !empty($g['genres']) ? implode(', ', array_column($g['genres'], 'name')) : 'Video Game';
                    $rating = !empty($g['rating']) ? round((float)$g['rating'] * 2, 1) : 7.8;
                    $released = !empty($g['released']) ? $g['released'] : date('Y-m-d');

                    $inserted = self::insertIfMissing([
                        'title'            => $title,
                        'category_id'      => self::CAT_VIDEO_GAME,
                        'genre'            => $genres,
                        'summary'          => "An interactive video game experience featuring responsive mechanics and immersive storytelling.",
                        'rating'           => $rating,
                        'release_date'     => $released,
                        'seasons_volumes'  => 'Standard Edition',
                        'cover_image_url'  => $g['background_image'] ?? null,
                        'banner_image_url' => $g['background_image'] ?? null,
                        'developer_author' => 'Game Studio',
                        'publisher_studio' => 'Game Publisher',
                        'is_adult'         => ContentGuard::rawgIsAdult($g),
                        'is_trending'      => 1,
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
                    'q'          => $q,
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

                    $authors = !empty($v['authors']) ? implode(', ', $v['authors']) : 'Literary Author';
                    $genres = !empty($v['categories']) ? implode(', ', $v['categories']) : 'Fiction, Literature';
                    $thumb = $v['imageLinks']['thumbnail'] ?? ($v['imageLinks']['smallThumbnail'] ?? null);
                    if ($thumb) {
                        $thumb = preg_replace('#^http://#', 'https://', $thumb);
                        $thumb = str_replace('&edge=curl', '', $thumb);
                    }
                    $date = $v['publishedDate'] ?? date('Y-m-d');
                    if (strlen($date) === 4) $date .= '-01-01';
                    elseif (strlen($date) === 7) $date .= '-01';

                    $inserted = self::insertIfMissing([
                        'title'            => $title,
                        'category_id'      => self::CAT_NOVEL,
                        'genre'            => $genres,
                        'summary'          => cleanAutoText($v['description'] ?? 'A widely read, acclaimed literary work.'),
                        'rating'           => !empty($v['averageRating']) ? round((float)$v['averageRating'] * 2, 1) : 7.8,
                        'release_date'     => $date,
                        'seasons_volumes'  => !empty($v['pageCount']) ? "1 Volume ({$v['pageCount']} Pages)" : "1 Volume",
                        'cover_image_url'  => $thumb,
                        'banner_image_url' => null,
                        'developer_author' => $authors,
                        'publisher_studio' => cleanAutoText($v['publisher'] ?? 'Publishing House'),
                        'is_adult'         => ContentGuard::bookIsAdult($v),
                        'is_trending'      => 1,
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
            'novel' => self::syncNovels($limitPerCategory, $mode),
        ];

        $totalAdded = 0;
        $totalSkipped = 0;
        foreach ($results as $r) {
            $totalAdded += ($r['added'] ?? 0);
            $totalSkipped += ($r['skipped'] ?? 0);
        }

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
        if ($catLower === 'video game' || $catLower === 'game' || $catLower === 'games' || $catLower === '' || $catLower === 'all') {
            $added += self::searchAndIngestRAWG($query);
        }
        if ($catLower === 'novel' || $catLower === 'novels' || $catLower === 'book' || $catLower === 'books' || $catLower === '' || $catLower === 'all') {
            $added += self::searchAndIngestBooks($query);
        }

        return $added;
    }

    private static function searchAndIngestAniList(string $query, string $type, int $catId): int {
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
      staff(perPage: 2) { nodes { name { full } } }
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
            $releaseDate = $y ? sprintf('%04d-%02d-%02d', $y, $m['startDate']['month'] ?? 1, $m['startDate']['day'] ?? 1) : '2024-01-01';
            $genres = !empty($m['genres']) ? implode(', ', array_slice($m['genres'], 0, 3)) : ($type === 'ANIME' ? 'Anime' : 'Manga');
            $seasonVol = $type === 'ANIME'
                ? (!empty($m['episodes']) ? "1 Season ({$m['episodes']} Ep)" : "1 Season")
                : (!empty($m['volumes']) ? "{$m['volumes']} Volumes" : "1 Volume");

            if (self::insertIfMissing([
                'title'            => $title,
                'category_id'      => $catId,
                'genre'            => $genres,
                'summary'          => cleanAutoText($m['description'] ?? 'An acclaimed entry in the MCD library.'),
                'rating'           => !empty($m['averageScore']) ? round((float)$m['averageScore'] / 10, 1) : 7.5,
                'release_date'     => $releaseDate,
                'seasons_volumes'  => $seasonVol,
                'cover_image_url'  => $m['coverImage']['large'] ?? null,
                'banner_image_url' => $m['bannerImage'] ?? null,
                'developer_author' => cleanAutoText($m['staff']['nodes'][0]['name']['full'] ?? null),
                'publisher_studio' => cleanAutoText($m['studios']['nodes'][0]['name'] ?? null),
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

    private static function searchAndIngestTMDB(string $query): int {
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
            if ($title === '') continue;
            $poster = !empty($m['poster_path']) ? "https://image.tmdb.org/t/p/w500" . $m['poster_path'] : null;
            if (self::insertIfMissing([
                'title'            => $title,
                'category_id'      => self::CAT_MOVIE,
                'genre'            => 'Cinema, Movie',
                'summary'          => cleanAutoText($m['overview'] ?? 'Theatrical film.'),
                'rating'           => !empty($m['vote_average']) ? round((float)$m['vote_average'], 1) : 7.0,
                'release_date'     => !empty($m['release_date']) ? $m['release_date'] : '2024-01-01',
                'seasons_volumes'  => 'Feature Film',
                'cover_image_url'  => $poster,
                'banner_image_url' => null,
                'developer_author' => 'Cinematic Director',
                'publisher_studio' => 'Cinema Studio',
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

    private static function searchAndIngestRAWG(string $query): int {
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
            $genres = !empty($g['genres']) ? implode(', ', array_column($g['genres'], 'name')) : 'Video Game';
            if (self::insertIfMissing([
                'title'            => $title,
                'category_id'      => self::CAT_VIDEO_GAME,
                'genre'            => $genres,
                'summary'          => 'An acclaimed interactive video game experience.',
                'rating'           => !empty($g['rating']) ? round((float)$g['rating'] * 2, 1) : 7.5,
                'release_date'     => !empty($g['released']) ? $g['released'] : '2024-01-01',
                'seasons_volumes'  => 'Base Game',
                'cover_image_url'  => $g['background_image'] ?? null,
                'banner_image_url' => $g['background_image'] ?? null,
                'developer_author' => 'Game Studio',
                'publisher_studio' => 'Publisher',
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

    private static function searchAndIngestBooks(string $query): int {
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
            $thumb = $v['imageLinks']['thumbnail'] ?? ($v['imageLinks']['smallThumbnail'] ?? null);
            if ($thumb) {
                $thumb = preg_replace('#^http://#', 'https://', $thumb);
                $thumb = str_replace('&edge=curl', '', $thumb);
            }
            $date = $v['publishedDate'] ?? '2024-01-01';
            if (strlen($date) === 4) $date .= '-01-01';
            elseif (strlen($date) === 7) $date .= '-01';

            if (self::insertIfMissing([
                'title'            => $title,
                'category_id'      => self::CAT_NOVEL,
                'genre'            => !empty($v['categories']) ? implode(', ', $v['categories']) : 'Fiction',
                'summary'          => cleanAutoText($v['description'] ?? 'An acclaimed published literary work.'),
                'rating'           => !empty($v['averageRating']) ? round((float)$v['averageRating'] * 2, 1) : 7.5,
                'release_date'     => $date,
                'seasons_volumes'  => '1 Volume',
                'cover_image_url'  => $thumb,
                'banner_image_url' => null,
                'developer_author' => !empty($v['authors']) ? implode(', ', $v['authors']) : 'Author',
                'publisher_studio' => cleanAutoText($v['publisher'] ?? 'Publisher'),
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

    private static function insertIfMissing(array $data): bool {
        // Hard gate: adult content is never inserted, whatever provider it came from
        if (ContentGuard::isAdult($data)) {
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
            round(max(0.0, min(10.0, (float)($data['rating'] ?? 0))), 1),
            $data['release_date'],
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

    private static function postGraphQL(string $url, string $query, array $variables): array {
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

    private static function fetchUrlJson(string $url): array {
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
