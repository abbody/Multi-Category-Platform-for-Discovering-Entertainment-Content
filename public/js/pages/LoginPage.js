/**
 * Obsidian Library Login Page
 * Matches Stitch Screen "Login Page with Facebook"
 */

function LoginPage({ onNavigate }) {
    const { login, facebookLogin, showToast } = useAuth();
    const [email, setEmail] = React.useState('');
    const [password, setPassword] = React.useState('');
    const [loading, setLoading] = React.useState(false);
    const [fbLoading, setFbLoading] = React.useState(false);
    const [showFbModal, setShowFbModal] = React.useState(false);

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (!email.trim() || !password) {
            showToast('Please enter both email and password.', 'error');
            return;
        }

        setLoading(true);
        try {
            await login(email.trim(), password);
            onNavigate('#/');
        } catch (err) {
            showToast(err.message || 'Login failed', 'error');
        } finally {
            setLoading(false);
        }
    };

    const handleFacebookAuth = async (customFbData = null) => {
        setFbLoading(true);
        try {
            await facebookLogin(customFbData);
            setShowFbModal(false);
            onNavigate('#/');
        } catch (err) {
            showToast(err.message || 'Facebook login failed', 'error');
        } finally {
            setFbLoading(false);
        }
    };

    return (
        <div className="min-h-screen flex items-center justify-center px-4 py-24 relative overflow-hidden">
            {/* Background Ambience & Atmospheric glow */}
            <div className="absolute top-1/4 left-1/2 -translate-x-1/2 w-96 h-96 bg-primary/10 rounded-full blur-3xl pointer-events-none"></div>
            
            {/* Login Card */}
            <div className="w-full max-w-md bg-surface-container/90 backdrop-blur-2xl border border-outline-variant/30 rounded-2xl p-8 sm:p-10 shadow-2xl shadow-black/80 space-y-8 z-10 animate-fadeIn">
                {/* Brand Header */}
                <div className="text-center space-y-2">
                    <div className="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-surface-bright border border-primary/20 text-primary mb-2 shadow-inner">
                        <span className="material-symbols-outlined text-2xl" style={{ fontVariationSettings: "'FILL' 1" }}>
                            auto_stories
                        </span>
                    </div>
                    <h1 className="text-3xl font-extrabold tracking-tight text-on-surface font-['Manrope']">
                        Sign In
                    </h1>
                    <p className="text-on-surface-variant text-sm">
                        Access your Obsidian Library archive and suggestions.
                    </p>
                </div>

                {/* Social Login with Facebook */}
                <div className="space-y-4">
                    <button
                        type="button"
                        onClick={() => setShowFbModal(true)}
                        disabled={fbLoading}
                        className="w-full flex items-center justify-center gap-3 py-3 px-4 rounded-xl bg-[#1877F2] hover:bg-[#166fe5] text-white text-sm font-semibold tracking-wide transition-all shadow-lg shadow-[#1877F2]/20 active:scale-98 disabled:opacity-70"
                    >
                        <svg className="w-5 h-5 fill-current" viewBox="0 0 24 24">
                            <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                        </svg>
                        <span>Continue with Facebook</span>
                    </button>

                    <div className="relative flex items-center justify-center">
                        <div className="border-t border-outline-variant/30 w-full"></div>
                        <span className="bg-surface-container px-3 text-xs text-on-surface-variant/60 uppercase tracking-widest absolute">
                            Or with email
                        </span>
                    </div>
                </div>

                {/* Email / Password Form */}
                <form onSubmit={handleSubmit} className="space-y-5">
                    <div className="space-y-1.5">
                        <label className="text-xs font-semibold uppercase tracking-wider text-on-surface-variant">
                            Email Address
                        </label>
                        <div className="relative">
                            <input 
                                type="email"
                                required
                                value={email}
                                onChange={(e) => setEmail(e.target.value)}
                                placeholder="you@example.com"
                                className="w-full bg-surface-container-highest border-b-2 border-outline-variant/40 focus:border-primary px-4 py-3 text-sm text-on-surface rounded-t-lg outline-none transition-all placeholder:text-on-surface-variant/30 focus:bg-surface-bright"
                            />
                        </div>
                    </div>

                    <div className="space-y-1.5">
                        <div className="flex items-center justify-between">
                            <label className="text-xs font-semibold uppercase tracking-wider text-on-surface-variant">
                                Password
                            </label>
                            <button 
                                type="button" 
                                onClick={() => showToast('Please contact system administrator to reset credentials.', 'info')}
                                className="text-xs text-primary/80 hover:text-primary transition-colors"
                            >
                                Forgot Password?
                            </button>
                        </div>
                        <div className="relative">
                            <input 
                                type="password"
                                required
                                value={password}
                                onChange={(e) => setPassword(e.target.value)}
                                placeholder="••••••••"
                                className="w-full bg-surface-container-highest border-b-2 border-outline-variant/40 focus:border-primary px-4 py-3 text-sm text-on-surface rounded-t-lg outline-none transition-all placeholder:text-on-surface-variant/30 focus:bg-surface-bright"
                            />
                        </div>
                    </div>

                    <button
                        type="submit"
                        disabled={loading}
                        className="w-full py-3.5 px-6 rounded-full bg-gradient-to-r from-primary to-primary-dim text-on-primary font-bold text-sm tracking-wide shadow-xl shadow-primary/20 hover:brightness-110 active:scale-98 transition-all disabled:opacity-50"
                    >
                        {loading ? 'Authenticating...' : 'Sign In to Obsidian'}
                    </button>
                </form>

                {/* Switch to Sign Up */}
                <div className="text-center text-xs text-on-surface-variant pt-2 border-t border-outline-variant/20">
                    <span>Don't have an account yet? </span>
                    <button 
                        onClick={() => onNavigate('#/signup')}
                        className="text-primary font-bold hover:underline ml-1"
                    >
                        Create Obsidian Account
                    </button>
                </div>
            </div>

            {/* Facebook OAuth Simulation Modal */}
            {showFbModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 backdrop-blur-sm p-4">
                    <div className="bg-[#242526] text-white w-full max-w-md rounded-2xl shadow-2xl p-6 space-y-6 border border-[#3A3B3C] animate-fadeIn">
                        <div className="flex items-center justify-between border-b border-[#3A3B3C] pb-4">
                            <div className="flex items-center gap-3">
                                <div className="w-8 h-8 rounded-full bg-[#1877F2] flex items-center justify-center">
                                    <svg className="w-5 h-5 fill-white" viewBox="0 0 24 24">
                                        <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                                    </svg>
                                </div>
                                <span className="font-bold text-sm">Facebook OAuth 2.0</span>
                            </div>
                            <button onClick={() => setShowFbModal(false)} className="text-gray-400 hover:text-white">
                                <span className="material-symbols-outlined">close</span>
                            </button>
                        </div>

                        <div className="space-y-3 text-sm text-gray-300">
                            <p className="font-semibold text-white">Log in with Facebook</p>
                            <p className="text-xs text-gray-400 leading-relaxed">
                                MCDCE (Multi-Category Discovery Platform) will receive your name, profile picture, and email address.
                            </p>
                            <div className="p-3 rounded-xl bg-[#3A3B3C]/50 flex items-center gap-3">
                                <img src="https://images.unsplash.com/photo-1535713875002-d1d0cf377fde?auto=format&fit=crop&w=120&q=80" alt="FB User" className="w-10 h-10 rounded-full object-cover" />
                                <div>
                                    <p className="font-bold text-white text-sm">Elias Vance</p>
                                    <p className="text-xs text-gray-400">elias.vance@facebook.user</p>
                                </div>
                            </div>
                        </div>

                        <div className="flex gap-3 pt-2">
                            <button
                                type="button"
                                onClick={() => setShowFbModal(false)}
                                className="flex-1 py-2.5 rounded-lg bg-[#3A3B3C] hover:bg-[#4E4F50] text-sm font-semibold transition-colors"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                onClick={() => handleFacebookAuth({
                                    facebookId: 'fb_9988776655',
                                    email: 'elias.vance@facebook.user',
                                    displayName: 'Elias Vance',
                                    avatarUrl: 'https://images.unsplash.com/photo-1535713875002-d1d0cf377fde?auto=format&fit=crop&w=120&q=80'
                                })}
                                className="flex-1 py-2.5 rounded-lg bg-[#1877F2] hover:bg-[#166fe5] text-white text-sm font-bold transition-colors"
                            >
                                Continue as Elias
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
