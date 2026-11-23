<?php
/**
 * ContentGuard: the single place that decides whether an item is adult content.
 * Every code path that writes to the Content/Suggestion tables (catalog sync, search
 * ingestion, franchise cascade, admin import/create/update, user suggestions) calls it,
 * so adult material cannot enter the catalog by any route.
 *
 * Checks, in order:
 *  1. an explicit provider flag ($item['is_adult']), set from AniList/TMDB/RAWG/Google Books/Jikan data
 *  2. blocked genre/tag tokens (e.g. "Hentai", "Erotica", "Ecchi")
 *  3. explicit words in the title
 *  4. explicit words/phrases in the summary
 */
class AdultContentException extends RuntimeException {}

class ContentGuard {
    const MESSAGE = 'Adult content is not allowed on this platform.';

    /** Ecchi is sexualised fan-service content. Set to false to allow it again. */
    const BLOCK_ECCHI = true;

    /** Genre/tag tokens (exact match after splitting on , / ; |). "Young Adult Fiction" is NOT a match. */
    private const BLOCKED_GENRES = [
        'hentai', 'erotica', 'erotic', 'erotic fiction', 'adult', 'adult fiction', 'adults only',
        'pornography', 'pornographic', 'porn', 'nudity', 'sexual content', 'xxx', 'smut', 'eroge',
    ];

    /** Whole-word regex fragments checked against the title. */
    private const TITLE_TERMS = [
        'hentai', 'porn\w*', 'erotic\w*', 'eroge', 'nsfw', 'xxx', 'sex', 'sexy', 'sexual', 'sexually',
        'fuck\w*', 'milf', 'incest', 'orgy', 'bdsm', 'fetish', 'nude', 'nudes', 'onani\w*', 'masturbat\w*',
    ];

    /** Whole-word regex fragments / phrases checked against the summary. */
    private const SUMMARY_TERMS = [
        'hentai', 'porn\w*', 'erotic\w*', 'eroge', 'nsfw', 'sexually explicit', 'explicit sex\w*',
        'x-rated', 'r-?18', 'adults? only', 'adult films?', 'adult videos?', 'incest', 'orgy', 'bdsm', 'milf',
        'onani\w*', 'masturbat\w*',
    ];

    /** Returns why the item is blocked, or null if it is allowed. */
    public static function reason(array $item): ?string {
        if (!empty($item['is_adult'])) {
            return 'flagged adult by the data provider';
        }

        $text = static fn($v): string => is_scalar($v) ? (string)$v : '';
        $genre = $text($item['genre'] ?? '');
        foreach (preg_split('/[,\/;|]+/u', mb_strtolower($genre, 'UTF-8')) as $token) {
            $token = trim($token);
            if ($token === '') continue;
            if (in_array($token, self::BLOCKED_GENRES, true) || (self::BLOCK_ECCHI && $token === 'ecchi')) {
                return "blocked genre \"{$token}\"";
            }
        }

        if (self::matches(self::TITLE_TERMS, $text($item['title'] ?? ''))) {
            return 'explicit word in title';
        }
        if (self::matches(self::SUMMARY_TERMS, $text($item['summary'] ?? ''))) {
            return 'explicit wording in summary';
        }
        return null;
    }

    public static function isAdult(array $item): bool {
        return self::reason($item) !== null;
    }

    /** Throws AdultContentException when the item is adult content. */
    public static function assertAllowed(array $item): void {
        if (self::isAdult($item)) {
            throw new AdultContentException(self::MESSAGE);
        }
    }

    // ---- Provider flag helpers (return true when the PROVIDER itself marks the item adult) ----

    /** TMDB: results carry a boolean "adult". */
    public static function tmdbIsAdult(array $m): bool {
        return !empty($m['adult']);
    }

    /** RAWG: ESRB "Adults Only", or sexual-content tags. */
    public static function rawgIsAdult(array $g): bool {
        $esrb = strtolower((string)($g['esrb_rating']['slug'] ?? ''));
        if ($esrb === 'adults-only') return true;
        foreach ($g['tags'] ?? [] as $t) {
            $name = strtolower((string)($t['name'] ?? ''));
            if (in_array($name, ['sexual content', 'nudity', 'hentai', 'eroge', 'nsfw', 'erotic', 'porn', 'adult'], true)) {
                return true;
            }
        }
        return false;
    }

    /** Google Books: volumeInfo.maturityRating is "MATURE" for adult material. */
    public static function bookIsAdult(array $volumeInfo): bool {
        return strtoupper((string)($volumeInfo['maturityRating'] ?? '')) === 'MATURE';
    }

    /** Jikan/MAL: rating "Rx - Hentai" / "R+ - Mild Nudity", or a blocked genre/theme anywhere in the FULL list. */
    public static function jikanIsAdult(array $a): bool {
        $rating = (string)($a['rating'] ?? '');
        if (stripos($rating, 'Rx') === 0 || stripos($rating, 'R+') === 0) return true;
        $tags = array_merge($a['genres'] ?? [], $a['themes'] ?? [], $a['explicit_genres'] ?? []);
        return self::isAdult(['genre' => implode(', ', array_column($tags, 'name'))]);
    }

    private static function matches(array $terms, string $text): bool {
        if ($text === '') return false;
        // !== 0 so a pattern error (e.g. invalid UTF-8 returns false) blocks instead of allowing
        return preg_match('/(?<![\p{L}\p{N}])(?:' . implode('|', $terms) . ')(?![\p{L}\p{N}])/iu', $text) !== 0;
    }
}
