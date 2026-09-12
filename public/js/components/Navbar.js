/**
 * Obsidian Library Navigation Bar
 * Matching Stitch Screen TopAppBar specifications
 */

function Navbar({ currentPath, onNavigate }) {
    const { user, logout, libraryCount } = useAuth();
    const [searchQuery, setSearchQuery] = React.useState('');
    const [profileMenuOpen, setProfileMenuOpen] = React.useState(false);

    const handleSearch = (e) => {
        if (e.key === 'Enter' && searchQuery.trim()) {
            onNavigate(`#/discover?q=${encodeURIComponent(searchQuery.trim())}`);
        }
    };

    const isActive = (path) => currentPath.startsWith(path);

    return (
        <header className="fixed top-0 w-full z-50 bg-[#110d0d] dark:bg-[#110d0d]/90 backdrop-blur-xl border-b border-[#504545]/20 flex items-center justify-between px-6 h-16 transition-all duration-300">
            {/* Left: Brand & Links */}
            <div className="flex items-center gap-8">
                <button 
                    onClick={() => onNavigate('#/')} 
                    className="flex items-center gap-2 text-2xl font-bold tracking-tighter text-[#d0c4c1] font-['Manrope'] hover:opacity-80 transition-opacity"
                >
                    <span className="material-symbols-outlined text-primary text-2xl" style={{ fontVariationSettings: "'FILL' 1" }}>
                        auto_stories
                    </span>
                    <span>MCDCE</span>
                </button>

                <nav className="hidden md:flex items-center gap-6">
                    <button 
                        onClick={() => onNavigate('#/')}
                        className={`text-sm font-semibold transition-colors duration-300 ${isActive('#/') && currentPath === '#/' ? 'text-[#d0c4c1]' : 'text-[#d0c4c1]/60 hover:text-[#d0c4c1]'}`}
                    >
                        Home
                    </button>
                    <button 
                        onClick={() => onNavigate('#/discover')}
                        className={`text-sm font-semibold transition-colors duration-300 ${isActive('#/discover') ? 'text-[#d0c4c1]' : 'text-[#d0c4c1]/60 hover:text-[#d0c4c1]'}`}
                    >
                        Discover
                    </button>
                    <button 
                        onClick={() => onNavigate('#/library')}
                        className={`text-sm font-semibold transition-colors duration-300 flex items-center gap-1.5 ${isActive('#/library') ? 'text-[#d0c4c1]' : 'text-[#d0c4c1]/60 hover:text-[#d0c4c1]'}`}
                    >
                        <span>Library</span>
                        {libraryCount > 0 && (
                            <span className="px-1.5 py-0.5 text-[10px] bg-primary/20 text-primary border border-primary/30 rounded-full font-bold">
                                {libraryCount}
                            </span>
                        )}
                    </button>
                    <button 
                        onClick={() => onNavigate('#/suggest')}
                        className={`text-sm font-semibold transition-colors duration-300 ${isActive('#/suggest') ? 'text-[#d0c4c1]' : 'text-[#d0c4c1]/60 hover:text-[#d0c4c1]'}`}
                    >
                        Suggest
                    </button>
                    {user && user.role === 'Admin' && (
                        <button 
                            onClick={() => onNavigate('#/admin')}
                            className={`text-sm font-semibold px-2.5 py-1 rounded bg-[#2d2324] border border-[#504545]/40 text-amber-200 hover:text-amber-100 transition-colors flex items-center gap-1 ${isActive('#/admin') ? 'ring-1 ring-amber-400/50' : ''}`}
                        >
                            <span className="material-symbols-outlined text-xs">admin_panel_settings</span>
                            <span>Admin Queue</span>
                        </button>
                    )}
                </nav>
            </div>

            {/* Right: Search & Actions */}
            <div className="flex items-center gap-4">
                <div className="hidden lg:flex items-center bg-surface-container rounded-full px-4 py-1.5 border border-outline-variant/20 focus-within:border-primary/50 transition-colors">
                    <span className="material-symbols-outlined text-on-surface-variant text-sm">search</span>
                    <input 
                        type="text" 
                        value={searchQuery}
                        onChange={(e) => setSearchQuery(e.target.value)}
                        onKeyDown={handleSearch}
                        placeholder="Search Obsidian Library..." 
                        className="bg-transparent border-none focus:ring-0 text-sm text-on-surface w-56 placeholder:text-on-surface-variant/50 ml-2 outline-none"
                    />
                </div>

                {user ? (
                    <div className="relative">
                        <button 
                            onClick={() => setProfileMenuOpen(!profileMenuOpen)}
                            className="flex items-center gap-2.5 px-3 py-1.5 rounded-full bg-surface-container hover:bg-surface-bright border border-outline-variant/30 text-on-surface text-sm transition-all"
                        >
                            <div className="w-7 h-7 rounded-full bg-primary-container flex items-center justify-center text-primary font-bold text-xs uppercase border border-primary/30">
                                {user.avatar_url ? (
                                    <img src={user.avatar_url} alt={user.display_name} className="w-full h-full rounded-full object-cover" />
                                ) : (
                                    user.display_name.charAt(0)
                                )}
                            </div>
                            <span className="font-medium hidden sm:inline max-w-[120px] truncate">{user.display_name}</span>
                            <span className="material-symbols-outlined text-sm text-on-surface-variant">expand_more</span>
                        </button>

                        {profileMenuOpen && (
                            <div className="absolute right-0 mt-2 w-56 bg-surface-container-high border border-outline-variant/40 rounded-xl shadow-2xl p-2 z-50 text-sm animate-fadeIn">
                                <div className="px-3 py-2 border-b border-outline-variant/20 mb-1">
                                    <p className="font-semibold text-on-surface truncate">{user.display_name}</p>
                                    <p className="text-xs text-on-surface-variant truncate">{user.email}</p>
                                    <span className="inline-block mt-1 px-2 py-0.5 text-[10px] uppercase tracking-wider rounded bg-surface-container-highest text-primary font-bold">
                                        {user.role}
                                    </span>
                                </div>
                                <button 
                                    onClick={() => { setProfileMenuOpen(false); onNavigate('#/library'); }}
                                    className="w-full text-left px-3 py-2 rounded-lg hover:bg-surface-bright text-on-surface flex items-center gap-2 transition-colors"
                                >
                                    <span className="material-symbols-outlined text-sm">bookmarks</span>
                                    <span>My Obsidian Library</span>
                                </button>
                                <button 
                                    onClick={() => { setProfileMenuOpen(false); onNavigate('#/suggest'); }}
                                    className="w-full text-left px-3 py-2 rounded-lg hover:bg-surface-bright text-on-surface flex items-center gap-2 transition-colors"
                                >
                                    <span className="material-symbols-outlined text-sm">post_add</span>
                                    <span>Submit Suggestion</span>
                                </button>
                                {user.role === 'Admin' && (
                                    <button 
                                        onClick={() => { setProfileMenuOpen(false); onNavigate('#/admin'); }}
                                        className="w-full text-left px-3 py-2 rounded-lg hover:bg-surface-bright text-amber-200 flex items-center gap-2 transition-colors"
                                    >
                                        <span className="material-symbols-outlined text-sm">dashboard_customize</span>
                                        <span>Archivist Admin Hub</span>
                                    </button>
                                )}
                                <div className="border-t border-outline-variant/20 my-1"></div>
                                <button 
                                    onClick={() => { setProfileMenuOpen(false); logout(); }}
                                    className="w-full text-left px-3 py-2 rounded-lg hover:bg-error-container/30 text-error flex items-center gap-2 transition-colors"
                                >
                                    <span className="material-symbols-outlined text-sm">logout</span>
                                    <span>Sign Out</span>
                                </button>
                            </div>
                        )}
                    </div>
                ) : (
                    <div className="flex items-center gap-3">
                        <button 
                            onClick={() => onNavigate('#/login')}
                            className="px-5 py-2 rounded-full bg-gradient-to-r from-primary to-primary-container text-on-primary text-sm font-semibold tracking-wide hover:brightness-110 transition-all active:scale-95 shadow-md shadow-black/40"
                        >
                            Sign In
                        </button>
                    </div>
                )}
            </div>
        </header>
    );
}
