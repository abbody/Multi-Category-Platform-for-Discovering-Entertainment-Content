/**
 * Auth & Library Context for React
 */

const AuthContext = React.createContext(null);

function AuthProvider({ children }) {
    const [user, setUser] = React.useState(null);
    const [loading, setLoading] = React.useState(true);
    const [libraryIds, setLibraryIds] = React.useState(new Set());
    const [libraryCount, setLibraryCount] = React.useState(0);
    const [toast, setToast] = React.useState(null);

    const showToast = (message, type = 'success') => {
        setToast({ message, type });
        setTimeout(() => {
            setToast(null);
        }, 4000);
    };

    const loadLibrary = async () => {
        try {
            const res = await MCD_API.getLibrary();
            const ids = new Set((res.data || []).map(item => item.content_id));
            setLibraryIds(ids);
            setLibraryCount(ids.size);
        } catch (err) {
            setLibraryIds(new Set());
            setLibraryCount(0);
        }
    };

    const checkSession = async () => {
        try {
            const res = await MCD_API.checkAuth();
            if (res.data?.user) {
                setUser(res.data.user);
                await loadLibrary();
            } else {
                setUser(null);
            }
        } catch (err) {
            console.error('Session check error', err);
            setUser(null);
        } finally {
            setLoading(false);
        }
    };

    React.useEffect(() => {
        checkSession();
    }, []);

    const login = async (email, password) => {
        const res = await MCD_API.login(email, password);
        setUser(res.data.user);
        await loadLibrary();
        showToast(`Welcome back, ${res.data.user.display_name}!`);
        return res.data.user;
    };

    const register = async (displayName, email, password) => {
        const res = await MCD_API.register(displayName, email, password);
        setUser(res.data.user);
        await loadLibrary();
        showToast(`Account created. Welcome to the Obsidian Library, ${res.data.user.display_name}!`);
        return res.data.user;
    };

    const facebookLogin = async (mockData = null) => {
        // Facebook OAuth Flow / Simulation
        const fbUser = mockData || {
            facebookId: 'fb_' + Math.floor(1000000000 + Math.random() * 9000000000),
            email: 'facebook.scholar@mcd.local',
            displayName: 'Obsidian Scholar (FB)',
            avatarUrl: 'https://images.unsplash.com/photo-1535713875002-d1d0cf377fde?auto=format&fit=crop&w=120&q=80'
        };

        const res = await MCD_API.facebookLogin(fbUser.facebookId, fbUser.email, fbUser.displayName, fbUser.avatarUrl);
        setUser(res.data.user);
        await loadLibrary();
        showToast(`Signed in with Facebook as ${res.data.user.display_name}!`);
        return res.data.user;
    };

    const logout = async () => {
        await MCD_API.logout();
        setUser(null);
        setLibraryIds(new Set());
        setLibraryCount(0);
        showToast('Signed out of Obsidian Library.');
    };

    const toggleBookmark = async (contentId) => {
        if (!user) {
            showToast('Please sign in to save items to your Obsidian Library.', 'info');
            window.location.hash = '#/login';
            return;
        }

        try {
            const res = await MCD_API.toggleLibrary(contentId);
            const isSaved = res.data.is_saved;
            setLibraryIds(prev => {
                const next = new Set(prev);
                if (isSaved) next.add(contentId);
                else next.delete(contentId);
                setLibraryCount(next.size);
                return next;
            });
            showToast(res.message);
        } catch (err) {
            showToast(err.message || 'Could not update library.', 'error');
        }
    };

    const isBookmarked = (contentId) => libraryIds.has(Number(contentId));

    const value = {
        user,
        loading,
        libraryIds,
        libraryCount,
        toast,
        showToast,
        login,
        register,
        facebookLogin,
        logout,
        toggleBookmark,
        isBookmarked,
        refreshLibrary: loadLibrary
    };

    return React.createElement(AuthContext.Provider, { value }, children);
}

function useAuth() {
    return React.useContext(AuthContext);
}
