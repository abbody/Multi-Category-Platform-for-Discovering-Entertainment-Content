/**
 * Automated Catalog Synchronization Panel (Admin)
 * Automated Bulk Synchronization across all 5 integrated providers:
 * - AniList GraphQL (Anime & Manga)
 * - The Movie Database (TMDB Movies)
 * - RAWG Video Games Database
 * - Google Books API (Novels)
 *
 * Always runs unlimited synchronization for daily new releases.
 */

function ExternalImportPanel({ onImported }) {
    const { showToast } = useAuth();

    // Automated Catalog Synchronization state
    const [syncCounts, setSyncCounts] = React.useState([]);
    const [syncing, setSyncing] = React.useState(false);
    const [syncTarget, setSyncTarget] = React.useState('');
    const [syncMessage, setSyncMessage] = React.useState('');

    // Load category counts on mount
    const loadCounts = async () => {
        try {
            const res = await MCD_API.getCatalogSyncStatus();
            if (res.data?.counts) {
                setSyncCounts(res.data.counts);
            }
        } catch (err) {
            console.error('Failed to load sync status', err);
        }
    };

    React.useEffect(() => {
        loadCounts();
    }, []);

    // Automated Sync Handler - always unlimited daily releases
    const handleAutoSync = async (action, label) => {
        setSyncing(true);
        setSyncTarget(action);
        setSyncMessage(`Connecting to ${label}... Ingesting latest releases.`);

        try {
            const res = await MCD_API.triggerCatalogSync(action, 'unlimited', 'latest');
            const total = res.data?.total_added ?? res.data?.added ?? 0;
            const skipped = res.data?.total_skipped ?? res.data?.skipped ?? 0;
            const msg = `Successfully synced: +${total} new items added (${skipped} already present).`;
            setSyncMessage(msg);
            showToast(msg);
            await loadCounts();
            if (onImported) onImported();
        } catch (err) {
            const errMsg = err.message || 'Automated synchronization failed.';
            setSyncMessage(`Sync error: ${errMsg}`);
            showToast(errMsg, 'error');
        } finally {
            setSyncing(false);
            setSyncTarget('');
        }
    };

    return (
        <section className="bg-surface-container/70 rounded-2xl p-6 border border-outline-variant/20 backdrop-blur-md space-y-6 animate-fadeIn">
            {/* Header & Controls */}
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-outline-variant/15 pb-5">
                <div className="space-y-1">
                    <h2 className="text-xl font-bold text-on-surface font-['Manrope'] flex items-center gap-2">
                        <span className="material-symbols-outlined text-primary">sync</span>
                        Automated Catalog Synchronization
                    </h2>
                </div>

                <div>
                    {/* Master Auto-Sync Button */}
                    <button
                        id="btn-auto-sync-all"
                        onClick={() => handleAutoSync('sync_all', 'All Providers')}
                        disabled={syncing}
                        className="px-6 py-2.5 rounded-xl bg-gradient-to-r from-primary via-primary-container to-primary text-on-primary font-bold text-xs uppercase tracking-wider shadow-lg shadow-primary/25 hover:brightness-110 active:scale-95 transition-all disabled:opacity-50 flex items-center justify-center gap-2"
                    >
                        <span className="material-symbols-outlined text-base">
                            {syncing && syncTarget === 'sync_all' ? 'hourglass_top' : 'bolt'}
                        </span>
                        <span>
                            {syncing && syncTarget === 'sync_all'
                                ? 'Syncing All Categories...'
                                : '⚡ Auto-Sync All Categories'}
                        </span>
                    </button>
                </div>
            </div>

            {/* Current Catalog Live Status & Category Quick-Sync */}
            <div className="space-y-3">
                <div className="flex items-center justify-between">
                    <span className="text-xs font-bold uppercase tracking-wider text-on-surface-variant">
                        Live Catalog Coverage:
                    </span>
                    {syncMessage && (
                        <span className="text-xs text-primary font-medium animate-pulse">
                            {syncMessage}
                        </span>
                    )}
                </div>

                <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                    {[
                        { id: 'anime', label: 'Anime', provider: 'AniList', icon: 'animation', catId: 4, action: 'sync_anime' },
                        { id: 'manga', label: 'Manga', provider: 'AniList', icon: 'menu_book', catId: 5, action: 'sync_manga' },
                        { id: 'movie', label: 'Movie', provider: 'TMDB', icon: 'movie', catId: 2, action: 'sync_movies' },
                        { id: 'game', label: 'Video Game', provider: 'RAWG', icon: 'sports_esports', catId: 1, action: 'sync_games' },
                        { id: 'novel', label: 'Novel', provider: 'Google Books', icon: 'auto_stories', catId: 3, action: 'sync_novels' },
                        { id: 'tv', label: 'TV Series', provider: 'TMDB', icon: 'live_tv', catId: 6, action: 'sync_tv' },
                    ].map(c => {
                        const count = syncCounts.find(sc => Number(sc.category_id) === c.catId)?.total_items || 0;
                        const isThisSyncing = syncing && syncTarget === c.action;

                        return (
                            <div key={c.id} className="bg-surface-container rounded-xl p-3.5 border border-outline-variant/15 flex flex-col justify-between gap-3 hover:border-primary/40 transition-all">
                                <div className="flex items-center justify-between">
                                    <span className="material-symbols-outlined text-primary text-lg">{c.icon}</span>
                                    <span className="text-lg font-bold text-on-surface font-mono">{count}</span>
                                </div>
                                <div>
                                    <p className="text-xs font-bold text-on-surface">{c.label}</p>
                                    <p className="text-[10px] text-on-surface-variant">{c.provider}</p>
                                </div>
                                <button
                                    onClick={() => handleAutoSync(c.action, `${c.provider} (${c.label})`)}
                                    disabled={syncing}
                                    className="w-full py-2 rounded-lg bg-surface-container-highest text-on-surface text-xs font-semibold hover:bg-primary hover:text-on-primary transition-all disabled:opacity-40 flex items-center justify-center gap-1.5"
                                >
                                    <span className="material-symbols-outlined text-sm">
                                        {isThisSyncing ? 'hourglass_top' : 'autorenew'}
                                    </span>
                                    <span>
                                        {isThisSyncing
                                            ? 'Syncing...'
                                            : `Sync ${c.label}`}
                                    </span>
                                </button>
                            </div>
                        );
                    })}
                </div>
            </div>
        </section>
    );
}
