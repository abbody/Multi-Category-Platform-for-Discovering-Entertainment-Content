/**
 * MCD API Client
 * Strictly communicates via JSON with backend PHP REST API.
 */

window.MCD_API = (function() {
    let csrfToken = '';

    const getBaseUrl = () => {
        // Automatically determine relative or root API endpoint
        return window.location.pathname.includes('/public')
            ? '../backend/api'
            : './backend/api';
    };

    async function request(endpoint, options = {}) {
        const url = `${getBaseUrl()}/${endpoint}`;
        const headers = {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {}),
            ...(options.headers || {})
        };

        const config = {
            ...options,
            headers,
            credentials: 'same-origin'
        };

        try {
            const res = await fetch(url, config);
            const data = await res.json();
            
            // Sync CSRF token if returned in response
            if (data?.data?.csrf_token) {
                csrfToken = data.data.csrf_token;
            }

            if (!res.ok || data.status === 'error') {
                const error = new Error(data.message || 'API request failed');
                error.status = res.status;
                error.data = data.data;
                throw error;
            }

            return data;
        } catch (err) {
            console.error(`[MCD_API Error] ${endpoint}:`, err);
            throw err;
        }
    }

    return {
        // Auth
        async checkAuth() {
            return request('auth.php?action=status');
        },
        async login(email, password) {
            return request('auth.php?action=login', {
                method: 'POST',
                body: JSON.stringify({ email, password })
            });
        },
        async register(displayName, email, password) {
            return request('auth.php?action=register', {
                method: 'POST',
                body: JSON.stringify({ display_name: displayName, email, password })
            });
        },
        async logout() {
            return request('auth.php?action=logout', { method: 'POST' });
        },

        // Content & Discovery
        async getCategories() {
            return request('content.php?action=categories');
        },
        async getGenres(category = '') {
            const query = category ? `&category=${encodeURIComponent(category)}` : '';
            return request(`content.php?action=genres${query}`);
        },
        async getTrending() {
            return request('content.php?action=trending');
        },
        async getRecommended() {
            return request(`content.php?action=recommended&_t=${Date.now()}`);
        },
        async getContentDetail(id) {
            return request(`content.php?action=detail&id=${id}`);
        },
        async search(query = '', category = '', genre = '') {
            const params = new URLSearchParams();
            if (query) params.append('q', query);
            if (category) params.append('category', category);
            if (genre) params.append('genre', genre);
            return request(`search.php?${params.toString()}`);
        },

        // Suggestions
        async submitSuggestion(payload) {
            return request('suggest.php?action=submit', {
                method: 'POST',
                body: JSON.stringify(payload)
            });
        },
        async uploadImage(file) {
            const formData = new FormData();
            formData.append('image', file);
            const url = `${getBaseUrl()}/upload.php`;
            const headers = {
                ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {})
            };
            const res = await fetch(url, {
                method: 'POST',
                headers,
                body: formData,
                credentials: 'same-origin'
            });
            const data = await res.json();
            if (!res.ok || data.status === 'error') {
                throw new Error(data.message || 'Image upload failed');
            }
            return data;
        },
        async getApprovedSuggestions() {
            return request('suggest.php?action=approved_showcase');
        },
        async getMySuggestions() {
            return request('suggest.php?action=my_suggestions');
        },

        // Library
        async getLibrary() {
            return request('library.php?action=list');
        },
        async toggleLibrary(contentId) {
            return request('library.php?action=toggle', {
                method: 'POST',
                body: JSON.stringify({ content_id: contentId })
            });
        },

        // Admin
        async getAdminSuggestions(status = 'All', categoryId = '') {
            const params = new URLSearchParams();
            if (status && status !== 'All') params.append('status', status);
            if (categoryId) params.append('category_id', categoryId);
            return request(`admin_suggestions.php?action=list&${params.toString()}`);
        },
        async approveSuggestion(suggestionId, overrides = {}) {
            return request('admin_suggestions.php?action=approve', {
                method: 'POST',
                body: JSON.stringify({ suggestion_id: suggestionId, overrides })
            });
        },
        async rejectSuggestion(suggestionId, rejectionReason) {
            return request('admin_suggestions.php?action=reject', {
                method: 'POST',
                body: JSON.stringify({ suggestion_id: suggestionId, rejection_reason: rejectionReason })
            });
        },
        async updateSuggestion(suggestionId, data) {
            return request('admin_suggestions.php?action=update', {
                method: 'POST',
                body: JSON.stringify({ suggestion_id: suggestionId, ...data })
            });
        },
        async deleteSuggestion(suggestionId) {
            return request('admin_suggestions.php?action=delete', {
                method: 'POST',
                body: JSON.stringify({ suggestion_id: suggestionId })
            });
        },
        async createContent(contentData) {
            return request('admin_content.php?action=create', {
                method: 'POST',
                body: JSON.stringify(contentData)
            });
        },
        // Automated Catalog Synchronization Engine (Admin)
        async getCatalogSyncStatus() {
            return request('sync_catalog.php?action=status');
        },
        async triggerCatalogSync(action = 'sync_all', limit = 100, mode = 'latest') {
            const limParam = (limit === 'unlimited' || limit === 0 || limit === '0') ? 'unlimited' : limit;
            return request(`sync_catalog.php?action=${action}&limit=${limParam}&mode=${encodeURIComponent(mode)}`, {
                method: 'POST'
            });
        }
    };
})();
