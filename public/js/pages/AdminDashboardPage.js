/**
 * MCD Administrator Dashboard
 * Matches Screens "Admin Dashboard - Suggestions Queue" and "Admin Dashboard - Refined Queue"
 * Adheres strictly to Section 5 & Section 6 of MCDERule.md
 * Supports Direct Device Photo Uploads
 */


/** Items users reported, with Keep (dismiss) / Remove actions. Hidden when there are no reports. */
function ReportedContentPanel({ onNavigate }) {
    const { showToast } = useAuth();
    const [items, setItems] = React.useState([]);
    const [confirmId, setConfirmId] = React.useState(null);   // item waiting for a second "Remove" click
    const [busyId, setBusyId] = React.useState(null);

    const load = async () => {  // Load reported items
        try {
            const res = await MCD_API.getReports();
            setItems(res.data || []);
        } catch (err) {
            showToast(err.message || 'Could not load reports', 'error');
        }
    };

    React.useEffect(() => { load(); }, []);

    const act = async (item, action) => {  // Keep or remove a reported item
        setBusyId(item.content_id);
        try {
            if (action === 'remove') {
                await MCD_API.removeContent(item.content_id, 'Reported: ' + item.reports.map(r => r.reason).join(' | ').slice(0, 480));
                showToast(`"${item.title}" was removed from the catalog.`);
            } else {
                await MCD_API.dismissReports(item.content_id);
                showToast(`Kept "${item.title}"; its reports were cleared.`);
            }
            setConfirmId(null);
            load();
        } catch (err) {
            showToast(err.message || 'Action failed', 'error');
        } finally {
            setBusyId(null);
        }
    };

    if (items.length === 0) return null;

    return (
        <section className="space-y-4 bg-error-container/40 rounded-2xl p-6 border border-error/30">
            <div className="flex items-center gap-2">
                <span className="material-symbols-outlined text-error">flag</span>
                <h2 className="text-lg font-bold text-on-surface font-['Manrope']">Reported Content ({items.length})</h2>
            </div>
            <div className="space-y-3">
                {items.map(item => (
                    <div key={item.content_id} className="bg-surface-container rounded-xl p-4 border border-outline-variant/20 flex flex-col sm:flex-row gap-4">
                        <img src={item.cover_image_url} alt="" className="w-14 h-20 object-cover rounded-lg shrink-0" />
                        <div className="flex-1 min-w-0 space-y-1">
                            <p className="font-bold text-on-surface truncate">{item.title}</p>
                            <p className="text-xs text-on-surface-variant">{item.category_name} · {item.reports.length} {item.reports.length === 1 ? 'report' : 'reports'}</p>
                            <ul className="text-xs text-on-surface-variant space-y-0.5">
                                {item.reports.slice(0, 3).map((r, i) => (
                                    <li key={i}>“{r.reason}” <span className="opacity-60">by {r.reporter}</span></li>
                                ))}
                            </ul>
                        </div>
                        <div className="flex sm:flex-col gap-2 shrink-0">
                            <button onClick={() => onNavigate(`#/detail/${item.content_id}`)} className="px-3 py-1.5 rounded-lg text-xs font-semibold bg-surface-container-highest text-on-surface hover:bg-surface-bright">View</button>
                            <button onClick={() => act(item, 'dismiss')} disabled={busyId === item.content_id} className="px-3 py-1.5 rounded-lg text-xs font-semibold bg-surface-container-highest text-on-surface hover:bg-surface-bright disabled:opacity-50">Keep</button>
                            {confirmId === item.content_id ? (
                                <button onClick={() => act(item, 'remove')} disabled={busyId === item.content_id} className="px-3 py-1.5 rounded-lg text-xs font-bold bg-error text-on-error disabled:opacity-50">Confirm remove</button>
                            ) : (
                                <button onClick={() => setConfirmId(item.content_id)} className="px-3 py-1.5 rounded-lg text-xs font-bold text-error border border-error/40 hover:bg-error-container">Remove</button>
                            )}
                        </div>
                    </div>
                ))}
            </div>
        </section>
    );
}

