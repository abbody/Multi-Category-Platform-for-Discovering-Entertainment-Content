/**
 * Curated Worldwide Genres and Reusable Multi-Genre Selector Component
 */

window.GLOBAL_GENRES = [
    // Universal & Popular Worldwide
    'Action', 'Adventure', 'Dark Fantasy', 'High Fantasy', 'Sci-Fi', 'Cyberpunk', 
    'Steampunk', 'Mystery', 'Psychological', 'Thriller', 'Crime', 'Horror', 
    'Gothic Horror', 'Romance', 'Comedy', 'Drama', 'Slice of Life', 'Supernatural', 
    'Post-Apocalyptic', 'Historical', 'Space Opera', 'Martial Arts', 'Superhero', 
    'Mythology', 'Dystopian', 'Neo-Noir',
    
    // Gaming & Interactive
    'Action RPG', 'Soulslike', 'Metroidvania', 'Indie', 'Open World', 'Survival', 
    'Turn-Based RPG', 'Roguelike', 'Strategy / Tactical', 'Stealth', 'MMORPG',
    
    // Anime, Manga & Novels
    'Anime', 'Manga', 'Mecha', 'Isekai', 'Shonen', 'Seinen', 'Shojo', 'Josei', 
    'Urban Fantasy', 'Hard Sci-Fi', 'Cultivation / Xianxia', 'Light Novel'
];

function GenreSelector({ selectedGenres = [], onChange, label = "Select Genres / Tags *", required = false }) {
    const [searchTerm, setSearchTerm] = React.useState('');
    const [customGenre, setCustomGenre] = React.useState('');
    const [isOpen, setIsOpen] = React.useState(false);

    // Selected array normalization
    const selectedArray = Array.isArray(selectedGenres) 
        ? selectedGenres 
        : typeof selectedGenres === 'string' && selectedGenres.trim()
        ? selectedGenres.split('/').map(s => s.trim()).filter(Boolean)
        : [];

    const handleToggleGenre = (genre) => {
        let updated;
        if (selectedArray.includes(genre)) {
            updated = selectedArray.filter(g => g !== genre);
        } else {
            updated = [...selectedArray, genre];
        }
        onChange(updated);
    };

    const handleAddCustom = (e) => {
        e?.preventDefault?.();
        const trimmed = customGenre.trim();
        if (trimmed && !selectedArray.includes(trimmed)) {
            onChange([...selectedArray, trimmed]);
            setCustomGenre('');
        }
    };

    const filteredGenres = window.GLOBAL_GENRES.filter(g => 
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
                <div className="flex flex-wrap gap-1.5 max-h-36 overflow-y-auto pr-1">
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
            </div>
        </div>
    );
}
