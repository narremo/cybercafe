(function () {
    const apiUrl = new URL('../backend/api.php', document.baseURI);
    const getActions = new Set([
        'get_session', 'get_reports', 'get_terminals', 'get_customers', 'get_print_orders',
        'get_admin_data', 'get_services', 'get_customer_history'
    ]);
    const postActions = new Set([
        'login',
        'logout',
        'register_attendant',
        'register_customer',
        'set_attendant_status',
        'update_customer',
        'set_customer_status',
        'create_terminal',
        'update_terminal',
        'save_service',
        'record_service_sale',
        'top_up_customer',
        'start_session',
        'terminate_session',
        'print_order',
        'update_print_order'
    ]);

    async function request(action, payload, query) {
        let method;
        if (getActions.has(action)) {
            method = 'GET';
        } else if (postActions.has(action)) {
            method = 'POST';
        } else {
            throw new Error(`Unknown API action: ${action}`);
        }

        const url = new URL(apiUrl.href);
        url.searchParams.set('action', action);
        if (query && typeof query === 'object') {
            Object.entries(query).forEach(([key, value]) => {
                if (value !== undefined && value !== null && value !== '') {
                    url.searchParams.set(key, String(value));
                }
            });
        }

        const options = { method, credentials: 'same-origin' };
        if (method === 'POST') {
            options.headers = { 'Content-Type': 'application/json' };
            options.body = JSON.stringify(payload || {});
        }

        const response = await fetch(url, options);
        let data;
        try {
            data = await response.json();
        } catch {
            throw new Error(`The API returned an invalid response (HTTP ${response.status}).`);
        }

        if (!response.ok) {
            throw new Error(data.message || `API request failed (HTTP ${response.status}).`);
        }

        return data;
    }

    window.CyberCafeApi = Object.freeze({ request });
})();
