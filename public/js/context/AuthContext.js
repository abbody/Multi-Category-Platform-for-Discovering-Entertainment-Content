/**
 * Auth & Library Context for React
 */

const AuthContext = React.createContext(null);

function AuthProvider({ children }) {  // Shares login state with every page
    const [user, setUser] = React.useState(null);
    const [loading, setLoading] = React.useState(true);
    const [libraryIds, setLibraryIds] = React.useState(new Set());
    const [libraryCount, setLibraryCount] = React.useState(0);
    const [toast, setToast] = React.useState(null);

    const showToast = (message, type = 'success') => {  // Pop-up message
        setToast({ message, type });
        setTimeout(() => {
            setToast(null);
        }, 4000);
    };

    const loadLibrary = async () => {  // Load saved item ids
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

    const checkSession = async () => {  // Restore login on page load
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

    const login = async (email, password) => {  // Log in, then load library
        const res = await MCD_API.login(email, password);
        setUser(res.data.user);
        await loadLibrary();
        showToast(`Welcome back, ${res.data.user.display_name}!`);
        return res.data.user;
    };

    const register = async (displayName, email, password) => {  // Register, then log in
        const res = await MCD_API.register(displayName, email, password);
        setUser(res.data.user);
        await loadLibrary();
        showToast(`Account created. Welcome, ${res.data.user.display_name}!`);
        return res.data.user;
    };

    const logout = async () => {  // Log out and clear state
        await MCD_API.logout();
        setUser(null);
        setLibraryIds(new Set());
        setLibraryCount(0);
        showToast('Signed out.');
    };

    const toggleBookmark = async (contentId) => {  // Save / unsave from any page
        if (!user) {
            showToast('Please sign in to save items to your library.', 'info');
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
        logout,
        toggleBookmark,
        isBookmarked,
        refreshLibrary: loadLibrary
    };

    return React.createElement(AuthContext.Provider, { value }, children);
}

function useAuth() {  // Use login state in a page
    return React.useContext(AuthContext);
}
