/**
 * MCD Submit Suggestion Page
 * Matches Screen "Submit Suggestion"
 * Supports Direct Device Photo Upload with Instant Live Preview,
 * Multi-Genre Selection, Author/Developer, Publisher/Studio, and Rating.
 */

function SuggestPage({ onNavigate }) {
    const { user, showToast } = useAuth();
    const [categories, setCategories] = React.useState([]);
    const [formData, setFormData] = React.useState({
        title: '',
        category_id: '',
        genre: '',
        developer_author: '',
        publisher_studio: '',
        rating: '',
        summary: '',
        release_date: '',
        seasons_volumes: '',
        cover_image_url: ''
    });
    const [imageFile, setImageFile] = React.useState(null);
    const [imagePreview, setImagePreview] = React.useState('');
    const [mySuggestions, setMySuggestions] = React.useState([]);
    const [submitting, setSubmitting] = React.useState(false);
    const [uploadingImage, setUploadingImage] = React.useState(false);
    const fileInputRef = React.useRef(null);

    const loadData = async () => {  // Load categories + my suggestions
        try {
            const catRes = await MCD_API.getCategories();
            setCategories(catRes.data || []);
            if (catRes.data?.length > 0) {
                setFormData(prev => ({ ...prev, category_id: catRes.data[0].category_id }));
            }

            if (user) {
                const suggRes = await MCD_API.getMySuggestions();
                setMySuggestions(suggRes.data || []);
            }
        } catch (err) {
            console.error('Data load error', err);
        }
    };

    React.useEffect(() => {
        loadData();
    }, [user]);

    const handleFileChange = (e) => {  // Picked a cover image
        const file = e.target.files[0];
        if (file) {
            if (file.size > 10 * 1024 * 1024) {
                showToast('Image file size must be under 10MB.', 'error');
                return;
            }
            setImageFile(file);
            const previewUrl = URL.createObjectURL(file);
            setImagePreview(previewUrl);
        }
    };

    const handleDrop = (e) => {  // Dropped a cover image
        e.preventDefault();
        const file = e.dataTransfer.files[0];
        if (file && file.type.startsWith('image/')) {
            if (file.size > 10 * 1024 * 1024) {
                showToast('Image file size must be under 10MB.', 'error');
                return;
            }
            setImageFile(file);
            const previewUrl = URL.createObjectURL(file);
            setImagePreview(previewUrl);
        }
    };

    const handleRemoveImage = () => {  // Remove chosen image
        setImageFile(null);
        setImagePreview('');
        setFormData(prev => ({ ...prev, cover_image_url: '' }));
        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    };

    const handleSubmit = async (e) => {  // Check all fields, upload, submit
        e.preventDefault();
        if (!user) {
            showToast('Please sign in to submit catalog suggestions.', 'info');
            onNavigate('#/login');
            return;
        }

        // Every section must be filled before the suggestion can be submitted
        const missing = [
            [formData.title, 'Media Title'],
            [formData.category_id, 'Category'],
            [formData.genre, 'Genres'],
            [formData.developer_author, 'Author / Developer / Director'],
            [formData.publisher_studio, 'Publisher / Studio / Label'],
            [formData.release_date, 'Release Date'],
            [formData.seasons_volumes, 'Volumes / Episodes'],
            [formData.rating, 'Item Rating'],
            [imageFile || formData.cover_image_url, 'Cover Photo'],
            [formData.summary, 'Archival Summary'],
        ].filter(([value]) => !String(value ?? '').trim()).map(([, label]) => label);
        if (missing.length) {
            showToast(`Please fill in: ${missing.join(', ')}.`, 'error');
            return;
        }

        setSubmitting(true);
        try {
            let finalImageUrl = formData.cover_image_url;

            // If user selected a local file from device, upload it first
            if (imageFile) {
                setUploadingImage(true);
                const uploadRes = await MCD_API.uploadImage(imageFile);
                finalImageUrl = uploadRes.data.url;
            }

            const payload = {
                ...formData,
                cover_image_url: finalImageUrl
            };

            const res = await MCD_API.submitSuggestion(payload);
            if (user?.role === 'Admin' || res?.data?.auto_approved) {
                showToast('Admin submission directly approved and published to catalog!', 'success');
            } else {
                showToast('Suggestion successfully submitted to the Review Queue!');
            }

            // Reset form
            setFormData({
                title: '',
                category_id: categories[0]?.category_id || '',
                genre: '',
                developer_author: '',
                publisher_studio: '',
                rating: '',
                summary: '',
                release_date: '',
                seasons_volumes: '',
                cover_image_url: ''
            });
            handleRemoveImage();

            const updated = await MCD_API.getMySuggestions();
            setMySuggestions(updated.data || []);
        } catch (err) {
            showToast(err.message || 'Failed to submit suggestion.', 'error');
        } finally {
            setSubmitting(false);
            setUploadingImage(false);
        }
    };

    return (
        <main className="pt-28 pb-32 px-6 max-w-5xl mx-auto space-y-16 animate-fadeIn">
            {/* Header */}
            <div className="space-y-2">
                <span className="text-xs uppercase tracking-widest text-primary font-bold">
                    {user?.role === 'Admin' ? 'Administrator Direct Publishing' : 'Community Contribution'}
                </span>
                <h1 className="text-3xl sm:text-4xl font-extrabold tracking-tight text-on-surface font-['Manrope']">
                    {user?.role === 'Admin' ? 'Direct Catalog & Verified Entry' : 'Submit Media Suggestion'}
                </h1>
                <p className="text-on-surface-variant text-sm max-w-2xl leading-relaxed">
                    {user?.role === 'Admin' 
                        ? 'As an Administrator, submissions bypass the queue and are directly published to the catalog and featured in Verified Submissions.' 
                        : 'Help expand the media catalog collection. Submissions will enter the verification queue before publishing.'}
                </p>
            </div>

            {/* Submission Form Card */}
            <div className="bg-surface-container rounded-2xl p-8 sm:p-10 border border-outline-variant/30 shadow-2xl shadow-black/60 space-y-8">
                <form onSubmit={handleSubmit} className="space-y-6">
                    {/* Title and Category */}
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div className="space-y-2">
                            <label className="text-xs font-bold uppercase tracking-wider text-on-surface-variant">
                                Media Title *
                            </label>
                            <input
                                type="text"
                                required
                                value={formData.title}
                                onChange={(e) => setFormData({ ...formData, title: e.target.value })}
                                placeholder="e.g. Cyberpunk: Edgerunners"
                                className="w-full bg-surface-container-highest border border-outline-variant/30 focus:border-primary px-4 py-3 rounded-xl text-sm text-on-surface outline-none transition-all placeholder:text-on-surface-variant/40"
                            />
                        </div>

                        <div className="space-y-2">
                            <label className="text-xs font-bold uppercase tracking-wider text-on-surface-variant">
                                Category *
                            </label>
                            <select
                                value={formData.category_id}
                                onChange={(e) => setFormData({ ...formData, category_id: e.target.value })}
                                className="w-full bg-surface-container-highest border border-outline-variant/30 focus:border-primary px-4 py-3 rounded-xl text-sm text-on-surface outline-none transition-all"
                            >
                                {categories.map(c => (
                                    <option key={c.category_id} value={c.category_id}>
                                        {c.category_name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>

                    {/* Multi-Genre Selector */}
                    <GenreSelector
                        selectedGenres={formData.genre}
                        onChange={(genres) => setFormData({ ...formData, genre: genres.join(' / ') })}
                        label="Primary Genres / Tags *"
                        allowCustom={false}
                        category={(categories.find(c => String(c.category_id) === String(formData.category_id)) || {}).category_name || ''}
                    />

                    {/* Author/Developer & Publisher/Studio */}
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div className="space-y-2">
                            <label className="text-xs font-bold uppercase tracking-wider text-on-surface-variant flex items-center gap-1.5">
                                <span className="material-symbols-outlined text-sm text-primary">person_outline</span>
                                <span>Author / Developer / Director *</span>
                            </label>
                            <input
                                type="text"
                                required
                                value={formData.developer_author}
                                onChange={(e) => setFormData({ ...formData, developer_author: e.target.value.replace(/\p{Nd}/gu, '') })}
                                placeholder="e.g. Hidetaka Miyazaki / Studio Trigger / Denis Villeneuve"
                                className="w-full bg-surface-container-highest border border-outline-variant/30 focus:border-primary px-4 py-3 rounded-xl text-sm text-on-surface outline-none transition-all placeholder:text-on-surface-variant/40"
                            />
                        </div>

                        <div className="space-y-2">
                            <label className="text-xs font-bold uppercase tracking-wider text-on-surface-variant flex items-center gap-1.5">
                                <span className="material-symbols-outlined text-sm text-primary">apartment</span>
                                <span>Publisher / Studio / Label *</span>
                            </label>
                            <input
                                type="text"
                                required
                                value={formData.publisher_studio}
                                onChange={(e) => setFormData({ ...formData, publisher_studio: e.target.value.replace(/\p{Nd}/gu, '') })}
                                placeholder="e.g. FromSoftware / CD Projekt / Warner Bros."
                                className="w-full bg-surface-container-highest border border-outline-variant/30 focus:border-primary px-4 py-3 rounded-xl text-sm text-on-surface outline-none transition-all placeholder:text-on-surface-variant/40"
                            />
                        </div>
                    </div>

                    {/* Release Date, Volumes & Suggested Rating */}
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div className="space-y-2">
                            <label className="text-xs font-bold uppercase tracking-wider text-on-surface-variant">
                                Release Date *
                            </label>
                            <input
                                type="date"
                                required
                                min="1800-01-01"
                                max="2100-12-31"
                                value={formData.release_date}
                                onChange={(e) => setFormData({ ...formData, release_date: e.target.value })}
                                className="w-full bg-surface-container-highest border border-outline-variant/30 focus:border-primary px-3 py-3 rounded-xl text-sm text-on-surface outline-none transition-all"
                            />
                        </div>

                        <div className="space-y-2">
                            <label className="text-xs font-bold uppercase tracking-wider text-on-surface-variant">
                                Volumes / Episodes *
                            </label>
                            <input
                                type="text"
                                required
                                value={formData.seasons_volumes}
                                inputMode="numeric"
                                onChange={(e) => setFormData({ ...formData, seasons_volumes: e.target.value.replace(/[^0-9]/g, '') })}
                                placeholder="e.g. 12"
                                className="w-full bg-surface-container-highest border border-outline-variant/30 focus:border-primary px-3 py-3 rounded-xl text-sm text-on-surface outline-none transition-all placeholder:text-on-surface-variant/40"
                            />
                        </div>

                        <div className="space-y-2">
                            <label className="text-xs font-bold uppercase tracking-wider text-on-surface-variant flex items-center justify-between">
                                <span>Item Rating *</span>
                                <span className="text-primary font-bold">{formData.rating === '' ? '–' : parseFloat(formData.rating).toFixed(1)} / 10</span>
                            </label>
                            <div className="flex items-center gap-2 bg-surface-container-highest border border-outline-variant/30 rounded-xl px-3 py-2.5">
                                <span className="material-symbols-outlined text-primary text-base" style={{ fontVariationSettings: "'FILL' 1" }}>star</span>
                                <input
                                    type="number"
                                    step="0.1"
                                    min="0.0"
                                    max="10.0"
                                    required
                                    placeholder="0.0 - 10.0"
                                    value={formData.rating}
                                    onChange={(e) => setFormData({ ...formData, rating: e.target.value })}
                                    className="w-full bg-transparent border-none text-sm font-bold text-on-surface outline-none"
                                />
                            </div>
                        </div>
                    </div>

                    {/* Photo Upload from Device */}
                    <div className="space-y-3">
                        <label className="text-xs font-bold uppercase tracking-wider text-on-surface-variant flex items-center gap-1.5">
                            <span className="material-symbols-outlined text-sm text-primary">add_photo_alternate</span>
                            <span>Cover Photo (from Device) *</span>
                        </label>

                        <div>
                            <input
                                type="file"
                                ref={fileInputRef}
                                accept="image/*"
                                onChange={handleFileChange}
                                className="hidden"
                                id="device-photo-input"
                            />

                            {imagePreview ? (
                                <div className="relative rounded-2xl overflow-hidden border-2 border-primary/40 bg-surface-container-highest p-3 flex items-center gap-4">
                                    <div className="w-24 h-32 rounded-xl overflow-hidden bg-black shrink-0 border border-outline-variant/40">
                                        <img src={imagePreview} alt="Cover Preview" className="w-full h-full object-cover" />
                                    </div>
                                    <div className="flex-1 space-y-1 text-xs">
                                        <p className="font-bold text-on-surface truncate text-sm">{imageFile?.name || 'Selected Image'}</p>
                                        <p className="text-on-surface-variant">
                                            {imageFile ? `${(imageFile.size / 1024).toFixed(1)} KB` : 'Device photo'}
                                        </p>
                                        <span className="inline-block px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 text-[10px] font-bold">
                                            Ready for upload
                                        </span>
                                    </div>
                                    <div className="flex flex-col gap-2">
                                        <button
                                            type="button"
                                            onClick={() => fileInputRef.current?.click()}
                                            className="px-3 py-1.5 rounded-lg bg-surface-bright text-on-surface hover:text-primary text-xs font-semibold border border-outline-variant/30"
                                        >
                                            Change
                                        </button>
                                        <button
                                            type="button"
                                            onClick={handleRemoveImage}
                                            className="px-3 py-1.5 rounded-lg bg-red-950/60 text-error hover:bg-red-900/60 text-xs font-semibold border border-red-500/30"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                </div>
                            ) : (
                                <div
                                    onDragOver={(e) => e.preventDefault()}
                                    onDrop={handleDrop}
                                    onClick={() => fileInputRef.current?.click()}
                                    className="border-2 border-dashed border-outline-variant/40 hover:border-primary/60 rounded-2xl p-8 text-center bg-surface-container-highest/40 hover:bg-surface-bright/40 transition-all cursor-pointer space-y-3 group"
                                >
                                    <div className="w-14 h-14 rounded-full bg-surface-bright flex items-center justify-center mx-auto border border-outline-variant/30 text-primary group-hover:scale-110 transition-transform shadow-inner">
                                        <span className="material-symbols-outlined text-3xl">upload_file</span>
                                    </div>
                                    <div className="space-y-1">
                                        <p className="text-sm font-bold text-on-surface">
                                            Click to browse or drag & drop photo from your device
                                        </p>
                                        <p className="text-xs text-on-surface-variant/70">
                                            Supports JPG, PNG, WEBP, GIF (Max 10MB)
                                        </p>
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>

                    {/* Archival Summary */}
                    <div className="space-y-2">
                        <label className="text-xs font-bold uppercase tracking-wider text-on-surface-variant">
                            Archival Summary & Synopsis *
                        </label>
                        <textarea
                            rows="4"
                            required
                            value={formData.summary}
                            onChange={(e) => setFormData({ ...formData, summary: e.target.value })}
                            placeholder="Provide a comprehensive synopsis of the world, themes, and characters..."
                            className="w-full bg-surface-container-highest border border-outline-variant/30 focus:border-primary px-4 py-3 rounded-xl text-sm text-on-surface outline-none transition-all resize-none placeholder:text-on-surface-variant/40"
                        />
                    </div>


                    <button
                        type="submit"
                        disabled={submitting}
                        className="w-full sm:w-auto px-8 py-3.5 rounded-full bg-gradient-to-r from-primary to-primary-dim text-on-primary font-bold text-sm tracking-wide shadow-xl shadow-primary/20 hover:brightness-110 active:scale-95 transition-all disabled:opacity-50 flex items-center justify-center gap-2"
                    >
                        {uploadingImage ? (
                            <>
                                <span className="material-symbols-outlined text-base animate-spin">sync</span>
                                <span>Uploading Photo...</span>
                            </>
                        ) : submitting ? (
                            <>
                                <span className="material-symbols-outlined text-base animate-spin">hourglass_top</span>
                                <span>{user?.role === 'Admin' ? 'Publishing to Catalog...' : 'Submitting to Queue...'}</span>
                            </>
                        ) : (
                            <>
                                <span className="material-symbols-outlined text-base">
                                    {user?.role === 'Admin' ? 'publish' : 'send'}
                                </span>
                                <span>{user?.role === 'Admin' ? 'Directly Add to Catalog' : 'Submit Suggestion for Review'}</span>
                            </>
                        )}
                    </button>
                </form>
            </div>

            {/* My Previous Suggestions Section */}
            {user && (
                <div className="space-y-6 pt-6 border-t border-outline-variant/20">
                    <div className="flex items-center gap-3">
                        <div className="h-6 w-1 bg-primary rounded-full"></div>
                        <h3 className="text-xl font-bold text-on-surface font-['Manrope']">
                            Your Submission History
                        </h3>
                    </div>

                    {mySuggestions.length === 0 ? (
                        <p className="text-xs text-on-surface-variant">You have not submitted any catalog entries yet.</p>
                    ) : (
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            {mySuggestions.map(sugg => {
                                const statusColors = {
                                    Pending: 'bg-amber-500/20 text-amber-300 border-amber-500/30',
                                    Approved: 'bg-emerald-500/20 text-emerald-300 border-emerald-500/30',
                                    Rejected: 'bg-red-500/20 text-red-300 border-red-500/30'
                                };
                                return (
                                    <div key={sugg.suggestion_id} className="p-5 rounded-xl bg-surface-container border border-outline-variant/20 space-y-2">
                                        <div className="flex items-center justify-between">
                                            <h4 className="font-bold text-on-surface text-base">{sugg.title}</h4>
                                            <span className={`px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider border ${statusColors[sugg.status] || 'bg-gray-500/20 text-gray-300'}`}>
                                                {sugg.status}
                                            </span>
                                        </div>
                                        <p className="text-xs text-primary font-medium">
                                            {sugg.category_name} &bull; {sugg.genre} {sugg.developer_author ? `&bull; Author: ${sugg.developer_author}` : ''} {sugg.publisher_studio ? `&bull; Pub: ${sugg.publisher_studio}` : ''}
                                        </p>
                                        <p className="text-xs text-on-surface-variant line-clamp-2">{sugg.summary}</p>
                                        {sugg.rejection_reason && (
                                            <p className="text-xs text-error mt-1 bg-error-container/20 p-2 rounded border border-error/20">
                                                <strong>Feedback:</strong> {sugg.rejection_reason}
                                            </p>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>
            )}
        </main>
    );
}
