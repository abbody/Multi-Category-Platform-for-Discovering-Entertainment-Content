/**
 * MCDCE Home Page
 * Matches Screen "Updated Home Page with User Suggestions"
 */

function HomePage({ onNavigate }) {
    const { user, toggleBookmark, isBookmarked, libraryCount } = useAuth();
    const [trendingItems, setTrendingItems] = React.useState([]);
    const [recommendedItems, setRecommendedItems] = React.useState([]);
    const [userSuggestions, setUserSuggestions] = React.useState([]);
    const [loading, setLoading] = React.useState(true);
    const [recRefreshing, setRecRefreshing] = React.useState(false);
    const [comments, setComments] = React.useState([
        {
            id: 1,
            author: 'Alistair Vance',
            role: 'Lead Archivist',
            time: '2 hours ago',
            avatar: 'https://images.unsplash.com/photo-1535713875002-d1d0cf377fde?auto=format&fit=crop&w=120&q=80',
            text: 'The tonal layering in Elden Ring’s world-building continues to inspire cross-media adaptation standards. Highly recommend exploring Berserk alongside it.'
        },
        {
            id: 2,
            author: 'Lyra Shadowood',
            role: 'Curator',
            time: '5 hours ago',
            avatar: 'https://images.unsplash.com/photo-1494790108377-be9c29b29330?auto=format&fit=crop&w=120&q=80',
            text: 'Lord of Mysteries volume 1 translation notes have been indexed. The Victorian steampunk atmosphere is unmatched in serialized web fiction.'
        }
    ]);
    const [newComment, setNewComment] = React.useState('');

    const loadData = async () => {
        setLoading(true);
        try {
            const [trendRes, featRes, suggRes] = await Promise.all([
                MCD_API.getTrending(),
                MCD_API.getRecommended(),
                MCD_API.getApprovedSuggestions()
            ]);

            setTrendingItems(trendRes.data || []);
            setRecommendedItems(featRes.data || []);
            
            // Format suggestions with submitter labels
            const formattedSuggs = (suggRes.data || []).map(s => ({
                ...s,
                suggested_by: s.submitter_name || 'Community Archivist'
            }));
            setUserSuggestions(formattedSuggs);
        } catch (err) {
            console.error('Error loading home data', err);
        } finally {
            setLoading(false);
        }
    };

    const handleRefreshRecommended = async () => {
        setRecRefreshing(true);
        try {
            const res = await MCD_API.getRecommended();
            setRecommendedItems(res.data || []);
        } catch (err) {
            console.error('Error refreshing recommendations', err);
        } finally {
            setTimeout(() => setRecRefreshing(false), 300);
        }
    };

    React.useEffect(() => {
        loadData();
    }, [user, libraryCount]);

    const handleToggleBookmark = async (contentId) => {
        await toggleBookmark(contentId);
        handleRefreshRecommended();
    };

    const handleAddComment = (e) => {
        e.preventDefault();
        if (!newComment.trim()) return;

        const commentObj = {
            id: Date.now(),
            author: 'You (Archivist Scholar)',
            role: 'Member',
            time: 'Just now',
            avatar: 'https://images.unsplash.com/photo-1570295999919-56ceb5ecca61?auto=format&fit=crop&w=120&q=80',
            text: newComment.trim()
        };

        setComments([commentObj, ...comments]);
        setNewComment('');
    };

    return (
        <main className="pt-28 pb-32 px-6 max-w-7xl mx-auto space-y-20 animate-fadeIn">
            {/* Hero Brand Introduction */}
            <div className="text-center max-w-3xl mx-auto space-y-4 pt-4">
                <h1 className="text-4xl sm:text-5xl font-extrabold tracking-tight text-on-surface">
                    Centralized Media Discovery
                </h1>
                <p className="text-on-surface-variant text-base sm:text-lg leading-relaxed">
                    Explore curated metadata, cross-category lineages, and community archives spanning video games, cinema, anime, manga, and literature.
                </p>
            </div>

            {/* Section 1: Trending Now */}
            <section className="space-y-8">
                <div className="flex items-end justify-between border-b border-outline-variant/15 pb-4">
                    <div className="flex items-center gap-4">
                        <div className="h-8 w-1 bg-primary rounded-full"></div>
                        <div>
                            <h2 className="text-2xl sm:text-3xl font-bold tracking-tight text-on-background">Trending Now</h2>
                            <p className="text-on-surface-variant text-sm mt-0.5">Highly anticipated media across the collection.</p>
                        </div>
                    </div>
                    <button 
                        onClick={() => onNavigate('#/discover')}
                        className="text-primary text-sm font-semibold hover:underline decoration-2 underline-offset-4 flex items-center gap-1"
                    >
                        <span>View All</span>
                        <span className="material-symbols-outlined text-sm">arrow_forward</span>
                    </button>
                </div>

                {loading ? (
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-8">
                        {[1, 2, 3].map(n => (
                            <div key={n} className="h-80 bg-surface-container rounded-xl shimmer border border-outline-variant/10"></div>
                        ))}
                    </div>
                ) : trendingItems.length === 0 ? (
                    <div className="text-center py-12 px-4 bg-surface-container/60 rounded-2xl border border-outline-variant/20 space-y-3">
                        <span className="material-symbols-outlined text-4xl text-on-surface-variant/40">auto_stories</span>
                        <p className="text-sm font-bold text-on-surface">The Catalog is Awaiting Entries</p>
                        <p className="text-xs text-on-surface-variant max-w-md mx-auto">No published media items yet. As an administrator or community member, submit entries to populate the archive.</p>
                        <button 
                            onClick={() => onNavigate('#/suggest')}
                            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-primary/20 text-primary border border-primary/30 text-xs font-bold hover:bg-primary hover:text-on-primary transition-all"
                        >
                            <span className="material-symbols-outlined text-xs">add</span>
                            <span>Submit First Suggestion</span>
                        </button>
                    </div>
                ) : (
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-8">
                        {trendingItems.map(item => (
                            <MediaCard 
                                key={item.content_id}
                                item={item} 
                                onNavigate={onNavigate} 
                                onToggleBookmark={handleToggleBookmark}
                                isBookmarked={isBookmarked}
                            />
                        ))}
                    </div>
                )}
            </section>

            {/* Section 2: Recommended For You */}
            <section className="space-y-8">
                <div className="flex items-end justify-between border-b border-outline-variant/15 pb-4">
                    <div className="flex items-center gap-4">
                        <div className="h-8 w-1 bg-primary rounded-full"></div>
                        <div>
                            <div className="flex items-center gap-2">
                                <h2 className="text-2xl sm:text-3xl font-bold tracking-tight text-on-background">Recommended For You</h2>
                                {user && libraryCount > 0 && (
                                    <span className="px-2 py-0.5 rounded-full bg-primary/20 text-primary border border-primary/30 text-[10px] font-bold uppercase tracking-wider">
                                        Personalized
                                    </span>
                                )}
                            </div>
                            <p className="text-on-surface-variant text-sm mt-0.5">
                                {user && libraryCount > 0 
                                    ? "Tailored recommendations matching genres and media saved in your library."
                                    : "Curated selections based on your archive explorations. Save items to your library to personalize!"
                                }
                            </p>
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        <button 
                            onClick={handleRefreshRecommended}
                            disabled={recRefreshing}
                            className="flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-surface-container border border-outline-variant/20 text-on-surface-variant hover:text-primary text-xs font-semibold tracking-wide transition-all active:scale-95 disabled:opacity-50"
                            title="Discover new recommendations"
                        >
                            <span className={`material-symbols-outlined text-sm transition-transform duration-300 ${recRefreshing ? 'animate-spin text-primary' : ''}`}>
                                refresh
                            </span>
                            <span>Refresh</span>
                        </button>
                        <button 
                            onClick={() => onNavigate('#/discover')}
                            className="text-primary text-sm font-semibold hover:underline decoration-2 underline-offset-4 ml-2"
                        >
                            View All
                        </button>
                    </div>
                </div>

                {recommendedItems.length === 0 ? (
                    <div className="text-center py-10 px-4 bg-surface-container/40 rounded-2xl border border-outline-variant/15 text-xs text-on-surface-variant">
                        No recommended entries available yet.
                    </div>
                ) : (
                    <div className={`grid grid-cols-1 md:grid-cols-3 gap-8 transition-opacity duration-300 ${recRefreshing ? 'opacity-40 scale-[0.99]' : 'opacity-100 scale-100'}`}>
                        {recommendedItems.map(item => (
                            <MediaCard 
                                key={item.content_id}
                                item={item} 
                                onNavigate={onNavigate} 
                                onToggleBookmark={handleToggleBookmark}
                                isBookmarked={isBookmarked}
                            />
                        ))}
                    </div>
                )}
            </section>

            {/* Section 3: User Suggestions Showcase */}
            <section className="space-y-8">
                <div className="flex items-center justify-between border-b border-outline-variant/15 pb-4">
                    <div className="flex items-center gap-4">
                        <div className="h-8 w-1 bg-primary rounded-full"></div>
                        <div>
                            <h2 className="text-2xl sm:text-3xl font-bold tracking-tight text-on-background">Archivist Verified Submissions</h2>
                            <p className="text-on-surface-variant text-sm mt-0.5">Media approved through community archivist verification.</p>
                        </div>
                    </div>
                    <button 
                        onClick={() => onNavigate('#/suggest')}
                        className="px-4 py-2 rounded-full bg-surface-container hover:bg-surface-bright border border-outline-variant/30 text-on-surface text-xs font-semibold flex items-center gap-2 transition-all"
                    >
                        <span className="material-symbols-outlined text-sm text-primary">add_circle</span>
                        <span>Submit Media</span>
                    </button>
                </div>

                {userSuggestions.length === 0 ? (
                    <div className="text-center py-10 px-4 bg-surface-container/40 rounded-2xl border border-outline-variant/15 text-xs text-on-surface-variant">
                        No approved community submissions yet.
                    </div>
                ) : (
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                        {userSuggestions.map(sugg => {
                            const coverImg = sugg.cover_image_url || 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=800&q=80';
                            return (
                                <div 
                                    key={sugg.suggestion_id} 
                                    className="group bg-surface-container rounded-2xl overflow-hidden border border-outline-variant/20 hover:border-primary/40 transition-all duration-300 flex flex-col justify-between shadow-xl hover:-translate-y-1.5"
                                >
                                    {/* Suggested Item Picture */}
                                    <div 
                                        className="aspect-[16/9] w-full overflow-hidden bg-surface-container-highest relative cursor-pointer"
                                        onClick={() => sugg.content_id && onNavigate(`#/detail/${sugg.content_id}`)}
                                    >
                                        <img 
                                            src={coverImg} 
                                            alt={sugg.title} 
                                            className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-700"
                                            loading="lazy"
                                        />
                                        <div className="absolute inset-0 bg-gradient-to-t from-surface-container via-transparent to-transparent opacity-60"></div>
                                        <div className="absolute top-3 left-3">
                                            <span className="px-2.5 py-1 rounded-full bg-surface-container-highest/90 backdrop-blur-md text-[10px] font-bold uppercase tracking-wider text-primary border border-outline-variant/30">
                                                {sugg.category_name}
                                            </span>
                                        </div>
                                        <div className="absolute top-3 right-3 flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-500/20 text-emerald-300 backdrop-blur-md border border-emerald-500/30 text-[10px] font-bold">
                                            <span className="material-symbols-outlined text-xs">verified</span>
                                            <span>Verified</span>
                                        </div>
                                    </div>

                                    {/* Card Content */}
                                    <div className="p-5 space-y-3 flex-1 flex flex-col justify-between">
                                        <div className="space-y-2">
                                            <div className="flex items-center justify-between">
                                                <h4 
                                                    onClick={() => sugg.content_id && onNavigate(`#/detail/${sugg.content_id}`)}
                                                    className="text-lg font-bold text-on-surface hover:text-primary transition-colors cursor-pointer line-clamp-1 font-['Manrope']"
                                                    title={sugg.title}
                                                >
                                                    {sugg.title}
                                                </h4>
                                                {sugg.rating && (
                                                    <span className="flex items-center gap-1 text-primary text-xs font-bold">
                                                        <span className="material-symbols-outlined text-xs" style={{ fontVariationSettings: "'FILL' 1" }}>star</span>
                                                        <span>{parseFloat(sugg.rating).toFixed(1)}</span>
                                                    </span>
                                                )}
                                            </div>
                                            <p className="text-xs text-on-surface-variant line-clamp-2 leading-relaxed">
                                                {sugg.summary}
                                            </p>
                                        </div>

                                        <div className="pt-3 border-t border-outline-variant/15 flex items-center justify-between text-[11px] text-on-surface-variant/75">
                                            <span>Submitted by <strong className="text-on-surface">{sugg.submitter_name}</strong></span>
                                            {sugg.content_id && (
                                                <button 
                                                    onClick={() => onNavigate(`#/detail/${sugg.content_id}`)}
                                                    className="text-primary hover:underline font-semibold flex items-center gap-0.5 text-xs"
                                                >
                                                    <span>View</span>
                                                    <span className="material-symbols-outlined text-xs">arrow_forward</span>
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}
            </section>

            {/* Section 4: Community Discussions */}
            <section className="pt-12 border-t border-outline-variant/20 space-y-8">
                <div className="max-w-4xl mx-auto space-y-8">
                    <div className="space-y-1">
                        <h3 className="text-2xl font-bold text-on-background">Community Discussions</h3>
                        <p className="text-on-surface-variant text-sm">Engage with fellow community members and archivists in the discussion.</p>
                    </div>

                    {/* Post Comment Box */}
                    <form onSubmit={handleAddComment} className="bg-surface-container rounded-2xl p-6 shadow-xl border border-outline-variant/20 space-y-4">
                        <div className="flex gap-4">
                            <div className="w-10 h-10 rounded-full bg-primary-container/30 flex items-center justify-center shrink-0 border border-primary/20">
                                <span className="material-symbols-outlined text-primary">person</span>
                            </div>
                            <div className="flex-1 space-y-3">
                                <textarea 
                                    rows="3"
                                    value={newComment}
                                    onChange={(e) => setNewComment(e.target.value)}
                                    placeholder="Share your discovery insights or notes..."
                                    className="w-full bg-surface-container-highest border border-outline-variant/30 focus:border-primary/60 transition-all px-4 py-3 text-sm rounded-xl outline-none text-on-surface resize-none placeholder:text-on-surface-variant/40"
                                />
                                <div className="flex items-center justify-between">
                                    <div className="flex gap-2 text-on-surface-variant">
                                        <button type="button" className="p-2 hover:text-primary transition-colors rounded-lg hover:bg-primary/5">
                                            <span className="material-symbols-outlined text-lg">image</span>
                                        </button>
                                        <button type="button" className="p-2 hover:text-primary transition-colors rounded-lg hover:bg-primary/5">
                                            <span className="material-symbols-outlined text-lg">mood</span>
                                        </button>
                                    </div>
                                    <button 
                                        type="submit" 
                                        disabled={!newComment.trim()}
                                        className="px-6 py-2.5 bg-primary text-on-primary font-bold rounded-full text-sm shadow-lg shadow-primary/20 hover:brightness-110 active:scale-95 transition-all disabled:opacity-50 disabled:cursor-not-allowed"
                                    >
                                        Post Comment
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>

                    {/* Sample Comments List */}
                    <div className="space-y-6">
                        {comments.map(c => (
                            <div key={c.id} className="flex gap-4 p-4 rounded-xl bg-surface-container/60 border border-outline-variant/10">
                                <img src={c.avatar} alt={c.author} className="w-10 h-10 rounded-full object-cover shrink-0 border border-outline-variant/30" />
                                <div className="space-y-1">
                                    <div className="flex items-center gap-2">
                                        <span className="font-bold text-sm text-on-surface">{c.author}</span>
                                        <span className="text-[10px] px-2 py-0.5 rounded bg-surface-container-highest text-primary font-semibold">{c.role}</span>
                                        <span className="text-xs text-on-surface-variant/60">&bull; {c.time}</span>
                                    </div>
                                    <p className="text-sm text-on-surface-variant leading-relaxed">
                                        {c.text}
                                    </p>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </section>
        </main>
    );
}
