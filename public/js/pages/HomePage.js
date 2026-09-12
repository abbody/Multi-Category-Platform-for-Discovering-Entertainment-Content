/**
 * Obsidian Library Home Page
 * Matches Stitch Screen "Updated Home Page with User Suggestions"
 */

function HomePage({ onNavigate }) {
    const { toggleBookmark, isBookmarked } = useAuth();
    const [trendingItems, setTrendingItems] = React.useState([]);
    const [recommendedItems, setRecommendedItems] = React.useState([]);
    const [userSuggestions, setUserSuggestions] = React.useState([]);
    const [loading, setLoading] = React.useState(true);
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
                MCD_API.getFeatured(),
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

    React.useEffect(() => {
        loadData();
    }, []);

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
                <span className="inline-block px-3.5 py-1 rounded-full bg-surface-container-highest border border-outline-variant/30 text-primary text-xs uppercase tracking-widest font-bold">
                    The Obsidian Library
                </span>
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
                            <p className="text-on-surface-variant text-sm mt-0.5">Highly anticipated media across the obsidian collection.</p>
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
                                onToggleBookmark={toggleBookmark}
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
                            <h2 className="text-2xl sm:text-3xl font-bold tracking-tight text-on-background">Recommended For You</h2>
                            <p className="text-on-surface-variant text-sm mt-0.5">Curated selections based on your archive explorations.</p>
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        <button 
                            onClick={loadData}
                            className="flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-surface-container border border-outline-variant/20 text-on-surface-variant hover:text-primary text-xs font-semibold tracking-wide transition-colors active:scale-95"
                        >
                            <span className="material-symbols-outlined text-sm">refresh</span>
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
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-8">
                        {recommendedItems.map(item => (
                            <MediaCard 
                                key={item.content_id}
                                item={item} 
                                onNavigate={onNavigate} 
                                onToggleBookmark={toggleBookmark}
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
                        {userSuggestions.map(sugg => (
                            <div key={sugg.suggestion_id} className="bg-surface-container rounded-2xl p-6 border border-outline-variant/20 hover:border-primary/40 transition-all flex flex-col justify-between space-y-4">
                                <div className="space-y-3">
                                    <div className="flex items-center justify-between">
                                        <span className="text-[11px] font-bold uppercase tracking-wider text-primary">{sugg.category_name}</span>
                                        <span className="px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 text-[10px] font-bold">Approved</span>
                                    </div>
                                    <h4 className="text-xl font-bold text-on-surface">{sugg.title}</h4>
                                    <p className="text-xs text-on-surface-variant line-clamp-3">{sugg.summary}</p>
                                </div>
                                <div className="pt-3 border-t border-outline-variant/10 text-[11px] text-on-surface-variant/70">
                                    Submitted by <strong className="text-on-surface">{sugg.submitter_name}</strong>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </section>

            {/* Section 4: Community Discussions */}
            <section className="pt-12 border-t border-outline-variant/20 space-y-8">
                <div className="max-w-4xl mx-auto space-y-8">
                    <div className="space-y-1">
                        <h3 className="text-2xl font-bold text-on-background">Community Discussions</h3>
                        <p className="text-on-surface-variant text-sm">Engage with fellow archivists in the obsidian library discourse.</p>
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