function AdminDashboardPage({ onNavigate }) {
    const { user, showToast } = useAuth();
    const [statusFilter, setStatusFilter] = React.useState('Pending');
    const [loading, setLoading] = React.useState(true);
    const [allSuggestions, setAllSuggestions] = React.useState([]);

    // Selected suggestion for inspect / approve / reject
    const [selectedItem, setSelectedItem] = React.useState(null);
    const [actionModal, setActionModal] = React.useState(null); // 'approve' | 'reject' | 'delete_suggestion'
    const [rejectionReason, setRejectionReason] = React.useState('');
    const [processing, setProcessing] = React.useState(false);

    const loadData = async () => {  // Load suggestions for the selected status
        setLoading(true);
        try {
            const suggRes = await MCD_API.getAdminSuggestions(statusFilter);
            setAllSuggestions(suggRes.data || []);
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
    }, [user, statusFilter]);

    if (!user || user.role !== 'Admin') {
        return (
            <div className="pt-36 pb-32 px-6 max-w-xl mx-auto text-center space-y-6 animate-fadeIn">
                <div className="w-16 h-16 rounded-full bg-error-container/30 flex items-center justify-center mx-auto border border-error/40 text-error">
                    <span className="material-symbols-outlined text-3xl">gpp_maybe</span>
                </div>
                <h2 className="text-3xl font-extrabold text-on-surface font-['Manrope']">Administrator Access Required</h2>
                <p className="text-on-surface-variant text-sm leading-relaxed">
                    This section is restricted to users with Administrator clearance. Please sign in with an admin account (e.g. <code className="text-primary font-mono">Dev@gmail.com</code>).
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

    const handleApprove = async () => {  // Approve selected suggestion
        if (!selectedItem) return;
        setProcessing(true);
        try {
            await MCD_API.approveSuggestion(selectedItem.suggestion_id);
            showToast(`Approved "${selectedItem.title}" and published to Catalog!`);
            setActionModal(null);
            setSelectedItem(null);
            loadData();
        } catch (err) {
            showToast(err.message || 'Approval failed', 'error');
        } finally {
            setProcessing(false);
        }
    };

    const handleReject = async () => {  // Reject with reason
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

    const handleOpenDeleteSuggestion = (item) => {  // Open delete confirm
        setSelectedItem(item);
        setActionModal('delete_suggestion');
    };

    const handleConfirmDeleteSuggestion = async () => {  // Delete selected suggestion
        if (!selectedItem) return;
        setProcessing(true);
        try {
            await MCD_API.deleteSuggestion(selectedItem.suggestion_id);
            showToast(
                selectedItem.status === 'Approved'
                    ? `Suggestion "${selectedItem.title}" and published catalog item deleted.`
                    : `Suggestion "${selectedItem.title}" deleted.`
            );
            setActionModal(null);
            setSelectedItem(null);
            loadData();
        } catch (err) {
            showToast(err.message || 'Delete failed', 'error');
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
                            Admin Hub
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
            </div>

            {/* External Import (Automated Catalog Synchronization) */}
            <ExternalImportPanel onImported={() => loadData()} />

            {/* Items users reported */}
            <ReportedContentPanel onNavigate={onNavigate} />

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

                                    {/* Action Buttons & Review Info */}
                                    <div className="flex flex-col sm:flex-row sm:items-center gap-2 shrink-0">
                                        {s.status === 'Pending' ? (
                                            <>
                                                <button
                                                    onClick={() => {
                                                        setSelectedItem(s);
                                                        setActionModal('approve');
                                                    }}
                                                    className="px-3.5 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-bold transition-all flex items-center gap-1.5 shadow-lg shadow-emerald-600/20 active:scale-95"
                                                    title="Approve and Publish to Catalog"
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
                                                    className="px-3.5 py-2 rounded-xl bg-red-600/80 hover:bg-red-600 text-white text-xs font-bold transition-all flex items-center gap-1.5 active:scale-95"
                                                    title="Reject Suggestion"
                                                >
                                                    <span className="material-symbols-outlined text-sm">cancel</span>
                                                    <span>Reject</span>
                                                </button>
                                            </>
                                        ) : (
                                            <div className="flex flex-col sm:flex-row sm:items-center gap-3">
                                                <div className="text-right text-xs text-on-surface-variant flex flex-col items-end gap-1">
                                                    {s.status === 'Approved' && (
                                                        <div className="flex items-center gap-2">
                                                            <span className="text-[11px] font-bold text-emerald-400 flex items-center gap-1">
                                                                <span className="material-symbols-outlined text-sm">verified</span>
                                                                <span>Live in Catalog</span>
                                                            </span>
                                                            {s.content_id && (
                                                                <a 
                                                                    href={`#/detail/${s.content_id}`} 
                                                                    className="text-[11px] text-primary hover:underline flex items-center gap-0.5"
                                                                    title="View published catalog entry"
                                                                >
                                                                    <span className="material-symbols-outlined text-xs">open_in_new</span>
                                                                    <span>View</span>
                                                                </a>
                                                            )}
                                                        </div>
                                                    )}
                                                    <span>Reviewed by {s.reviewer_name || 'Admin'}</span>
                                                    {s.reviewed_at && <span className="text-[10px] text-on-surface-variant/60">{s.reviewed_at}</span>}
                                                </div>

                                                {/* Delete: only available after the item has been added to the system (Approved) */}
                                                {s.status === 'Approved' && (
                                                    <div className="flex items-center gap-2">
                                                        <button
                                                            onClick={() => handleOpenDeleteSuggestion(s)}
                                                            className="px-3.5 py-2 rounded-xl bg-red-950/30 hover:bg-red-900/60 text-error hover:text-white text-xs font-bold transition-all flex items-center gap-1.5 border border-error/30 active:scale-95"
                                                            title="Delete item from suggestions and catalog"
                                                        >
                                                            <span className="material-symbols-outlined text-sm">delete</span>
                                                            <span>Delete</span>
                                                        </button>
                                                    </div>
                                                )}
                                            </div>
                                        )}
                                    </div>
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

            {/* Approve Modal: publishes the suggestion exactly as the user submitted it */}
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
                                Approving will atomically transfer <strong>"{selectedItem.title}"</strong> to the live public catalog, exactly as the user submitted it.
                            </p>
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
                                className="flex-1 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-bold shadow-lg disabled:opacity-50"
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

            {/* Delete Confirmation Modal */}
            {actionModal === 'delete_suggestion' && selectedItem && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 backdrop-blur-md p-4 animate-fadeIn">
                    <div className="bg-surface-container border border-error/30 text-on-surface w-full max-w-md rounded-2xl shadow-2xl p-6 sm:p-8 space-y-6">
                        <div className="flex items-center gap-3 text-error">
                            <div className="w-12 h-12 rounded-full bg-error-container/30 border border-error/40 flex items-center justify-center shrink-0">
                                <span className="material-symbols-outlined text-2xl">delete_forever</span>
                            </div>
                            <div>
                                <h3 className="text-xl font-bold font-['Manrope'] text-on-surface">Delete Suggested Item</h3>
                                <p className="text-xs text-on-surface-variant">Permanent deletion confirmation</p>
                            </div>
                        </div>

                        <div className="space-y-3 text-xs leading-relaxed text-on-surface-variant">
                            <p>
                                Are you sure you want to permanently delete <strong className="text-on-surface">"{selectedItem.title}"</strong>?
                            </p>
                            {selectedItem.status === 'Approved' ? (
                                <div className="p-3 rounded-xl bg-error-container/20 border border-error/40 text-error space-y-1">
                                    <p className="font-bold flex items-center gap-1.5">
                                        <span className="material-symbols-outlined text-sm">warning</span>
                                        <span>Warning: Approved Item</span>
                                    </p>
                                    <p className="text-[11px] text-on-surface-variant">
                                        This suggestion is currently <strong>Approved</strong> and published in the live public catalog. Deleting it will permanently remove both the suggestion archive and the live catalog item (along with saved bookmarks and relations).
                                    </p>
                                </div>
                            ) : (
                                <p className="text-on-surface-variant">
                                    This submission will be removed from the review queue. This action cannot be undone.
                                </p>
                            )}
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
                                onClick={handleConfirmDeleteSuggestion}
                                className="flex-1 py-2.5 rounded-xl bg-red-600 hover:bg-red-500 text-white text-xs font-bold shadow-lg shadow-red-600/20 active:scale-95 disabled:opacity-50 flex items-center justify-center gap-2"
                            >
                                {processing ? (
                                    <>
                                        <span className="material-symbols-outlined text-sm animate-spin">sync</span>
                                        <span>Deleting...</span>
                                    </>
                                ) : (
                                    <>
                                        <span className="material-symbols-outlined text-sm">delete</span>
                                        <span>Confirm Delete</span>
                                    </>
                                )}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </main>
    );
}
