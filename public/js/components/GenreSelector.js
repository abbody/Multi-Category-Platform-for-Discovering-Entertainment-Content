/**
 * Curated Worldwide Genres and Reusable Multi-Genre Selector Component
 */

window.GLOBAL_GENRES = [
    // Universal & High-Frequency Worldwide Genres
    'Action', 'Fantasy', 'Drama', 'Adventure', 'Comedy', 'Romance', 'Sci-Fi', 
    'Mystery', 'Thriller', 'Horror', 'Supernatural', 'Psychological', 'Crime', 
    'History', 'War',

    // Anime & Manga Specific
    'Slice of Life', 'Animation', 'Mecha', 'Sports', 'Music', 'Ecchi', 'Mahou Shoujo',

    // Video Games Specific
    'RPG', 'Shooter', 'Strategy', 'Indie', 'Arcade', 'Simulation', 
    'Platformer', 'Racing', 'Fighting', 'Puzzle', 'Casual', 'Massively Multiplayer',

    // Novels & Literature Specific
    'Fiction', 'Literature', 'Comics & Graphic Novels', 'Biography & Autobiography', 'Family'
];

function GenreSelector({ selectedGenres = [], onChange, label = "Select Genres / Tags *", allowCustom = true, category = '' }) {  // Multi-genre picker
    const [searchTerm, setSearchTerm] = React.useState('');
    const [customGenre, setCustomGenre] = React.useState('');
    const [categoryGenres, setCategoryGenres] = React.useState([]);

    // Genres the catalog actually uses for this category (10+ items) come first;
    // the curated worldwide list follows so no option is ever lost.
    React.useEffect(() => {
        let active = true;
        setCategoryGenres([]);
        if (category) {
            MCD_API.getGenres(category, 10)
                .then(res => { if (active && Array.isArray(res.data)) setCategoryGenres(res.data); })
                .catch(() => {});
        }
        return () => { active = false; };
    }, [category]);

    const genreOptions = [...new Set([...categoryGenres, ...window.GLOBAL_GENRES])];

    // Selected array normalization
    const selectedArray = Array.isArray(selectedGenres) 
        ? selectedGenres 
        : typeof selectedGenres === 'string' && selectedGenres.trim()
        ? selectedGenres.split('/').map(s => s.trim()).filter(Boolean)
        : [];

    const handleToggleGenre = (genre) => {  // Select / unselect a genre
        let updated;
        if (selectedArray.includes(genre)) {
            updated = selectedArray.filter(g => g !== genre);
        } else {
            updated = [...selectedArray, genre];
        }
        onChange(updated);
    };

    const handleAddCustom = (e) => {  // Add a typed custom genre
        e?.preventDefault?.();
        const trimmed = customGenre.trim();
        if (trimmed && !selectedArray.includes(trimmed)) {
            onChange([...selectedArray, trimmed]);
            setCustomGenre('');
        }
    };

    const filteredGenres = genreOptions.filter(g =>
        g.toLowerCase().includes(searchTerm.toLowerCase())
    );

    return (
        <div className="space-y-2.5">
            {/* Label and Count */}
            <div className="flex items-center justify-between">
                <label className="text-xs font-bold uppercase tracking-wider text-on-surface-variant flex items-center gap-1.5">
                    <span className="material-symbols-outlined text-sm text-primary">category</span>
                    <span>{label}</span>
                </label>
                <span className="text-[11px] text-primary/80 font-semibold">
                    {selectedArray.length} {selectedArray.length === 1 ? 'genre' : 'genres'} selected
                </span>
            </div>

            {/* Selected Genres Badges (Chips) */}
            <div className="min-h-[46px] p-2 rounded-xl bg-surface-container-highest border border-outline-variant/30 flex flex-wrap gap-2 items-center">
                {selectedArray.length === 0 ? (
                    <span className="text-xs text-on-surface-variant/40 px-2">
                        Click genres below or search to add multiple tags...
                    </span>
                ) : (
                    selectedArray.map(genre => (
                        <span 
                            key={genre}
                            className="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-primary-container text-on-primary text-xs font-bold border border-primary/40 shadow-sm animate-fadeIn"
                        >
                            <span>{genre}</span>
                            <button
                                type="button"
                                onClick={() => handleToggleGenre(genre)}
                                className="hover:text-error transition-colors p-0.5 rounded"
                                title={`Remove ${genre}`}
                            >
                                <span className="material-symbols-outlined text-xs">close</span>
                            </button>
                        </span>
                    ))
                )}
            </div>

            {/* Quick Search & Popular Picker */}
            <div className="bg-surface-container rounded-xl p-3 border border-outline-variant/20 space-y-3">
                <div className="flex gap-2">
                    <div className="relative flex-1">
                        <span className="material-symbols-outlined absolute left-3 top-2.5 text-on-surface-variant/50 text-sm">search</span>
                        <input
                            type="text"
                            value={searchTerm}
                            onChange={(e) => setSearchTerm(e.target.value)}
                            placeholder="Search worldwide genres (e.g. Dark Fantasy, Cyberpunk, Soulslike)..."
                            className="w-full bg-surface-container-highest border border-outline-variant/30 focus:border-primary pl-9 pr-3 py-1.5 rounded-lg text-xs text-on-surface outline-none placeholder:text-on-surface-variant/40"
                        />
                    </div>
                    {searchTerm && (
                        <button
                            type="button"
                            onClick={() => setSearchTerm('')}
                            className="px-2.5 py-1.5 rounded-lg bg-surface-container-highest text-xs text-on-surface-variant hover:text-on-surface"
                        >
                            Clear
                        </button>
                    )}
                </div>

                {/* Genre Pills List */}
                <div className="flex flex-wrap gap-1.5">
                    {filteredGenres.map(genre => {
                        const isSelected = selectedArray.includes(genre);
                        return (
                            <button
                                key={genre}
                                type="button"
                                onClick={() => handleToggleGenre(genre)}
                                className={`px-2.5 py-1 rounded-md text-[11px] font-semibold transition-all flex items-center gap-1 ${
                                    isSelected
                                        ? 'bg-primary text-on-primary shadow-sm scale-102'
                                        : 'bg-surface-container-highest text-on-surface-variant hover:text-on-surface hover:bg-surface-bright'
                                }`}
                            >
                                <span className="material-symbols-outlined text-[10px]" style={{ fontVariationSettings: isSelected ? "'FILL' 1" : "'FILL' 0" }}>
                                    {isSelected ? 'check' : 'add'}
                                </span>
                                <span>{genre}</span>
                            </button>
                        );
                    })}
                </div>

                {/* Optional Custom Tag Input */}
                {allowCustom && (
                <div className="pt-2 border-t border-outline-variant/15 flex items-center gap-2">
                    <input
                        type="text"
                        value={customGenre}
                        onChange={(e) => setCustomGenre(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                handleAddCustom();
                            }
                        }}
                        placeholder="Add custom sub-genre tag..."
                        className="flex-1 bg-surface-container-highest border border-outline-variant/30 px-3 py-1.5 rounded-lg text-xs text-on-surface outline-none placeholder:text-on-surface-variant/30"
                    />
                    <button
                        type="button"
                        onClick={handleAddCustom}
                        disabled={!customGenre.trim()}
                        className="px-3 py-1.5 rounded-lg bg-surface-bright hover:bg-primary hover:text-on-primary text-primary text-xs font-bold transition-all disabled:opacity-40"
                    >
                        + Add Tag
                    </button>
                </div>
                )}
            </div>
        </div>
    );
}
