<?php
/**
 * Item Details & Cross-Category Recommendation Page
 * Task 3 Implementation: Displays item metadata, cross-media recommendations, and Disqus comments.
 */
require_once __DIR__ . '/config/db_connect.php';
require_once __DIR__ . '/backend/config/api_keys.php';
require_once __DIR__ . '/backend/api/ai_resolver.php';
require_once __DIR__ . '/backend/models/FranchiseCascade.php';

$pdo = DB::getConnection();

// Ensure items view exists so the query 'SELECT * FROM items' runs cleanly on MySQL/SQLite
$isMysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
try {
    $pdo->query("SELECT 1 FROM items LIMIT 1");
} catch (Exception $e) {
    if ($isMysql) {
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
    } else {
        $pdo->exec("
            CREATE VIEW IF NOT EXISTS items AS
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
    }
}

// 1. Resolve current item ID
$itemId = !empty($_GET['item_id']) ? (int)$_GET['item_id'] : (!empty($_GET['id']) ? (int)$_GET['id'] : 799);

$stmt = $pdo->prepare("SELECT * FROM items WHERE item_id = ? LIMIT 1");
$stmt->execute([$itemId]);
$item = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$item) {
    // Fallback to first available item
    $stmt = $pdo->query("SELECT * FROM items ORDER BY item_id ASC LIMIT 1");
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$item) {
        die("No items found in catalog.");
    }
    $itemId = (int)$item['item_id'];
}

// Auto-resolve franchise_key with Gemini if missing
if (empty($item['franchise_key'])) {
    $fKey = '';
    $cleanTitle = trim((string)preg_replace('/(?::\s+|\s+[\-\x{2013}\x{2014}]\s+|\s*\(.*?\)).*/u', '', $item['title']));
    $localSlug  = slugifyFranchiseKey($cleanTitle ?: $item['title']);

    if (getApiKey('GEMINI') !== '') {
        try {
            $fMap = getFranchiseMap($item['title'], $item['category']);
            $fKey = $fMap['franchise_key'] ?? $localSlug;
            franchiseLinkExisting($pdo, $fKey, $fMap['search_queries'] ?? []);
        } catch (Throwable $e) {
            $fKey = $localSlug;
            if ($fKey) franchiseLinkExisting($pdo, $fKey, []);
        }
    } else {
        $fKey = $localSlug;
        if ($fKey) franchiseLinkExisting($pdo, $fKey, []);
    }

    if (!empty($fKey)) {
        $pdo->prepare("UPDATE Content SET franchise_key = ? WHERE content_id = ?")->execute([$fKey, $itemId]);
        $item['franchise_key'] = $fKey;
    }
}

