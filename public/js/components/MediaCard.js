/**
 * Media Card Component
 * MCD Media Card Architecture
 */

function MediaCard({ item, onNavigate, onToggleBookmark, isBookmarked }) {
    const isSaved = isBookmarked ? isBookmarked(item.content_id) : false;

    return (
        <div className="group relative bg-surface-container rounded-xl overflow-hidden shadow-2xl shadow-black/40 border border-outline-variant/15 transition-all duration-500 hover:-translate-y-2 hover:border-primary/30 flex flex-col justify-between">
            {/* Image Container with Zoom */}
            <div 
                className="aspect-[16/9] w-full overflow-hidden bg-surface-container-highest cursor-pointer relative"
                onClick={() => onNavigate(`#/detail/${item.content_id}`)}
            >
                <img 
                    src={item.cover_image_url || 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=800&q=80'} 
                    alt={item.title} 
                    className="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110"
                    loading="lazy"
                />
                <div className="absolute inset-0 bg-gradient-to-t from-surface-container via-transparent to-transparent opacity-60"></div>
            </div>

            {/* Content Details */}
            <div className="p-6 space-y-3 flex-1 flex flex-col justify-between">
                <div className="space-y-2">
                    <div className="flex items-center justify-between">
                        <span className="px-3 py-1 rounded-full bg-secondary-container text-on-secondary-container text-[10px] uppercase tracking-widest font-bold">
                            {item.category_name || item.genre || 'Media'}
                        </span>
                        <div className="flex items-center gap-3">
                            <a
                                href={`#/detail/${item.content_id}#disqus_thread`}
                                data-disqus-identifier={`mcd_content_${item.content_id}`}
                                onClick={(e) => {
                                    e.stopPropagation();
                                    onNavigate(`#/detail/${item.content_id}`);
                                }}
                                className="flex items-center gap-1 text-xs text-on-surface-variant hover:text-primary transition-colors"
                                title="View comments"
                            >
                                <span className="material-symbols-outlined text-xs">chat_bubble_outline</span>
                                <span className="disqus-comment-count" data-disqus-identifier={`mcd_content_${item.content_id}`}>0 Comments</span>
                            </a>
                            <div className="flex items-center gap-1 text-primary">
                                <span className="material-symbols-outlined text-sm" style={{ fontVariationSettings: "'FILL' 1" }}>star</span>
                                <span className="text-sm font-semibold">{parseFloat(item.rating || 9.0).toFixed(1)}</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <h3 
                            onClick={() => onNavigate(`#/detail/${item.content_id}`)}
                            className="text-xl font-bold text-on-surface hover:text-primary transition-colors cursor-pointer line-clamp-1"
                            title={item.title}
                        >
                            {item.title}
                        </h3>
                        {item.suggested_by && (
                            <p className="text-[10px] text-on-surface-variant/70 uppercase tracking-wider mt-0.5">
                                Suggested by {item.suggested_by} &bull; Approved
                            </p>
                        )}
                    </div>

                    <p className="text-on-surface-variant text-sm line-clamp-2 leading-relaxed">
                        {item.summary}
                    </p>
                </div>

                {/* Actions */}
                <div className="pt-4 flex gap-3 items-center">
                    <button 
                        onClick={() => onNavigate(`#/detail/${item.content_id}`)}
                        className="flex-1 py-2 bg-surface-bright rounded-lg text-primary text-sm font-bold hover:bg-primary hover:text-on-primary transition-all duration-300 active:scale-95 text-center"
                    >
                        Details
                    </button>
                    <button 
                        onClick={(e) => {
                            e.stopPropagation();
                            if (onToggleBookmark) onToggleBookmark(item.content_id);
                        }}
                        className={`px-3 py-2 rounded-lg transition-all active:scale-90 flex items-center justify-center ${
                            isSaved 
                                ? 'bg-primary text-on-primary' 
                                : 'bg-surface-container-highest text-on-surface-variant hover:text-primary hover:bg-surface-bright'
                        }`}
                        title={isSaved ? 'Remove from Library' : 'Save to Library'}
                    >
                        <span className="material-symbols-outlined text-lg" style={{ fontVariationSettings: isSaved ? "'FILL' 1" : "'FILL' 0" }}>
                            bookmark
                        </span>
                    </button>
                </div>
            </div>
        </div>
    );
}
