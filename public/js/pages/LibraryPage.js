/**
 * Obsidian Library Collection Page
 * Matches Stitch Screen "Empty Library State" & Populated Collection View
 */

function LibraryPage({ onNavigate }) {
    const { user, toggleBookmark, isBookmarked } = useAuth();
    const [items, setItems] = React.useState([]);
    const [selectedCategory, setSelectedCategory] = React.useState('All');
    const [loading, setLoading] = React.useState(true);

    const loadLibrary = async () => {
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
                    Please sign in to view and curate your personal Obsidian Library archive.
                </p>
                <button
                    onClick={() => onNavigate('#/login')}
                    className="px-8 py-3 rounded-full bg-primary text-on-primary font-bold text-sm shadow-xl shadow-primary/20 hover:brightness-110 active:scale-95 transition-all"
                >
                    Sign In to Obsidian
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

    const categories = ['All', ...Array.from(new Set(items.map(i => i.category_name)))];
    const filteredItems = selectedCategory === 'All' 
        ? items 
        : items.filter(i => i.category_name === selectedCategory);

    return (
        <main className="pt-28 pb-32 px-6 max-w-7xl mx-auto space-y-12 animate-fadeIn">
            {/* Header */}
            <div className="flex flex-col md:flex-row md:items-end justify-between gap-6 border-b border-outline-variant/15 pb-6">
                <div className="space-y-2">
                    <span className="text-xs uppercase tracking-widest text-primary font-bold">Personal Archive</span>
                    <h1 className="text-3xl sm:text-4xl font-extrabold tracking-tight text-on-surface font-['Manrope']">
                        My Obsidian Library
                    </h1>
                    <p className="text-on-surface-variant text-sm">
                        Your bookmarked media across all entertainment categories.
                    </p>
                </div>

                {items.length > 0 && (
                    <div className="flex flex-wrap gap-2">
                        {categories.map(cat => (
                            <button
                                key={cat}
                                onClick={() => setSelectedCategory(cat)}
                                className={`px-4 py-1.5 rounded-full text-xs font-bold uppercase tracking-wider transition-all ${
                                    selectedCategory === cat
                                        ? 'bg-primary text-on-primary shadow-md'
                                        : 'bg-surface-container text-on-surface-variant hover:text-on-surface'
                                }`}
                            >
                                {cat}
                            </button>
                        ))}
                    </div>
                )}
            </div>

            {/* Empty Library State matching Stitch Screen 902f3e4fafed47bab7760cd3e6f0df0d */}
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
                            You haven't saved any media to your personal Obsidian collection yet. Browse the discovery catalog to bookmark movies, games, manga, and novels.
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
            ) : filteredItems.length === 0 ? (
                <div className="text-center py-20 bg-surface-container rounded-2xl border border-outline-variant/20 space-y-3">
                    <p className="text-sm text-on-surface-variant">No saved items in category "{selectedCategory}".</p>
                    <button onClick={() => setSelectedCategory('All')} className="text-xs text-primary font-bold hover:underline">
                        View All Categories
                    </button>
                </div>
            ) : (
                <div className="grid grid-cols-1 md:grid-cols-3 gap-8">
                    {filteredItems.map(item => (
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
