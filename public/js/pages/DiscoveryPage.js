/**
 * Obsidian Library Discovery & Search Page
 * Matches Stitch Screen "Refined Search Results"
 * Supports Multi-Genre Simultaneous Selection
 */

function DiscoveryPage({ onNavigate, initialQuery = '', initialCategory = '' }) {
    const { toggleBookmark, isBookmarked } = useAuth();
    const [searchQuery, setSearchQuery] = React.useState(initialQuery);
    const [selectedCategory, setSelectedCategory] = React.useState(initialCategory || 'All');
    const [selectedGenres, setSelectedGenres] = React.useState([]);
    const [sortBy, setSortBy] = React.useState('rating');
    const [categories, setCategories] = React.useState([]);
    const [results, setResults] = React.useState([]);
    const [loading, setLoading] = React.useState(true);
    const [genreSearch, setGenreSearch] = React.useState('');
    const [showAllGenres, setShowAllGenres] = React.useState(false);

    const allGenresList = window.GLOBAL_GENRES || [
        'Dark Fantasy', 'Action', 'Sci-Fi', 'Cyberpunk', 'Steampunk', 'Mystery', 
        'Psychological', 'Action RPG', 'Soulslike', 'Crime', 'Thriller', 'Indie', 
        'Anime', 'Manga', 'Novel', 'High Fantasy', 'Horror', 'Post-Apocalyptic'
    ];

    const fetchCategories = async () => {
        try {
            const res = await MCD_API.getCategories();
            setCategories([{ category_id: 0, category_name: 'All' }, ...(res.data || [])]);
        } catch (err) {
            console.error('Category load error', err);
        }
    };

    const toggleGenre = (genre) => {
        if (genre === 'All') {
            setSelectedGenres([]);
            return;
        }

        if (selectedGenres.includes(genre)) {
            setSelectedGenres(selectedGenres.filter(g => g !== genre));
        } else {
            setSelectedGenres([...selectedGenres, genre]);
        }
    };

    const performSearch = async () => {
        setLoading(true);
        try {
            const catParam = selectedCategory === 'All' ? '' : selectedCategory;
            const genreParam = selectedGenres.join(',');
            const res = await MCD_API.search(searchQuery, catParam, genreParam);
            let items = res.data?.items || [];

            // Client side sorting
            if (sortBy === 'rating') {
                items.sort((a, b) => parseFloat(b.rating) - parseFloat(a.rating));
            } else if (sortBy === 'date') {
                items.sort((a, b) => new Date(b.release_date) - new Date(a.release_date));
            } else if (sortBy === 'title') {
                items.sort((a, b) => a.title.localeCompare(b.title));
            }

            setResults(items);
        } catch (err) {
            console.error('Search error', err);
        } finally {
            setLoading(false);
        }
    };

    React.useEffect(() => {
        fetchCategories();
    }, []);

    React.useEffect(() => {
        performSearch();
    }, [selectedCategory, selectedGenres, sortBy]);

    const handleSearchSubmit = (e) => {
        e.preventDefault();
        performSearch();
    };

    const visibleGenres = allGenresList.filter(g => 
        g.toLowerCase().includes(genreSearch.toLowerCase())
    );

    const displayedGenres = showAllGenres ? visibleGenres : visibleGenres.slice(0, 18);

    return (
        <main className="pt-28 pb-32 px-6 max-w-7xl mx-auto space-y-12 animate-fadeIn">
            {/* Header & Main Search Bar */}
            <div className="space-y-6">
                <div className="space-y-2">
                    <span className="text-xs uppercase tracking-widest text-primary font-bold">Catalog Index</span>
                    <h1 className="text-3xl sm:text-4xl font-extrabold tracking-tight text-on-surface font-['Manrope']">
                        Archive Discovery
                    </h1>
                    <p className="text-on-surface-variant text-sm max-w-2xl">
                        Filter across media formats, combine multiple genre tags, and explore cross-referenced titles.
                    </p>
                </div>

                {/* Big Search Input */}
                <form onSubmit={handleSearchSubmit} className="relative max-w-3xl">
                    <div className="flex items-center bg-surface-container rounded-2xl px-5 py-4 border border-outline-variant/30 focus-within:border-primary/60 shadow-2xl transition-all">
                        <span className="material-symbols-outlined text-on-surface-variant text-2xl mr-3">search</span>
                        <input 
                            type="text"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder="Search by title, creator, lore, or keywords..."
                            className="bg-transparent border-none focus:ring-0 text-base text-on-surface w-full placeholder:text-on-surface-variant/40 outline-none"
                        />
                        {searchQuery && (
                            <button 
                                type="button" 
                                onClick={() => setSearchQuery('')}
                                className="text-on-surface-variant hover:text-on-surface p-1 mr-2"
                            >
                                <span className="material-symbols-outlined text-lg">close</span>
                            </button>
                        )}
                        <button 
                            type="submit"
                            className="px-6 py-2 rounded-xl bg-primary text-on-primary text-sm font-bold shadow-lg shadow-primary/20 hover:brightness-110 active:scale-95 transition-all shrink-0"
                        >
                            Search
                        </button>
                    </div>
                </form>
            </div>

            {/* Category and Multi-Genre Filters */}
            <div className="space-y-6 bg-surface-container/60 rounded-2xl p-6 border border-outline-variant/15 backdrop-blur-md">
                {/* Category Pills */}
                <div className="space-y-2">
                    <span className="text-xs font-bold uppercase tracking-wider text-on-surface-variant">Media Format</span>
                    <div className="flex flex-wrap gap-2.5">
                        {categories.map(cat => {
                            const isSelected = selectedCategory === cat.category_name || (cat.category_name === 'All' && selectedCategory === 'All');
                            return (
                                <button
                                    key={cat.category_id}
                                    onClick={() => setSelectedCategory(cat.category_name)}
                                    className={`px-4 py-2 rounded-full text-xs font-bold uppercase tracking-wider transition-all duration-300 ${
                                        isSelected 
                                            ? 'bg-primary text-on-primary shadow-lg shadow-primary/20 scale-105' 
                                            : 'bg-surface-container-highest text-on-surface-variant hover:text-on-surface hover:bg-surface-bright'
                                    }`}
                                >
                                    {cat.category_name === 'All' ? 'All Formats' : cat.category_name}
                                </button>
                            );
                        })}
                    </div>
                </div>

                {/* Multi-Genre Filter Chips */}
                <div className="space-y-3 pt-4 border-t border-outline-variant/10">
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                            <span className="text-xs font-bold uppercase tracking-wider text-on-surface-variant">
                                Multi-Genre Filter
                            </span>
                            {selectedGenres.length > 0 && (
                                <span className="px-2 py-0.5 rounded-full bg-primary/20 text-primary border border-primary/30 text-[10px] font-bold">
                                    {selectedGenres.length} active
                                </span>
                            )}
                        </div>

                        <div className="flex items-center gap-3">
                            <input
                                type="text"
                                value={genreSearch}
                                onChange={(e) => setGenreSearch(e.target.value)}
                                placeholder="Filter genre list..."
                                className="bg-surface-container-highest text-xs text-on-surface rounded-lg px-2.5 py-1 border border-outline-variant/30 outline-none focus:border-primary placeholder:text-on-surface-variant/40"
                            />
                            {selectedGenres.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => setSelectedGenres([])}
                                    className="text-xs text-error hover:underline font-semibold"
                                >
                                    Clear Genres
                                </button>
                            )}
                        </div>
                    </div>

                    {/* Genre Chips with Multi-Select Toggle */}
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            onClick={() => setSelectedGenres([])}
                            className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition-all ${
                                selectedGenres.length === 0
                                    ? 'bg-primary text-on-primary shadow-sm'
                                    : 'bg-surface-container text-on-surface-variant hover:text-on-surface hover:bg-surface-bright'
                            }`}
                        >
                            All Genres
                        </button>

                        {displayedGenres.map(g => {
                            const isSelected = selectedGenres.includes(g);
                            return (
                                <button
                                    key={g}
                                    type="button"
                                    onClick={() => toggleGenre(g)}
                                    className={`px-3 py-1.5 rounded-lg text-xs font-medium transition-all flex items-center gap-1.5 ${
                                        isSelected
                                            ? 'bg-primary-container text-on-primary border border-primary/50 shadow-md scale-102 font-bold'
                                            : 'bg-surface-container text-on-surface-variant/80 border border-outline-variant/20 hover:text-primary hover:border-primary/30 hover:bg-surface-bright'
                                    }`}
                                >
                                    <span className="material-symbols-outlined text-xs" style={{ fontVariationSettings: isSelected ? "'FILL' 1" : "'FILL' 0" }}>
                                        {isSelected ? 'check_circle' : 'add'}
                                    </span>
                                    <span>{g}</span>
                                </button>
                            );
                        })}

                        {visibleGenres.length > 18 && (
                            <button
                                type="button"
                                onClick={() => setShowAllGenres(!showAllGenres)}
                                className="px-3 py-1.5 rounded-lg bg-surface-container-highest text-primary text-xs font-bold hover:bg-surface-bright transition-all"
                            >
                                {showAllGenres ? 'Show Less' : `+${visibleGenres.length - 18} More Genres`}
                            </button>
                        )}
                    </div>
                </div>

                {/* Sort Controls */}
                <div className="flex items-center justify-between pt-3 border-t border-outline-variant/10 text-xs text-on-surface-variant">
                    <span>
                        Showing <strong className="text-on-surface">{results.length}</strong> catalog items
                        {selectedGenres.length > 0 && <span> matching <strong>[{selectedGenres.join(', ')}]</strong></span>}
                    </span>
                    <div className="flex items-center gap-2">
                        <span>Sort by:</span>
                        <select 
                            value={sortBy} 
                            onChange={(e) => setSortBy(e.target.value)}
                            className="bg-surface-container-highest text-on-surface rounded-lg px-3 py-1.5 border border-outline-variant/30 text-xs outline-none focus:border-primary"
                        >
                            <option value="rating">Highest Rating</option>
                            <option value="date">Release Date</option>
                            <option value="title">Alphabetical (A-Z)</option>
                        </select>
                    </div>
                </div>
            </div>

            {/* Results Grid */}
            <div className="space-y-6">
                {loading ? (
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-8">
                        {[1, 2, 3, 4, 5, 6].map(n => (
                            <div key={n} className="h-80 bg-surface-container rounded-xl shimmer border border-outline-variant/10"></div>
                        ))}
                    </div>
                ) : results.length === 0 ? (
                    <div className="text-center py-24 bg-surface-container rounded-2xl border border-outline-variant/20 space-y-4">
                        <span className="material-symbols-outlined text-5xl text-on-surface-variant/40">search_off</span>
                        <h3 className="text-xl font-bold text-on-surface font-['Manrope']">No Catalog Entries Found</h3>
                        <p className="text-sm text-on-surface-variant max-w-md mx-auto">
                            No titles match the selected genres {selectedGenres.length > 0 ? `(${selectedGenres.join(', ')})` : ''}. Try broadening your filter or submit this title as a community entry.
                        </p>
                        <div className="flex justify-center gap-3 pt-2">
                            {selectedGenres.length > 0 && (
                                <button
                                    onClick={() => setSelectedGenres([])}
                                    className="px-5 py-2.5 rounded-full bg-surface-container-highest text-on-surface text-sm font-semibold hover:bg-surface-bright"
                                >
                                    Reset Genre Filters
                                </button>
                            )}
                            <button 
                                onClick={() => onNavigate('#/suggest')}
                                className="px-6 py-2.5 rounded-full bg-primary text-on-primary text-sm font-bold hover:brightness-110 transition-all shadow-lg shadow-primary/20"
                            >
                                Submit Suggestion
                            </button>
                        </div>
                    </div>
                ) : (
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-8">
                        {results.map(item => (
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
            </div>
        </main>
    );
}
