/**
 * Obsidian Library Item Detail & Metadata Page
 * Matches Stitch Screen "Item Metadata - Elden Ring"
 * Integrated with Disqus Embed API v2 and Cross-Category Relations
 */

function DetailPage({ contentId, onNavigate }) {
    const { user, toggleBookmark, isBookmarked, showToast } = useAuth();
    const [item, setItem] = React.useState(null);
    const [loading, setLoading] = React.useState(true);
    const [error, setError] = React.useState(null);

    const loadDetail = async () => {
        setLoading(true);
        setError(null);
        try {
            const res = await MCD_API.getContentDetail(contentId);
            setItem(res.data);
            initDisqus(contentId, res.data.title);
        } catch (err) {
            setError(err.message || 'Failed to load item metadata');
        } finally {
            setLoading(false);
        }
    };

    const initDisqus = (id, title) => {
        // Embed Disqus using unique content_id thread configuration
        window.disqus_config = function () {
            this.page.url = window.location.href;
            this.page.identifier = `mcd_content_${id}`;
            this.page.title = `MCDCE: ${title}`;
        };

        const disqusContainer = document.getElementById('disqus_thread');
        if (disqusContainer) {
            // Remove previous script if any
            const existingScript = document.getElementById('disqus-embed-script');
            if (existingScript) existingScript.remove();

            const dsq = document.createElement('script');
            dsq.id = 'disqus-embed-script';
            dsq.type = 'text/javascript';
            dsq.async = true;
            // Shortname fallback or placeholder for local dev
            dsq.src = 'https://mcd-obsidian-library.disqus.com/embed.js';
            dsq.onerror = () => {
                console.log('Disqus loaded in fallback simulation mode for offline/local environment.');
            };
            (document.head || document.body).appendChild(dsq);
        }
    };

    React.useEffect(() => {
        if (contentId) {
            loadDetail();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }, [contentId]);

    if (loading) {
        return (
            <div className="pt-32 pb-32 px-6 max-w-7xl mx-auto space-y-8 animate-fadeIn">
                <div className="h-96 bg-surface-container rounded-2xl shimmer border border-outline-variant/20"></div>
            </div>
        );
    }

    if (error || !item) {
        return (
            <div className="pt-32 pb-32 px-6 max-w-2xl mx-auto text-center space-y-6">
                <span className="material-symbols-outlined text-6xl text-error">error</span>
                <h2 className="text-2xl font-bold text-on-surface">Metadata Archive Not Found</h2>
                <p className="text-on-surface-variant text-sm">{error || 'The requested catalog item does not exist.'}</p>
                <button 
                    onClick={() => onNavigate('#/discover')}
                    className="px-6 py-2.5 rounded-full bg-primary text-on-primary font-bold text-sm shadow-lg hover:brightness-110"
                >
                    Return to Discovery
                </button>
            </div>
        );
    }

    const isSaved = isBookmarked(item.content_id);

    return (
        <main className="pt-24 pb-32 px-6 max-w-7xl mx-auto space-y-16 animate-fadeIn">
            {/* Breadcrumb Navigation */}
            <div className="flex items-center gap-2 text-xs text-on-surface-variant">
                <button onClick={() => onNavigate('#/')} className="hover:text-primary transition-colors">Home</button>
                <span>/</span>
                <button onClick={() => onNavigate(`#/discover?category=${encodeURIComponent(item.category_name)}`)} className="hover:text-primary transition-colors">
                    {item.category_name}
                </button>
                <span>/</span>
                <span className="text-on-surface font-semibold truncate max-w-xs">{item.title}</span>
            </div>

            {/* Hero Detail Section */}
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-10 items-start">
                {/* Left: Cover Image */}
                <div className="lg:col-span-5 space-y-4">
                    <div className="aspect-[3/4] w-full rounded-2xl overflow-hidden shadow-2xl shadow-black/80 border border-outline-variant/30 bg-surface-container relative group">
                        <img 
                            src={item.cover_image_url} 
                            alt={item.title} 
                            className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-700"
                        />
                        <div className="absolute top-4 right-4 bg-surface-container-highest/90 backdrop-blur-md px-3 py-1.5 rounded-full border border-outline-variant/40 flex items-center gap-1.5 text-primary shadow-xl">
                            <span className="material-symbols-outlined text-base" style={{ fontVariationSettings: "'FILL' 1" }}>star</span>
                            <span className="font-bold text-sm">{parseFloat(item.rating || 9.0).toFixed(1)}</span>
                        </div>
                    </div>

                    {/* Action Bar */}
                    <div className="flex gap-4">
                        <button 
                            onClick={() => toggleBookmark(item.content_id)}
                            className={`flex-1 py-3 px-6 rounded-xl font-bold text-sm flex items-center justify-center gap-2 transition-all active:scale-95 shadow-xl ${
                                isSaved
                                    ? 'bg-primary text-on-primary shadow-primary/20 hover:brightness-110'
                                    : 'bg-surface-container-highest hover:bg-surface-bright text-on-surface border border-outline-variant/30 hover:border-primary/50'
                            }`}
                        >
                            <span className="material-symbols-outlined text-lg" style={{ fontVariationSettings: isSaved ? "'FILL' 1" : "'FILL' 0" }}>
                                bookmark
                            </span>
                            <span>{isSaved ? 'Saved in Obsidian Library' : 'Save to Library'}</span>
                        </button>
                    </div>
                </div>

                {/* Right: Metadata Info */}
                <div className="lg:col-span-7 space-y-8">
                    <div className="space-y-3">
                        <div className="flex flex-wrap items-center gap-2.5">
                            <span className="px-3.5 py-1 rounded-full bg-secondary-container text-on-secondary-container text-xs uppercase tracking-widest font-bold">
                                {item.category_name}
                            </span>
                            <span className="px-3.5 py-1 rounded-full bg-surface-container-highest text-primary text-xs font-semibold border border-outline-variant/20">
                                {item.genre}
                            </span>
                            {item.is_trending ? (
                                <span className="px-3 py-1 rounded-full bg-primary/20 text-primary border border-primary/40 text-xs font-bold flex items-center gap-1">
                                    <span className="material-symbols-outlined text-xs">local_fire_department</span>
                                    <span>Trending</span>
                                </span>
                            ) : null}
                        </div>

                        <h1 className="text-4xl sm:text-5xl font-extrabold tracking-tight text-on-surface font-['Manrope']">
                            {item.title}
                        </h1>

                        <p className="text-xs text-on-surface-variant/80">
                            Archived by <span className="text-primary font-semibold">{item.creator_name || 'Archivist Staff'}</span> &bull; Released on {item.release_date}
                        </p>
                    </div>

                    {/* Overview / Synopsis */}
                    <div className="space-y-3 bg-surface-container/60 rounded-2xl p-6 border border-outline-variant/20 backdrop-blur-sm">
                        <h3 className="text-base font-bold uppercase tracking-wider text-primary font-['Manrope']">
                            Archival Synopsis
                        </h3>
                        <p className="text-on-surface-variant text-sm sm:text-base leading-relaxed whitespace-pre-line">
                            {item.summary}
                        </p>
                    </div>

                    {/* Metadata Grid Specs */}
                    <div className="grid grid-cols-2 sm:grid-cols-3 gap-4">
                        <div className="bg-surface-container rounded-xl p-4 border border-outline-variant/20 space-y-1">
                            <span className="text-[11px] uppercase tracking-wider text-on-surface-variant/70 font-semibold">Format / Scale</span>
                            <p className="font-bold text-sm text-on-surface truncate">{item.seasons_volumes || 'Full Edition'}</p>
                        </div>
                        <div className="bg-surface-container rounded-xl p-4 border border-outline-variant/20 space-y-1">
                            <span className="text-[11px] uppercase tracking-wider text-on-surface-variant/70 font-semibold">Author / Studio</span>
                            <p className="font-bold text-sm text-on-surface truncate">{item.developer_author || 'Studio / Team'}</p>
                        </div>
                        <div className="bg-surface-container rounded-xl p-4 border border-outline-variant/20 space-y-1">
                            <span className="text-[11px] uppercase tracking-wider text-on-surface-variant/70 font-semibold">Publisher</span>
                            <p className="font-bold text-sm text-on-surface truncate">{item.publisher_studio || 'Archival Press'}</p>
                        </div>
                    </div>
                </div>
            </div>

            {/* Cross-Media Adaptations & Relations */}
            {item.relations && item.relations.length > 0 && (
                <section className="space-y-6 pt-6 border-t border-outline-variant/20">
                    <div className="flex items-center gap-3">
                        <div className="h-7 w-1 bg-primary rounded-full"></div>
                        <h3 className="text-2xl font-bold text-on-surface font-['Manrope']">
                            Cross-Media Lineage & Related Archives
                        </h3>
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6">
                        {item.relations.map(rel => (
                            <div 
                                key={rel.content_id}
                                onClick={() => onNavigate(`#/detail/${rel.content_id}`)}
                                className="group bg-surface-container rounded-xl overflow-hidden border border-outline-variant/20 hover:border-primary/40 transition-all cursor-pointer shadow-lg hover:-translate-y-1"
                            >
                                <div className="aspect-[16/9] w-full overflow-hidden bg-surface-container-highest">
                                    <img 
                                        src={rel.cover_image_url} 
                                        alt={rel.title} 
                                        className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" 
                                    />
                                </div>
                                <div className="p-4 space-y-1.5">
                                    <span className="text-[10px] px-2 py-0.5 rounded bg-primary-container text-on-primary font-bold uppercase">
                                        {rel.relation_type || 'Related Media'}
                                    </span>
                                    <h4 className="font-bold text-sm text-on-surface group-hover:text-primary transition-colors truncate">
                                        {rel.title}
                                    </h4>
                                    <p className="text-xs text-on-surface-variant">{rel.category_name} &bull; {rel.genre}</p>
                                </div>
                            </div>
                        ))}
                    </div>
                </section>
            )}

            {/* Disqus Discussion Thread (Isolated by content_id) */}
            <section className="space-y-6 pt-10 border-t border-outline-variant/20">
                <div className="space-y-1">
                    <div className="flex items-center gap-3">
                        <div className="h-7 w-1 bg-primary rounded-full"></div>
                        <h3 className="text-2xl font-bold text-on-surface font-['Manrope']">
                            Archival Discussion Thread
                        </h3>
                    </div>
                    <p className="text-xs text-on-surface-variant">
                        Community thread for <strong className="text-on-surface">{item.title}</strong> powered by Disqus Embed API v2.
                    </p>
                </div>

                <div className="bg-surface-container rounded-2xl p-6 sm:p-8 border border-outline-variant/20 shadow-xl">
                    <div id="disqus_thread" className="text-on-surface">
                        <div className="p-8 text-center space-y-3 bg-surface-container-highest/40 rounded-xl border border-outline-variant/20">
                            <span className="material-symbols-outlined text-4xl text-primary">forum</span>
                            <h4 className="text-lg font-bold text-on-surface">Disqus Thread Initialized</h4>
                            <p className="text-xs text-on-surface-variant max-w-md mx-auto">
                                Isolated thread <code className="text-primary bg-surface-container px-2 py-0.5 rounded">mcd_content_{item.content_id}</code> is mounted. You can post reviews, lore discussions, and recommendations.
                            </p>
                        </div>
                    </div>
                </div>
            </section>
        </main>
    );
}
