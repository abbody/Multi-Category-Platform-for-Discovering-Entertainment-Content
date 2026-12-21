/**
 * MCD Root React Application
 * Client-side Router and Global State Coordinator
 */

function App() {
    const [currentRoute, setCurrentRoute] = React.useState(window.location.hash || '#/');
    const { toast } = useAuth();

    React.useEffect(() => {
        const handleHashChange = () => {  // URL changed: show the new page
            setCurrentRoute(window.location.hash || '#/');
            window.scrollTo({ top: 0, behavior: 'smooth' });
            setTimeout(() => {
                if (window.DISQUSWIDGETS) {
                    try {
                        window.DISQUSWIDGETS.getCount({ reset: true });
                    } catch (e) {}
                }
            }, 300);
        };

        window.addEventListener('hashchange', handleHashChange);
        return () => window.removeEventListener('hashchange', handleHashChange);
    }, []);

    const navigate = (hash) => {  // Go to a page
        window.location.hash = hash;
    };

    // Parse current route
    const renderPage = () => {
        const route = currentRoute;

        if (route === '#/' || route === '') {
            return <HomePage onNavigate={navigate} />;
        }

        if (route.startsWith('#/login')) {
            return <LoginPage onNavigate={navigate} />;
        }

        if (route.startsWith('#/signup')) {
            return <SignUpPage onNavigate={navigate} />;
        }

        if (route.startsWith('#/discover')) {
            const urlParams = new URLSearchParams(route.split('?')[1] || '');
            const initialQuery = urlParams.get('q') || '';
            const initialCategory = urlParams.get('category') || '';
            return <DiscoveryPage onNavigate={navigate} initialQuery={initialQuery} initialCategory={initialCategory} />;
        }

        if (route.startsWith('#/detail/')) {
            const contentId = parseInt(route.replace('#/detail/', ''), 10);
            return <DetailPage contentId={contentId} onNavigate={navigate} />;
        }

        if (route.startsWith('#/suggest')) {
            return <SuggestPage onNavigate={navigate} />;
        }

        if (route.startsWith('#/library')) {
            return <LibraryPage onNavigate={navigate} />;
        }

        if (route.startsWith('#/admin')) {
            return <AdminDashboardPage onNavigate={navigate} />;
        }

        // Fallback to Home
        return <HomePage onNavigate={navigate} />;
    };

    return (
        <div className="min-h-screen flex flex-col bg-background text-on-surface selection:bg-primary selection:text-on-primary">
            {/* Top Navigation Bar */}
            <Navbar currentPath={currentRoute} onNavigate={navigate} />

            {/* Main Dynamic View */}
            <div className="flex-1">
                {renderPage()}
            </div>

            {/* Global Toast Notification */}
            {toast && (
                <div className="fixed bottom-6 right-6 z-50 animate-bounce">
                    <div className={`toast-notification px-5 py-3.5 rounded-2xl shadow-2xl backdrop-blur-xl border flex items-center gap-3 text-sm font-semibold transition-all ${
                        toast.type === 'error'
                            ? 'toast-error bg-white/95 border-red-400 text-[#111111]'
                            : toast.type === 'info'
                            ? 'toast-info bg-white/95 border-[#00E676] text-[#111111]'
                            : 'toast-success bg-white/95 border-[#00E676] text-[#111111]'
                    }`}>
                        <div className={`w-7 h-7 rounded-full flex items-center justify-center shrink-0 ${
                            toast.type === 'error' 
                                ? 'bg-red-50 text-red-500' 
                                : 'bg-[#E8F5E9] text-[#00C853]'
                        }`}>
                            <span className="material-symbols-outlined text-lg">
                                {toast.type === 'error' ? 'error' : toast.type === 'info' ? 'info' : 'check_circle'}
                            </span>
                        </div>
                        <span className="text-[#111111]">{toast.message}</span>
                    </div>
                </div>
            )}
        </div>
    );
}

// Render root application
const rootElement = document.getElementById('root');
const root = ReactDOM.createRoot(rootElement);
root.render(
    <AuthProvider>
        <App />
    </AuthProvider>
);
