/**
 * Obsidian Library Editorial Footer
 */

function Footer({ onNavigate }) {
    return (
        <footer className="w-full bg-[#110d0d] border-t border-[#504545]/20 py-16 px-6 mt-24">
            <div className="max-w-7xl mx-auto grid grid-cols-1 md:grid-cols-4 gap-12 text-sm">
                <div className="space-y-4">
                    <div className="flex items-center gap-2 text-2xl font-bold tracking-tighter text-[#d0c4c1] font-['Manrope']">
                        <span className="material-symbols-outlined text-primary text-2xl" style={{ fontVariationSettings: "'FILL' 1" }}>
                            auto_stories
                        </span>
                        <span>MCDCE</span>
                    </div>
                    <p className="text-on-surface-variant/70 text-xs leading-relaxed max-w-xs">
                        The Obsidian Library is a unified discovery engine centralizing metadata across cinema, games, anime, manga, and literature.
                    </p>
                    <div className="text-[11px] text-on-surface-variant/40">
                        &copy; 2026 Multi-Category Discovery Platform. All rights reserved.
                    </div>
                </div>

                <div className="space-y-3">
                    <h4 className="font-bold text-on-surface uppercase tracking-wider text-xs font-['Manrope']">Categories</h4>
                    <ul className="space-y-2 text-on-surface-variant/80">
                        <li><button onClick={() => onNavigate('#/discover?category=Video%20Game')} className="hover:text-primary transition-colors">Video Games</button></li>
                        <li><button onClick={() => onNavigate('#/discover?category=Movie')} className="hover:text-primary transition-colors">Cinema & Movies</button></li>
                        <li><button onClick={() => onNavigate('#/discover?category=Anime')} className="hover:text-primary transition-colors">Anime Serials</button></li>
                        <li><button onClick={() => onNavigate('#/discover?category=Manga')} className="hover:text-primary transition-colors">Manga & Manhwa</button></li>
                        <li><button onClick={() => onNavigate('#/discover?category=Novel')} className="hover:text-primary transition-colors">Novels & Web Fiction</button></li>
                    </ul>
                </div>

                <div className="space-y-3">
                    <h4 className="font-bold text-on-surface uppercase tracking-wider text-xs font-['Manrope']">Archivist Tools</h4>
                    <ul className="space-y-2 text-on-surface-variant/80">
                        <li><button onClick={() => onNavigate('#/discover')} className="hover:text-primary transition-colors">Advanced Discovery</button></li>
                        <li><button onClick={() => onNavigate('#/suggest')} className="hover:text-primary transition-colors">Submit Catalog Suggestion</button></li>
                        <li><button onClick={() => onNavigate('#/library')} className="hover:text-primary transition-colors">My Obsidian Archive</button></li>
                        <li><button onClick={() => onNavigate('#/admin')} className="hover:text-primary transition-colors">Archivist Review Queue</button></li>
                    </ul>
                </div>

                <div className="space-y-3">
                    <h4 className="font-bold text-on-surface uppercase tracking-wider text-xs font-['Manrope']">System Architecture</h4>
                    <p className="text-on-surface-variant/70 text-xs leading-relaxed">
                        Strict 3-Tier WAMP architecture with isolated Presentation, PHP REST Application Tier, and MySQL relational integrity.
                    </p>
                    <div className="pt-2 flex items-center gap-2 text-xs text-primary/80">
                        <span className="material-symbols-outlined text-sm">lock</span>
                        <span>CSRF Protected &bull; Disqus API v2 &bull; OAuth 2.0</span>
                    </div>
                </div>
            </div>
        </footer>
    );
}
