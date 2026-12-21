/**
 * MCD Personal Library Page
 * Matches Screen "Empty Library State" & Populated Collection View
 */

function LibraryPage({ onNavigate }) {
    const { user, toggleBookmark, isBookmarked } = useAuth();
    const [items, setItems] = React.useState([]);
    const [loading, setLoading] = React.useState(true);

    const loadLibrary = async () => {  // Load saved items
        if (!user) {
            setLoading(false);
            return;
        }
        setLoading(true);
        try {
            const res = await MCD_API.getLibrary();
            setItems(res.data || []);
        } catch (err) {
            console.error('Library load error', err);
        } finally {
            setLoading(false);
        }
    };

    React.useEffect(() => {
        loadLibrary();
    }, [user]);

    if (!user) {
        return (
            <div className="pt-36 pb-32 px-6 max-w-xl mx-auto text-center space-y-6 animate-fadeIn">
                <div className="w-16 h-16 rounded-full bg-surface-container flex items-center justify-center mx-auto border border-outline-variant/30 text-primary">
                    <span className="material-symbols-outlined text-3xl">lock</span>
                </div>
                <h2 className="text-3xl font-extrabold text-on-surface font-['Manrope']">Authentication Required</h2>
                <p className="text-on-surface-variant text-sm leading-relaxed">
                    Please sign in to view and curate your personal library.
                </p>
                <button
                    onClick={() => onNavigate('#/login')}
                    className="px-8 py-3 rounded-full bg-primary text-on-primary font-bold text-sm shadow-xl shadow-primary/20 hover:brightness-110 active:scale-95 transition-all"
                >
                    Sign In
                </button>
            </div>
        );
    }

    if (loading) {
        return (
            <div className="pt-32 pb-32 px-6 max-w-7xl mx-auto space-y-8 animate-fadeIn">
                <div className="h-96 bg-surface-container rounded-2xl shimmer border border-outline-variant/20"></div>
            </div>
        );
    }

    return (
        <main className="pt-28 pb-32 px-6 max-w-7xl mx-auto space-y-12 animate-fadeIn">
            {/* Header */}
            <div className="flex flex-col md:flex-row md:items-end justify-between gap-6 border-b border-outline-variant/15 pb-6">
                <div className="space-y-2">
                    <h1 className="text-3xl sm:text-4xl font-extrabold tracking-tight text-on-surface font-['Manrope']">
                        My Library
                    </h1>
                    <p className="text-on-surface-variant text-sm">
                        Your bookmarked media.
                    </p>
                </div>
            </div>

            {/* Empty Library State */}
            {items.length === 0 ? (
                <div className="text-center py-28 px-4 bg-surface-container/60 rounded-3xl border border-outline-variant/20 max-w-2xl mx-auto space-y-6 shadow-2xl backdrop-blur-md">
                    <div className="w-20 h-20 rounded-full bg-surface-bright flex items-center justify-center mx-auto border border-outline-variant/30 text-on-surface-variant/40 shadow-inner">
                        <span className="material-symbols-outlined text-4xl">bookmarks</span>
                    </div>

                    <div className="space-y-2">
                        <h2 className="text-2xl font-bold text-on-surface font-['Manrope']">
                            Your Archive is Empty
                        </h2>
                        <p className="text-on-surface-variant text-sm leading-relaxed max-w-md mx-auto">
                            You haven't saved any media to your personal collection yet. Browse the discovery catalog to bookmark movies, games, manga, and novels.
                        </p>
                    </div>

                    <div className="pt-2 flex flex-col sm:flex-row items-center justify-center gap-4">
                        <button
                            onClick={() => onNavigate('#/discover')}
                            className="w-full sm:w-auto px-8 py-3 rounded-full bg-primary text-on-primary font-bold text-sm shadow-xl shadow-primary/20 hover:brightness-110 active:scale-95 transition-all"
                        >
                            Explore Catalog
                        </button>
                        <button
                            onClick={() => onNavigate('#/suggest')}
                            className="w-full sm:w-auto px-6 py-3 rounded-full bg-surface-container-highest text-primary font-bold text-sm border border-outline-variant/30 hover:bg-surface-bright transition-all"
                        >
                            Submit Suggestion
                        </button>
                    </div>
                </div>
            ) : (
                <div className="grid grid-cols-1 md:grid-cols-3 gap-8">
                    {items.map(item => (
                        <MediaCard
                            key={item.content_id}
                            item={item}
                            onNavigate={onNavigate}
                            onToggleBookmark={async (id) => {
                                await toggleBookmark(id);
                                loadLibrary();
                            }}
                            isBookmarked={isBookmarked}
                        />
                    ))}
                </div>
            )}
        </main>
    );
}
