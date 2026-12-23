/**
 * MCD Item Detail & Metadata Page
 * Matches Screen "Item Metadata - Elden Ring"
 * Integrated with Disqus Embed API v2 and Cross-Category Relations
 */

function DetailPage({ contentId, onNavigate }) {
    const { user, toggleBookmark, isBookmarked, showToast } = useAuth();
    const [item, setItem] = React.useState(null);
    const [loading, setLoading] = React.useState(true);
    const [error, setError] = React.useState(null);

    // Report (users) / Remove from catalog (admins)
    const [modal, setModal] = React.useState(null);   // 'report' | 'remove' | null
    const [reason, setReason] = React.useState('');
    const [busy, setBusy] = React.useState(false);
    const isAdmin = user && user.role === 'Admin';

    const openModal = (type) => { setReason(''); setModal(type); };

    const handleReport = async () => {  // Send the user's report
        if (!reason.trim()) { showToast('Please say what is wrong with this item.', 'error'); return; }
        setBusy(true);
        try {
            await MCD_API.reportContent(item.content_id, reason.trim());
            showToast('Thanks, an administrator will review this item.', 'success');
            setModal(null);
        } catch (err) {
            showToast(err.message || 'Report failed', 'error');
        } finally {
            setBusy(false);
        }
    };

    const handleRemove = async () => {  // Admin: remove the item for good
        setBusy(true);
        try {
            await MCD_API.removeContent(item.content_id, reason.trim());
            showToast(`"${item.title}" was removed from the catalog.`, 'success');
            setModal(null);
            onNavigate('#/discover');
        } catch (err) {
            showToast(err.message || 'Remove failed', 'error');
        } finally {
            setBusy(false);
        }
    };

    const carouselTrackRef = React.useRef(null);
    const [canScrollLeft, setCanScrollLeft] = React.useState(false);
    const [canScrollRight, setCanScrollRight] = React.useState(true);

    const updateScrollButtons = () => {  // Show/hide carousel arrows
        const el = carouselTrackRef.current;
        if (!el) return;
        setCanScrollLeft(el.scrollLeft > 5);
        setCanScrollRight(el.scrollLeft + el.clientWidth < el.scrollWidth - 5);
    };

    const handleCarouselScroll = (direction) => {  // Scroll related carousel
        const el = carouselTrackRef.current;
        if (!el) return;
        const cardWidth = el.firstElementChild ? el.firstElementChild.offsetWidth + 20 : 220;
        const scrollDist = cardWidth * 3;
        el.scrollBy({ left: direction === 'left' ? -scrollDist : scrollDist, behavior: 'smooth' });
    };

    const loadDetail = async () => {  // Load this item
        setLoading(true);
        setError(null);
        try {
            const res = await MCD_API.getContentDetail(contentId);
            setItem(res.data);
        } catch (err) {
            setError(err.message || 'Failed to load item metadata');
        } finally {
            setLoading(false);
        }
    };

    const initDisqus = (id, title) => {  // Load Disqus comments for this item
        // Universal Code: Configure page URL and page identifier for dynamic item thread
        const canonicalUrl = `${window.location.origin}${window.location.pathname}#/detail/${id}`;
        window.disqus_config = function () {
            this.page.url = canonicalUrl;
            this.page.identifier = `mcd_content_${id}`;
            this.page.title = `MCD: ${title}`;
        };

        if (window.DISQUS) {
            try {
                window.DISQUS.reset({
                    reload: true,
                    config: window.disqus_config
                });
                return;
            } catch (e) {
                console.log('Disqus reset error:', e);
            }
        }

        const disqusContainer = document.getElementById('disqus_thread');
        if (disqusContainer) {
            const existingScript = document.getElementById('disqus-embed-script');
            if (existingScript) existingScript.remove();

            const dsq = document.createElement('script');
            dsq.id = 'disqus-embed-script';
            dsq.type = 'text/javascript';
            dsq.async = true;
            dsq.src = 'https://mcd-2.disqus.com/embed.js';
            dsq.setAttribute('data-timestamp', +new Date());
            dsq.onerror = () => {
                console.log('Disqus embed script failed or blocked by network.');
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

    React.useEffect(() => {
        if (!loading && item && item.content_id) {
            initDisqus(item.content_id, item.title);
            if (window.DISQUSWIDGETS) {
                try {
                    window.DISQUSWIDGETS.getCount({ reset: true });
                } catch (e) { }
            }
        }
    }, [loading, item?.content_id]);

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
                        <div className="absolute top-4 right-4 bg-[#00E676] text-[#111111] px-3 py-1.5 rounded-full border border-white/60 flex items-center gap-1.5 shadow-xl">
                            {item.rating != null ? (
                                <>
                                    <span className="material-symbols-outlined text-base" style={{ fontVariationSettings: "'FILL' 1" }}>star</span>
                                    <span className="font-bold text-sm">{parseFloat(item.rating).toFixed(1)}</span>
                                </>
                            ) : (
                                <span className="font-bold text-sm">Not rated</span>
                            )}
                        </div>
                    </div>

                    {/* Action Bar */}
                    <div className="flex gap-4">
                        <button
                            onClick={() => toggleBookmark(item.content_id)}
                            className={`flex-1 py-3 px-6 rounded-xl font-bold text-sm flex items-center justify-center gap-2 transition-all active:scale-95 shadow-xl ${isSaved
                                ? 'bg-primary text-on-primary shadow-primary/20 hover:brightness-110'
                                : 'bg-surface-container-highest hover:bg-surface-bright text-on-surface border border-outline-variant/30 hover:border-primary/50'
                                }`}
                        >
                            <span className="material-symbols-outlined text-lg" style={{ fontVariationSettings: isSaved ? "'FILL' 1" : "'FILL' 0" }}>
                                bookmark
                            </span>
                            <span>{isSaved ? 'Saved in Library' : 'Save to Library'}</span>
                        </button>
                    </div>

                    {/* Report (users) / Remove (admins) */}
                    {user && (
                        <div className="flex justify-center">
                            {isAdmin ? (
                                <button
                                    onClick={() => openModal('remove')}
                                    className="text-xs font-semibold text-error hover:underline flex items-center gap-1"
                                >
                                    <span className="material-symbols-outlined text-sm">delete</span>
                                    <span>Remove from catalog</span>
                                </button>
                            ) : (
                                <button
                                    onClick={() => openModal('report')}
                                    className="text-xs font-semibold text-on-surface-variant hover:text-error flex items-center gap-1"
                                >
                                    <span className="material-symbols-outlined text-sm">flag</span>
                                    <span>Report this item</span>
                                </button>
                            )}
                        </div>
                    )}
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
                        </div>

                        <h1 className="text-4xl sm:text-5xl font-extrabold tracking-tight text-on-surface font-['Manrope']">
                            {item.title}
                        </h1>

                        <p className="text-xs text-on-surface-variant/80">
                            Released on {item.release_date}
                        </p>
                    </div>

                    {/* Overview / Synopsis */}
                    <div className="space-y-3 bg-surface-container/60 rounded-2xl p-6 border border-outline-variant/20 backdrop-blur-sm">
                        <h3 className="text-base font-bold uppercase tracking-wider text-primary font-['Manrope']">
                            Synopsis
                        </h3>
                        <p className="text-on-surface-variant text-sm sm:text-base leading-relaxed whitespace-pre-line">
                            {item.summary}
                        </p>
                    </div>

                    {/* Metadata Grid Specs */}
                    {(() => {
                        // Show only what the source gave us; never invent a creator, studio or season text.
                        // Labels follow the category: [length, creator, company]
                        const LABELS = {
                            'Anime':      ['Episodes', 'Director / Creator', 'Studio'],
                            'Manga':      ['Volumes / Chapters', 'Author', 'Publisher'],
                            'Novel':      ['Length', 'Author', 'Publisher'],
                            'Movie':      ['Runtime', 'Director', 'Studio'],
                            'Video Game': ['Edition', 'Developer', 'Publisher'],
                            'TV Series':  ['Seasons / Episodes', 'Creator', 'Network'],
                        };
                        const [lengthLabel, creatorLabel, companyLabel] =
                            LABELS[item.category_name] || ['Season / EP / Volume Pages', 'Author / Studio', 'Publisher'];
                        const specs = [
                            [lengthLabel, item.seasons_volumes],
                            [creatorLabel, item.developer_author],
                            [companyLabel, item.publisher_studio],
                        ].filter(([, value]) => value);
                        if (specs.length === 0) return null;

                        return (
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                {specs.map(([label, value]) => (
                                    <div key={label} className="bg-surface-container rounded-xl p-4 border border-outline-variant/20 space-y-1">
                                        <span className="text-[11px] uppercase tracking-wider text-primary/80 font-bold">{label}</span>
                                        <p className="font-bold text-sm text-on-surface truncate" title={value}>{value}</p>
                                    </div>
                                ))}
                            </div>
                        );
                    })()}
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

            {/* AI Franchise Links: same franchise_key, other categories */}
            <section id="related-media" className="space-y-4 pt-8 border-t border-outline-variant/20">
                <div className="flex items-center justify-between gap-4">
                    <div className="flex items-center gap-3">
                        <div className="h-7 w-1 bg-primary rounded-full"></div>
                        <h3 className="text-2xl font-bold text-on-surface font-['Manrope'] tracking-tight">
                            Related Content
                        </h3>
                    </div>

                    {item.franchise_related && item.franchise_related.length > 0 && (
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={() => handleCarouselScroll('left')}
                                disabled={!canScrollLeft}
                                aria-label="Previous related media"
                                className="w-9 h-9 rounded-full bg-surface-container border border-outline-variant/30 text-on-surface hover:bg-primary hover:text-on-primary hover:border-primary flex items-center justify-center transition-all shadow-sm active:scale-90 disabled:opacity-30 disabled:pointer-events-none"
                            >
                                <span className="material-symbols-outlined text-xl">chevron_left</span>
                            </button>
                            <button
                                type="button"
                                onClick={() => handleCarouselScroll('right')}
                                disabled={!canScrollRight}
                                aria-label="Next related media"
                                className="w-9 h-9 rounded-full bg-surface-container border border-outline-variant/30 text-on-surface hover:bg-primary hover:text-on-primary hover:border-primary flex items-center justify-center transition-all shadow-sm active:scale-90 disabled:opacity-30 disabled:pointer-events-none"
                            >
                                <span className="material-symbols-outlined text-xl">chevron_right</span>
                            </button>
                        </div>
                    )}
                </div>

                {item.franchise_related && item.franchise_related.length > 0 ? (
                    <div className="relative">
                        <div
                            ref={carouselTrackRef}
                            onScroll={updateScrollButtons}
                            className="flex gap-5 overflow-x-auto scroll-smooth py-3 px-1 snap-x snap-mandatory focus:outline-none"
                            style={{ scrollbarWidth: 'none', msOverflowStyle: 'none' }}
                        >
                            {item.franchise_related.map(rel => (
                                <div
                                    key={rel.content_id}
                                    onClick={() => onNavigate(`#/detail/${rel.content_id}`)}
                                    className="group flex-none w-44 sm:w-52 snap-start bg-surface-container rounded-xl overflow-hidden border border-outline-variant/20 hover:border-primary/50 hover:shadow-xl transition-all cursor-pointer hover:-translate-y-1"
                                >
                                    <div className="aspect-[2/3] w-full overflow-hidden bg-surface-container-highest relative">
                                        <img
                                            src={rel.cover_image_url}
                                            alt={rel.title}
                                            loading="lazy"
                                            className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                                        />
                                        <span className="absolute top-2.5 left-2.5 text-[10px] px-2.5 py-0.5 rounded-full bg-secondary-container text-on-secondary-container font-extrabold uppercase tracking-wider shadow-md">
                                            {rel.category_name}
                                        </span>
                                    </div>
                                    <div className="p-3.5 space-y-1">
                                        <h4 className="font-bold text-sm text-on-surface group-hover:text-primary transition-colors line-clamp-2 leading-tight" title={rel.title}>
                                            {rel.title}
                                        </h4>
                                        <p className="text-[11px] text-on-surface-variant truncate">{rel.genre}</p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                ) : (
                    <div className="p-6 rounded-xl bg-surface-container/60 border border-outline-variant/20 text-center text-xs text-on-surface-variant">
                        No cross-category adaptations found for this title yet.
                    </div>
                )}
            </section>

            {/* Disqus Discussion Thread (Isolated by content_id) */}
            <section className="space-y-6 pt-10 border-t border-outline-variant/20">
                <div className="space-y-1">
                    <div className="flex items-center gap-3">
                        <div className="h-7 w-1 bg-primary rounded-full"></div>
                        <h3 className="text-2xl font-bold text-on-surface font-['Manrope']">
                            Community Discussions
                        </h3>
                    </div>
                    <p className="text-xs text-on-surface-variant">
                        Community thread for <strong className="text-on-surface">{item.title}</strong> powered by Disqus Embed API v2.
                    </p>
                </div>

                <div className="bg-surface-container rounded-2xl p-6 sm:p-8 border border-outline-variant/20 shadow-xl min-h-[200px]">
                    <div id="disqus_thread" className="text-on-surface"></div>
                    <noscript>
                        Please enable JavaScript to view the <a href="https://disqus.com/?ref_noscript" className="text-primary hover:underline">comments powered by Disqus.</a>
                    </noscript>
                </div>
            </section>

            {/* Report / Remove confirmation window */}
            {modal && (
                <div className="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4" onClick={() => !busy && setModal(null)}>
                    <div className="bg-surface-container-high rounded-2xl p-6 w-full max-w-md space-y-4 shadow-2xl border border-outline-variant/30" onClick={(e) => e.stopPropagation()}>
                        <h3 className="text-lg font-bold text-on-surface font-['Manrope']">
                            {modal === 'report' ? 'Report this item' : 'Remove from catalog'}
                        </h3>
                        <p className="text-sm text-on-surface-variant">
                            {modal === 'report'
                                ? <>Tell the administrators what is wrong with <strong className="text-on-surface">{item.title}</strong> (for example: adult content, wrong information).</>
                                : <>This permanently deletes <strong className="text-on-surface">{item.title}</strong>, removes it from every library, and stops the daily sync from adding it again.</>}
                        </p>
                        <textarea
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            maxLength={500}
                            rows={3}
                            placeholder={modal === 'report' ? 'What is wrong? (required)' : 'Reason (optional)'}
                            className="w-full bg-surface-container-highest border border-outline-variant/30 focus:border-primary rounded-xl p-3 text-sm text-on-surface outline-none"
                        />
                        <div className="flex justify-end gap-3">
                            <button
                                onClick={() => setModal(null)}
                                disabled={busy}
                                className="px-4 py-2 rounded-xl text-sm font-semibold text-on-surface-variant hover:bg-surface-bright"
                            >
                                Cancel
                            </button>
                            <button
                                onClick={modal === 'report' ? handleReport : handleRemove}
                                disabled={busy}
                                className={`px-4 py-2 rounded-xl text-sm font-bold disabled:opacity-50 ${modal === 'report' ? 'bg-primary text-on-primary' : 'bg-error text-on-error'}`}
                            >
                                {busy ? 'Please wait…' : modal === 'report' ? 'Send report' : 'Remove permanently'}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </main>
    );
}
