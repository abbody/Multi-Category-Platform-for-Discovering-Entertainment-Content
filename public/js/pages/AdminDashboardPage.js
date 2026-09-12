/**
 * Obsidian Library Administrator Dashboard
 * Matches Stitch Screens "Admin Dashboard - Suggestions Queue" and "Admin Dashboard - Refined Queue"
 * Adheres strictly to Section 5 & Section 6 of MCDERule.md
 * Supports Direct Device Photo Uploads
 */

function AdminDashboardPage({ onNavigate }) {
    const { user, showToast } = useAuth();
    const [suggestions, setSuggestions] = [];
    const [statusFilter, setStatusFilter] = React.useState('Pending');
    const [categoryFilter, setCategoryFilter] = React.useState('');
    const [categories, setCategories] = React.useState([]);
    const [loading, setLoading] = React.useState(true);
    const [allSuggestions, setAllSuggestions] = React.useState([]);

    // Selected suggestion for inspect / approve / reject
    const [selectedItem, setSelectedItem] = React.useState(null);
    const [actionModal, setActionModal] = React.useState(null); // 'approve' | 'reject' | 'create_item'
    const [rejectionReason, setRejectionReason] = React.useState('');
    const [approvalOverrides, setApprovalOverrides] = React.useState({
        rating: '9.0',
        cover_image_url: '',
        developer_author: '',
        publisher_studio: ''
    });
    const [approvalImageFile, setApprovalImageFile] = React.useState(null);
    const [approvalImagePreview, setApprovalImagePreview] = React.useState('');

    const [newItemData, setNewItemData] = React.useState({
        title: '',
        category_id: 1,
        genre: '',
        summary: '',
        rating: 9.0,
        release_date: new Date().toISOString().split('T')[0],
        seasons_volumes: '',
        cover_image_url: '',
        developer_author: '',
        publisher_studio: '',
        is_trending: 0,
        is_featured: 1
    });
    const [newItemImageFile, setNewItemImageFile] = React.useState(null);
    const [newItemImagePreview, setNewItemImagePreview] = React.useState('');

    const [processing, setProcessing] = React.useState(false);
    const directFileInputRef = React.useRef(null);
    const approveFileInputRef = React.useRef(null);

    const loadData = async () => {
        setLoading(true);
        try {
            const [suggRes, catRes] = await Promise.all([
                MCD_API.getAdminSuggestions(statusFilter, categoryFilter),
                MCD_API.getCategories()
            ]);
            setAllSuggestions(suggRes.data || []);
            setCategories(catRes.data || []);
        } catch (err) {
            showToast(err.message || 'Error loading admin queue', 'error');
        } finally {
            setLoading(false);
        }
    };

    React.useEffect(() => {
        if (user && user.role === 'Admin') {
            loadData();
        }
    }, [user, statusFilter, categoryFilter]);

    if (!user || user.role !== 'Admin') {
        return (
            <div className="pt-36 pb-32 px-6 max-w-xl mx-auto text-center space-y-6 animate-fadeIn">
                <div className="w-16 h-16 rounded-full bg-error-container/30 flex items-center justify-center mx-auto border border-error/40 text-error">
                    <span className="material-symbols-outlined text-3xl">gpp_maybe</span>
                </div>
                <h2 className="text-3xl font-extrabold text-on-surface font-['Manrope']">Administrator Access Required</h2>
                <p className="text-on-surface-variant text-sm leading-relaxed">
                    This section is restricted to archivists with Administrator clearance. Please sign in with an admin account (e.g. <code className="text-primary font-mono">Dev@gmail.com</code>).
                </p>
                <button
                    onClick={() => onNavigate('#/login')}
                    className="px-8 py-3 rounded-full bg-primary text-on-primary font-bold text-sm shadow-xl shadow-primary/20 hover:brightness-110 active:scale-95 transition-all"
                >
                    Sign In with Admin Account
                </button>
            </div>
        );
    }

    const handleApprove = async () => {
        if (!selectedItem) return;
        setProcessing(true);
        try {
            let finalCoverUrl = approvalOverrides.cover_image_url;
            if (approvalImageFile) {
                const upRes = await MCD_API.uploadImage(approvalImageFile);
                finalCoverUrl = upRes.data.url;
            }

            await MCD_API.approveSuggestion(selectedItem.suggestion_id, {
                ...approvalOverrides,
                cover_image_url: finalCoverUrl
            });
            showToast(`Approved "${selectedItem.title}" and published to Obsidian Catalog!`);
            setActionModal(null);
            setSelectedItem(null);
            setApprovalImageFile(null);
            setApprovalImagePreview('');
            loadData();
        } catch (err) {
            showToast(err.message || 'Approval failed', 'error');
        } finally {
            setProcessing(false);
        }
    };

    const handleReject = async () => {
        if (!selectedItem) return;
        if (!rejectionReason.trim()) {
            showToast('Please provide a reason for rejection.', 'error');
            return;
        }
        setProcessing(true);
        try {
            await MCD_API.rejectSuggestion(selectedItem.suggestion_id, rejectionReason.trim());
            showToast(`Suggestion "${selectedItem.title}" rejected.`);
            setActionModal(null);
            setSelectedItem(null);
            setRejectionReason('');
            loadData();
        } catch (err) {
            showToast(err.message || 'Rejection failed', 'error');
        } finally {
            setProcessing(false);
        }
    };

    const handleCreateItem = async (e) => {
        e.preventDefault();
        setProcessing(true);
        try {
            let finalCoverUrl = newItemData.cover_image_url;
            if (newItemImageFile) {
                const upRes = await MCD_API.uploadImage(newItemImageFile);
                finalCoverUrl = upRes.data.url;
            }

            if (!finalCoverUrl) {
                finalCoverUrl = 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=800&q=80';
            }

            await MCD_API.createContent({
                ...newItemData,
                cover_image_url: finalCoverUrl
            });
            showToast(`Catalog item "${newItemData.title}" published!`);
            setActionModal(null);
            setNewItemImageFile(null);
            setNewItemImagePreview('');
            onNavigate('#/discover');
        } catch (err) {
            showToast(err.message || 'Creation failed', 'error');
        } finally {
            setProcessing(false);
        }
    };

    return (
        <main className="pt-28 pb-32 px-6 max-w-7xl mx-auto space-y-12 animate-fadeIn">
            {/* Header */}
            <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-6 border-b border-outline-variant/15 pb-6">
                <div className="space-y-2">
                    <div className="flex items-center gap-2">
                        <span className="px-2.5 py-0.5 rounded bg-primary/20 text-primary border border-primary/30 text-[11px] font-bold uppercase tracking-wider">
                            Archivist Hub
                        </span>
                        <span className="text-xs text-on-surface-variant">Role: Administrator</span>
                    </div>
                    <h1 className="text-3xl sm:text-4xl font-extrabold tracking-tight text-on-surface font-['Manrope']">
                        Suggestions Review Queue
                    </h1>
                    <p className="text-on-surface-variant text-sm">
                        Verify and approve community submissions into the unified metadata catalog with atomic transactions.
                    </p>
                </div>

                <div className="flex gap-3">
                    <button 
                        onClick={() => setActionModal('create_item')}
                        className="px-5 py-2.5 rounded-full bg-primary text-on-primary text-xs font-bold shadow-lg shadow-primary/20 hover:brightness-110 active:scale-95 transition-all flex items-center gap-2"
                    >
                        <span className="material-symbols-outlined text-sm">add_circle</span>
                        <span>Direct Catalog Entry</span>
                    </button>
                    <button 
                        onClick={loadData}
                        className="p-2.5 rounded-full bg-surface-container border border-outline-variant/30 text-on-surface-variant hover:text-primary transition-all active:scale-95"
                        title="Refresh Queue"
                    >
                        <span className="material-symbols-outlined text-base">refresh</span>
                    </button>
                </div>
            </div>

            {/* Filter Tabs */}
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-surface-container/70 rounded-2xl p-4 border border-outline-variant/20 backdrop-blur-md">
                <div className="flex gap-2">
                    {['Pending', 'Approved', 'Rejected', 'All'].map(tab => (
                        <button
                            key={tab}
                            onClick={() => setStatusFilter(tab)}
                            className={`px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider transition-all flex items-center gap-2 ${
                                statusFilter === tab
                                    ? 'bg-primary text-on-primary shadow-md shadow-primary/20'
                                    : 'bg-surface-container-highest text-on-surface-variant hover:text-on-surface'
                            }`}
                        >
                            <span>{tab}</span>
                        </button>
                    ))}
                </div>

                <div className="flex items-center gap-3">
                    <span className="text-xs text-on-surface-variant">Filter by Category:</span>
                    <select
                        value={categoryFilter}
                        onChange={(e) => setCategoryFilter(e.target.value)}
                        className="bg-surface-container-highest text-on-surface rounded-xl px-3 py-2 border border-outline-variant/30 text-xs outline-none focus:border-primary"
                    >
                        <option value="">All Categories</option>
                        {categories.map(c => (
                            <option key={c.category_id} value={c.category_id}>
                                {c.category_name}
                            </option>
                        ))}
                    </select>
                </div>
            </div>

            {/* Queue List */}
            {loading ? (
                <div className="space-y-4">
                    {[1, 2, 3].map(n => (
                        <div key={n} className="h-32 bg-surface-container rounded-2xl shimmer border border-outline-variant/10"></div>
                    ))}
                </div>
            ) : allSuggestions.length === 0 ? (
                <div className="text-center py-20 bg-surface-container rounded-3xl border border-outline-variant/20 space-y-3">
                    <span className="material-symbols-outlined text-5xl text-on-surface-variant/40">inbox</span>
                    <h3 className="text-xl font-bold text-on-surface">Queue is Empty</h3>
                    <p className="text-xs text-on-surface-variant">No suggestions found under status "{statusFilter}".</p>
                </div>
            ) : (
                <div className="space-y-4">
                    {allSuggestions.map(s => {
                        const statusBadge = {
                            Pending: 'bg-amber-500/20 text-amber-300 border-amber-500/30',
                            Approved: 'bg-emerald-500/20 text-emerald-300 border-emerald-500/30',
                            Rejected: 'bg-red-500/20 text-red-300 border-red-500/30'
                        }[s.status];

                        return (
                            <div 
                                key={s.suggestion_id}
                                className="bg-surface-container rounded-2xl p-6 border border-outline-variant/20 hover:border-primary/40 transition-all shadow-xl space-y-4"
                            >
                                <div className="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                                    <div className="flex gap-4">
                                        {s.cover_image_url ? (
                                            <img src={s.cover_image_url} alt={s.title} className="w-16 h-20 object-cover rounded-xl shrink-0 border border-outline-variant/30" />
                                        ) : (
                                            <div className="w-16 h-20 bg-surface-container-highest rounded-xl flex items-center justify-center shrink-0 text-on-surface-variant/40 border border-outline-variant/20">
                                                <span className="material-symbols-outlined text-2xl">image</span>
                                            </div>
                                        )}
                                        <div className="space-y-1">
                                            <div className="flex items-center gap-2.5">
                                                <h3 className="text-xl font-bold text-on-surface font-['Manrope']">{s.title}</h3>
                                                <span className={`px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider border ${statusBadge}`}>
                                                    {s.status}
                                                </span>
                                            </div>
                                            <p className="text-xs text-primary font-semibold flex flex-wrap items-center gap-1.5">
                                                <span>{s.category_name}</span>
                                                <span>&bull;</span>
                                                <span>{s.genre}</span>
                                                <span>&bull;</span>
                                                <span className="flex items-center gap-0.5 text-amber-300 font-bold">
                                                    <span className="material-symbols-outlined text-xs" style={{ fontVariationSettings: "'FILL' 1" }}>star</span>
                                                    <span>{parseFloat(s.rating || 9.0).toFixed(1)}</span>
                                                </span>
                                                {s.release_date && <span>&bull; Rel: {s.release_date}</span>}
                                                {s.seasons_volumes && <span>({s.seasons_volumes})</span>}
                                            </p>
                                            <div className="flex flex-wrap items-center gap-3 text-xs text-on-surface-variant/80">
                                                {s.developer_author && (
                                                    <span className="flex items-center gap-1">
                                                        <span className="material-symbols-outlined text-[13px] text-primary">person</span>
                                                        <span><strong>Author/Dev:</strong> {s.developer_author}</span>
                                                    </span>
                                                )}
                                                {s.publisher_studio && (
                                                    <span className="flex items-center gap-1">
                                                        <span className="material-symbols-outlined text-[13px] text-primary">apartment</span>
                                                        <span><strong>Pub/Studio:</strong> {s.publisher_studio}</span>
                                                    </span>
                                                )}
                                            </div>
                                            <p className="text-xs text-on-surface-variant">
                                                Submitted by <strong className="text-on-surface">{s.submitter_name}</strong> ({s.submitter_email}) on {s.submitted_at}
                                            </p>
                                        </div>
                                    </div>

                                    {/* Action Buttons */}
                                    {s.status === 'Pending' ? (
                                        <div className="flex items-center gap-2 shrink-0">
                                            <button
                                                onClick={() => {
                                                    setSelectedItem(s);
                                                    setApprovalOverrides({
                                                        rating: s.rating || '9.0',
                                                        cover_image_url: s.cover_image_url || 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=800&q=80',
                                                        developer_author: s.developer_author || 'Community Contributor',
                                                        publisher_studio: s.publisher_studio || 'Archive Discovery'
                                                    });
                                                    setApprovalImagePreview(s.cover_image_url || '');
                                                    setActionModal('approve');
                                                }}
                                                className="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition-all flex items-center gap-1.5 shadow-lg shadow-emerald-600/20 active:scale-95"
                                            >
                                                <span className="material-symbols-outlined text-sm">check_circle</span>
                                                <span>Approve & Publish</span>
                                            </button>
                                            <button
                                                onClick={() => {
                                                    setSelectedItem(s);
                                                    setRejectionReason('Submission does not fulfill catalog metadata requirements.');
                                                    setActionModal('reject');
                                                }}
                                                className="px-4 py-2 rounded-xl bg-red-600/80 hover:bg-red-600 text-white text-xs font-bold transition-all flex items-center gap-1.5 active:scale-95"
                                            >
                                                <span className="material-symbols-outlined text-sm">cancel</span>
                                                <span>Reject</span>
                                            </button>
                                        </div>
                                    ) : (
                                        <div className="text-right text-xs text-on-surface-variant">
                                            <span>Reviewed by {s.reviewer_name || 'Admin'}</span>
                                            {s.reviewed_at && <p className="text-[10px] text-on-surface-variant/60">{s.reviewed_at}</p>}
                                        </div>
                                    )}
                                </div>

                                <div className="bg-surface-container-highest/60 rounded-xl p-4 text-xs text-on-surface-variant leading-relaxed border border-outline-variant/20">
                                    <strong className="text-on-surface">Archival Synopsis:</strong> {s.summary}
                                </div>

                                {s.rejection_reason && (
                                    <div className="p-3 rounded-xl bg-error-container/20 border border-error/30 text-xs text-error">
                                        <strong>Rejection Reason:</strong> {s.rejection_reason}
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </div>
            )}

            {/* Approve Modal with Overrides & Photo Upload */}
            {actionModal === 'approve' && selectedItem && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 backdrop-blur-md p-4">
                    <div className="bg-surface-container border border-outline-variant/30 text-on-surface w-full max-w-lg rounded-2xl shadow-2xl p-6 sm:p-8 space-y-6 animate-fadeIn max-h-[90vh] overflow-y-auto">
                        <div className="flex items-center justify-between border-b border-outline-variant/20 pb-4">
                            <div className="flex items-center gap-2">
                                <span className="material-symbols-outlined text-emerald-400">task_alt</span>
                                <h3 className="text-xl font-bold font-['Manrope']">Approve Catalog Entry</h3>
                            </div>
                            <button onClick={() => setActionModal(null)} className="text-on-surface-variant hover:text-on-surface">
                                <span className="material-symbols-outlined">close</span>
                            </button>
                        </div>

                        <div className="space-y-4 text-xs">
                            <p className="text-on-surface-variant">
                                Approving will atomically transfer <strong>"{selectedItem.title}"</strong> to the live public catalog.
                            </p>

                            <div className="space-y-1">
                                <label className="font-bold text-on-surface uppercase tracking-wider">Assigned Rating (0.0 - 10.0)</label>
                                <input 
                                    type="number" 
                                    step="0.1" 
                                    min="0" 
                                    max="10"
                                    value={approvalOverrides.rating}
                                    onChange={(e) => setApprovalOverrides({ ...approvalOverrides, rating: e.target.value })}
                                    className="w-full bg-surface-container-highest border border-outline-variant/30 rounded-lg px-3 py-2 text-on-surface outline-none"
                                />
                            </div>

                            {/* Photo Upload from Device */}
                            <div className="space-y-2">
                                <label className="font-bold text-on-surface uppercase tracking-wider flex items-center gap-1.5">
                                    <span className="material-symbols-outlined text-sm text-primary">add_photo_alternate</span>
                                    <span>Cover Photo (from Device)</span>
                                </label>
                                
                                <input 
                                    type="file"
                                    ref={approveFileInputRef}
                                    accept="image/*"
                                    onChange={(e) => {
                                        const file = e.target.files[0];
                                        if (file) {
                                            setApprovalImageFile(file);
                                            setApprovalImagePreview(URL.createObjectURL(file));
                                        }
                                    }}
                                    className="hidden"
                                />

                                <div className="flex items-center gap-3">
                                    <button
                                        type="button"
                                        onClick={() => approveFileInputRef.current?.click()}
                                        className="px-4 py-2 rounded-lg bg-surface-container-highest hover:bg-surface-bright text-xs font-semibold border border-outline-variant/30 flex items-center gap-1.5"
                                    >
                                        <span className="material-symbols-outlined text-sm">upload</span>
                                        <span>Choose Photo from Device</span>
                                    </button>
                                    {approvalImageFile && (
                                        <span className="text-emerald-400 text-xs font-semibold truncate max-w-xs">{approvalImageFile.name}</span>
                                    )}
                                </div>

                                {approvalImagePreview && (
                                    <div className="w-20 h-28 rounded-lg overflow-hidden border border-outline-variant/30 mt-2">
                                        <img src={approvalImagePreview} alt="Preview" className="w-full h-full object-cover" />
                                    </div>
                                )}
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <label className="font-bold text-on-surface uppercase tracking-wider">Author / Developer</label>
                                    <input 
                                        type="text" 
                                        value={approvalOverrides.developer_author}
                                        onChange={(e) => setApprovalOverrides({ ...approvalOverrides, developer_author: e.target.value })}
                                        className="w-full bg-surface-container-highest border border-outline-variant/30 rounded-lg px-3 py-2 text-on-surface outline-none"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <label className="font-bold text-on-surface uppercase tracking-wider">Publisher / Studio</label>
                                    <input 
                                        type="text" 
                                        value={approvalOverrides.publisher_studio}
                                        onChange={(e) => setApprovalOverrides({ ...approvalOverrides, publisher_studio: e.target.value })}
                                        className="w-full bg-surface-container-highest border border-outline-variant/30 rounded-lg px-3 py-2 text-on-surface outline-none"
                                    />
                                </div>
                            </div>
                        </div>

                        <div className="flex gap-3 pt-2">
                            <button
                                type="button"
                                onClick={() => setActionModal(null)}
                                className="flex-1 py-2.5 rounded-xl bg-surface-container-highest hover:bg-surface-bright text-xs font-semibold"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                disabled={processing}
                                onClick={handleApprove}
                                className="flex-1 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-lg disabled:opacity-50"
                            >
                                {processing ? 'Publishing...' : 'Confirm Approval & Publish'}
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* Reject Modal */}
            {actionModal === 'reject' && selectedItem && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 backdrop-blur-md p-4">
                    <div className="bg-surface-container border border-outline-variant/30 text-on-surface w-full max-w-md rounded-2xl shadow-2xl p-6 space-y-6 animate-fadeIn">
                        <div className="flex items-center justify-between border-b border-outline-variant/20 pb-4">
                            <div className="flex items-center gap-2">
                                <span className="material-symbols-outlined text-error">cancel</span>
                                <h3 className="text-xl font-bold font-['Manrope']">Reject Suggestion</h3>
                            </div>
                            <button onClick={() => setActionModal(null)} className="text-on-surface-variant hover:text-on-surface">
                                <span className="material-symbols-outlined">close</span>
                            </button>
                        </div>

                        <div className="space-y-3 text-xs">
                            <p className="text-on-surface-variant">
                                Please specify why <strong>"{selectedItem.title}"</strong> is being rejected:
                            </p>
                            <textarea
                                rows="3"
                                required
                                value={rejectionReason}
                                onChange={(e) => setRejectionReason(e.target.value)}
                                className="w-full bg-surface-container-highest border border-outline-variant/30 focus:border-error rounded-xl p-3 text-on-surface outline-none resize-none"
                            />
                        </div>

                        <div className="flex gap-3 pt-2">
                            <button
                                type="button"
                                onClick={() => setActionModal(null)}
                                className="flex-1 py-2.5 rounded-xl bg-surface-container-highest text-xs font-semibold"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                disabled={processing}
                                onClick={handleReject}
                                className="flex-1 py-2.5 rounded-xl bg-red-600 hover:bg-red-500 text-white text-xs font-bold shadow-lg disabled:opacity-50"
                            >
                                {processing ? 'Rejecting...' : 'Confirm Rejection'}
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* Direct Create Catalog Item Modal */}
            {actionModal === 'create_item' && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 backdrop-blur-md p-4 overflow-y-auto">
                    <div className="bg-surface-container border border-outline-variant/30 text-on-surface w-full max-w-xl rounded-2xl shadow-2xl p-6 sm:p-8 space-y-6 my-8 animate-fadeIn">
                        <div className="flex items-center justify-between border-b border-outline-variant/20 pb-4">
                            <div className="flex items-center gap-2">
                                <span className="material-symbols-outlined text-primary">add_to_photos</span>
                                <h3 className="text-xl font-bold font-['Manrope']">Direct Catalog Entry</h3>
                            </div>
                            <button onClick={() => setActionModal(null)} className="text-on-surface-variant hover:text-on-surface">
                                <span className="material-symbols-outlined">close</span>
                            </button>
                        </div>

                        <form onSubmit={handleCreateItem} className="space-y-4 text-xs">
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <label className="font-bold text-on-surface">Title *</label>
                                    <input 
                                        type="text" required
                                        value={newItemData.title}
                                        onChange={(e) => setNewItemData({ ...newItemData, title: e.target.value })}
                                        className="w-full bg-surface-container-highest border border-outline-variant/30 rounded-lg p-2.5 text-on-surface outline-none"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <label className="font-bold text-on-surface">Category *</label>
                                    <select
                                        value={newItemData.category_id}
                                        onChange={(e) => setNewItemData({ ...newItemData, category_id: e.target.value })}
                                        className="w-full bg-surface-container-highest border border-outline-variant/30 rounded-lg p-2.5 text-on-surface outline-none"
                                    >
                                        {categories.map(c => (
                                            <option key={c.category_id} value={c.category_id}>{c.category_name}</option>
                                        ))}
                                    </select>
                                </div>
                            </div>

                            <GenreSelector 
                                selectedGenres={newItemData.genre}
                                onChange={(genres) => setNewItemData({ ...newItemData, genre: genres.join(' / ') })}
                                label="Primary Genres / Tags *"
                                required={true}
                            />

                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <label className="font-bold text-on-surface">Author / Developer</label>
                                    <input 
                                        type="text"
                                        placeholder="e.g. FromSoftware / Miyazaki"
                                        value={newItemData.developer_author}
                                        onChange={(e) => setNewItemData({ ...newItemData, developer_author: e.target.value })}
                                        className="w-full bg-surface-container-highest border border-outline-variant/30 rounded-lg p-2.5 text-on-surface outline-none"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <label className="font-bold text-on-surface">Publisher / Studio</label>
                                    <input 
                                        type="text"
                                        placeholder="e.g. Bandai Namco"
                                        value={newItemData.publisher_studio}
                                        onChange={(e) => setNewItemData({ ...newItemData, publisher_studio: e.target.value })}
                                        className="w-full bg-surface-container-highest border border-outline-variant/30 rounded-lg p-2.5 text-on-surface outline-none"
                                    />
                                </div>
                            </div>

                            {/* Device Photo Upload */}
                            <div className="space-y-2">
                                <label className="font-bold text-on-surface flex items-center gap-1">
                                    <span className="material-symbols-outlined text-sm text-primary">add_photo_alternate</span>
                                    <span>Cover Photo (from Device)</span>
                                </label>
                                
                                <input 
                                    type="file"
                                    ref={directFileInputRef}
                                    accept="image/*"
                                    onChange={(e) => {
                                        const file = e.target.files[0];
                                        if (file) {
                                            setNewItemImageFile(file);
                                            setNewItemImagePreview(URL.createObjectURL(file));
                                        }
                                    }}
                                    className="hidden"
                                />

                                <div className="flex items-center gap-3">
                                    <button
                                        type="button"
                                        onClick={() => directFileInputRef.current?.click()}
                                        className="px-4 py-2 rounded-lg bg-surface-container-highest hover:bg-surface-bright text-xs font-semibold border border-outline-variant/30 flex items-center gap-1.5"
                                    >
                                        <span className="material-symbols-outlined text-sm">upload</span>
                                        <span>Select Photo from Device</span>
                                    </button>
                                    {newItemImageFile && (
                                        <span className="text-emerald-400 text-xs font-semibold truncate max-w-xs">{newItemImageFile.name}</span>
                                    )}
                                </div>

                                {newItemImagePreview && (
                                    <div className="w-20 h-28 rounded-lg overflow-hidden border border-outline-variant/30 mt-2">
                                        <img src={newItemImagePreview} alt="Preview" className="w-full h-full object-cover" />
                                    </div>
                                )}
                            </div>

                            <div className="space-y-1">
                                <label className="font-bold text-on-surface">Archival Synopsis *</label>
                                <textarea 
                                    rows="3" required
                                    value={newItemData.summary}
                                    onChange={(e) => setNewItemData({ ...newItemData, summary: e.target.value })}
                                    className="w-full bg-surface-container-highest border border-outline-variant/30 rounded-lg p-2.5 text-on-surface outline-none resize-none"
                                />
                            </div>

                            <div className="flex gap-3 pt-2">
                                <button
                                    type="button"
                                    onClick={() => setActionModal(null)}
                                    className="flex-1 py-2.5 rounded-xl bg-surface-container-highest text-xs font-semibold"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    disabled={processing}
                                    className="flex-1 py-2.5 rounded-xl bg-primary text-on-primary text-xs font-bold shadow-lg disabled:opacity-50"
                                >
                                    {processing ? 'Publishing...' : 'Add to Catalog'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </main>
    );
}