// --------------------------------------------------------------------------
// Task 3: MySQL query to fetch cross-media content
// SELECT * FROM items WHERE franchise_key = ? AND item_id != ? ORDER BY category ASC
// --------------------------------------------------------------------------
$relatedItems = [];
if (!empty($item['franchise_key'])) {
    $stmt = $pdo->prepare("SELECT * FROM items WHERE franchise_key = ? AND item_id != ? ORDER BY category ASC");
    $stmt->execute([$item['franchise_key'], $item['item_id']]);
    $relatedItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // If no related items yet, attempt linking catalog items sharing the root title
    if (empty($relatedItems)) {
        franchiseLinkExisting($pdo, (string)$item['franchise_key'], []);
        $stmt->execute([$item['franchise_key'], $item['item_id']]);
        $relatedItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($item['title']) ?> | MCD Details</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@300;400;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: "#00E676",
                        "primary-container": "#E8F5E9",
                        "on-primary": "#111111",
                        "surface-container": "#FFFFFF",
                        "surface-container-highest": "#F1F5F9",
                        "on-surface": "#111111",
                        "on-surface-variant": "#64748B",
                        "secondary-container": "#00E676",
                        "on-secondary-container": "#111111",
                    }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #F8FAFC; color: #111111; }
        h1, h2, h3, h4 { font-family: 'Manrope', sans-serif; }
    </style>
</head>
<body class="min-h-screen">
    <!-- Navbar -->
    <header class="border-b border-slate-200 bg-white/90 backdrop-blur-md sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-6 h-16 flex items-center justify-between">
            <a href="public/index.html" class="flex items-center gap-2 font-extrabold text-lg text-slate-900 tracking-tight">
                <span class="w-8 h-8 rounded-lg bg-emerald-400 flex items-center justify-center font-black text-black text-sm">M</span>
                <span>MCD Platform</span>
            </a>
            <div class="flex items-center gap-4 text-xs font-bold">
                <a href="public/index.html#/discover" class="text-slate-600 hover:text-emerald-500 transition-colors">Discover</a>
                <a href="public/index.html#/library" class="text-slate-600 hover:text-emerald-500 transition-colors">My Library</a>
            </div>
        </div>
    </header>

    <main class="pt-8 pb-32 px-6 max-w-7xl mx-auto space-y-12">
        <!-- Breadcrumb Navigation -->
        <nav class="flex items-center gap-2 text-xs text-slate-500">
            <a href="public/index.html#/" class="hover:text-emerald-600 transition-colors">Home</a>
            <span>/</span>
            <a href="public/index.html#/discover?category=<?= urlencode($item['category']) ?>" class="hover:text-emerald-600 transition-colors">
                <?= htmlspecialchars($item['category']) ?>
            </a>
            <span>/</span>
            <span class="text-slate-800 font-semibold truncate max-w-xs"><?= htmlspecialchars($item['title']) ?></span>
        </nav>

        <!-- Main Media Content Hero -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 items-start">
            <!-- Left: Poster -->
            <div class="lg:col-span-5 space-y-4">
                <div class="aspect-[3/4] w-full rounded-2xl overflow-hidden shadow-xl border border-slate-200 bg-slate-100 relative group">
                    <img src="<?= htmlspecialchars($item['poster'] ?? $item['cover_image_url']) ?>"
                         alt="<?= htmlspecialchars($item['title']) ?>"
                         class="w-full h-full object-cover">
                    <div class="absolute top-4 right-4 bg-white/95 backdrop-blur-md px-3 py-1.5 rounded-full border border-slate-200 flex items-center gap-1.5 text-amber-500 shadow-md">
                        <?php if (isset($item['rating'])): ?>
                        <span class="material-symbols-outlined text-base">star</span>
                        <span class="font-bold text-sm text-slate-900"><?= number_format((float)$item['rating'], 1) ?></span>
                        <?php else: ?>
                        <span class="font-bold text-sm text-slate-500">Not rated</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right: Metadata Info -->
            <div class="lg:col-span-7 space-y-6">
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="px-3.5 py-1 rounded-full bg-emerald-400 text-black text-xs uppercase tracking-widest font-bold">
                            <?= htmlspecialchars($item['category']) ?>
                        </span>
                        <span class="px-3.5 py-1 rounded-full bg-slate-100 text-slate-700 text-xs font-semibold border border-slate-200">
                            <?= htmlspecialchars($item['genre'] ?: 'General') ?>
                        </span>
                    </div>

                    <h1 class="text-3xl sm:text-5xl font-extrabold tracking-tight text-slate-900">
                        <?= htmlspecialchars($item['title']) ?>
                    </h1>

                    <p class="text-xs text-slate-500">
                        Released on <?= htmlspecialchars($item['release_date']) ?>
                    </p>
                </div>

                <!-- Synopsis -->
                <div class="space-y-2 bg-white rounded-2xl p-6 border border-slate-200 shadow-sm">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-emerald-600">
                        Synopsis
                    </h3>
                    <p class="text-slate-700 text-sm sm:text-base leading-relaxed whitespace-pre-line">
                        <?= htmlspecialchars($item['summary'] ?: 'No synopsis available.') ?>
                    </p>
                </div>

                <!-- Metadata Grid Specs -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-sm space-y-1">
                        <span class="text-[11px] uppercase tracking-wider text-emerald-600 font-bold">Season / Volume</span>
                        <p class="font-bold text-sm text-slate-900 truncate"><?= htmlspecialchars($item['seasons_volumes'] ?: '1 Season') ?></p>
                    </div>
                    <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-sm space-y-1">
                        <span class="text-[11px] uppercase tracking-wider text-emerald-600 font-bold">Author / Studio</span>
                        <p class="font-bold text-sm text-slate-900 truncate"><?= htmlspecialchars($item['developer_author'] ?: 'Production Studio') ?></p>
                    </div>
                    <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-sm space-y-1">
                        <span class="text-[11px] uppercase tracking-wider text-emerald-600 font-bold">Publisher</span>
                        <p class="font-bold text-sm text-slate-900 truncate"><?= htmlspecialchars($item['publisher_studio'] ?: 'Publisher') ?></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- ================================================================== -->
        <!-- Task 3: "Related Media in Other Categories" Section                -->
        <!-- Horizontal Carousel with Left/Right Navigation Arrows               -->
        <!-- ================================================================== -->
        <section id="related-media" class="space-y-4 pt-10 border-t border-slate-200">
            <!-- Header with Title & Navigation Controls -->
            <div class="flex items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <div class="h-7 w-1.5 bg-emerald-500 rounded-full"></div>
                    <h2 class="text-2xl font-bold text-slate-900 tracking-tight">
                        Related Media in Other Categories
                    </h2>
                </div>

                <?php if (!empty($relatedItems)): ?>
                    <!-- Carousel Navigation Arrows -->
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            id="carousel-prev-btn"
                            onclick="scrollRelatedCarousel('left')"
                            aria-label="Previous related media"
                            class="w-9 h-9 rounded-full bg-white border border-slate-200 text-slate-700 hover:bg-emerald-400 hover:text-black hover:border-emerald-400 flex items-center justify-center transition-all shadow-sm active:scale-90"
                        >
                            <span class="material-symbols-outlined text-xl">chevron_left</span>
                        </button>
                        <button
                            type="button"
                            id="carousel-next-btn"
                            onclick="scrollRelatedCarousel('right')"
                            aria-label="Next related media"
                            class="w-9 h-9 rounded-full bg-white border border-slate-200 text-slate-700 hover:bg-emerald-400 hover:text-black hover:border-emerald-400 flex items-center justify-center transition-all shadow-sm active:scale-90"
                        >
                            <span class="material-symbols-outlined text-xl">chevron_right</span>
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($relatedItems)): ?>
                <!-- Horizontal Carousel Track -->
                <div class="relative">
                    <div
                        id="carousel-track"
                        class="flex gap-5 overflow-x-auto scroll-smooth py-3 px-1 snap-x snap-mandatory focus:outline-none"
                        style="scrollbar-width: none; -ms-overflow-style: none;"
                    >
                        <?php foreach ($relatedItems as $rel): ?>
                            <div class="group flex-none w-44 sm:w-52 snap-start bg-white rounded-xl overflow-hidden border border-slate-200 hover:border-emerald-400 hover:shadow-xl transition-all cursor-pointer hover:-translate-y-1">
                                <a href="item_details.php?item_id=<?= (int)$rel['item_id'] ?>" class="block">
                                    <div class="aspect-[2/3] w-full overflow-hidden bg-slate-100 relative">
                                        <img src="<?= htmlspecialchars($rel['poster'] ?? $rel['cover_image_url']) ?>"
                                             alt="<?= htmlspecialchars($rel['title']) ?>"
                                             loading="lazy"
                                             class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                                        <span class="absolute top-2.5 left-2.5 text-[10px] px-2.5 py-0.5 rounded-full bg-emerald-400 text-black font-extrabold uppercase tracking-wider shadow-md">
                                            <?= htmlspecialchars($rel['category']) ?>
                                        </span>
                                    </div>
                                    <div class="p-3.5 space-y-1">
                                        <h3 class="font-bold text-sm text-slate-800 group-hover:text-emerald-600 transition-colors line-clamp-2 leading-tight" title="<?= htmlspecialchars($rel['title']) ?>">
                                            <?= htmlspecialchars($rel['title']) ?>
                                        </h3>
                                        <p class="text-xs text-slate-500 truncate"><?= htmlspecialchars($rel['genre'] ?: $rel['category']) ?></p>
                                    </div>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <script>
                    function scrollRelatedCarousel(direction) {
                        const track = document.getElementById('carousel-track');
                        if (!track) return;
                        const cardWidth = track.firstElementChild ? track.firstElementChild.offsetWidth + 20 : 220;
                        const scrollDistance = cardWidth * 3; // Scroll 3 cards at a time
                        track.scrollBy({
                            left: direction === 'left' ? -scrollDistance : scrollDistance,
                            behavior: 'smooth'
                        });
                    }

                    // Update arrow disabled states based on scroll position
                    (function() {
                        const track = document.getElementById('carousel-track');
                        const prevBtn = document.getElementById('carousel-prev-btn');
                        const nextBtn = document.getElementById('carousel-next-btn');
                        if (!track || !prevBtn || !nextBtn) return;

                        function updateArrows() {
                            const isAtStart = track.scrollLeft <= 5;
                            const isAtEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 5;
                            prevBtn.style.opacity = isAtStart ? '0.35' : '1';
                            prevBtn.style.pointerEvents = isAtStart ? 'none' : 'auto';
                            nextBtn.style.opacity = isAtEnd ? '0.35' : '1';
                            nextBtn.style.pointerEvents = isAtEnd ? 'none' : 'auto';
                        }
                        track.addEventListener('scroll', updateArrows, { passive: true });
                        window.addEventListener('resize', updateArrows);
                        updateArrows();
                    })();
                </script>
            <?php else: ?>
                <div class="p-8 rounded-xl bg-slate-100 text-center text-slate-500 text-sm border border-slate-200">
                    No cross-media adaptations linked for this franchise yet.
                </div>
            <?php endif; ?>
        </section>

        <!-- ================================================================== -->
        <!-- Disqus Discussion Thread (Directly below Related Media section)   -->
        <!-- ================================================================== -->
        <section id="disqus-section" class="space-y-6 pt-10 border-t border-slate-200">
            <div class="space-y-1">
                <div class="flex items-center gap-3">
                    <div class="h-7 w-1.5 bg-emerald-500 rounded-full"></div>
                    <h2 class="text-2xl font-bold text-slate-900">
                        Community Discussions
                    </h2>
                </div>
                <p class="text-xs text-slate-500">
                    Community thread for <strong class="text-slate-800"><?= htmlspecialchars($item['title']) ?></strong> powered by Disqus Embed API v2.
                </p>
            </div>

            <div class="bg-white rounded-2xl p-6 sm:p-8 border border-slate-200 shadow-sm min-h-[200px]">
                <div id="disqus_thread"></div>
                <script>
                    var disqus_config = function () {
                        this.page.url = window.location.href;
                        this.page.identifier = 'mcd_content_<?= (int)$item['item_id'] ?>';
                        this.page.title = 'MCD: <?= addslashes($item['title']) ?>';
                    };
                    (function() {
                        var d = document, s = d.createElement('script');
                        s.src = 'https://mcd-2.disqus.com/embed.js';
                        s.setAttribute('data-timestamp', +new Date());
                        (d.head || d.body).appendChild(s);
                    })();
                </script>
                <noscript>
                    Please enable JavaScript to view the <a href="https://disqus.com/?ref_noscript" class="text-emerald-600 hover:underline">comments powered by Disqus.</a>
                </noscript>
            </div>
        </section>
    </main>
</body>
</html>

