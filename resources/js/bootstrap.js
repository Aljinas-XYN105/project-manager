import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

// Axios sends the XSRF-TOKEN cookie itself. A 419 means the session was renewed, so refresh the cookie and retry once.
window.axios.interceptors.response.use(undefined, async (error) => {
    const config = error.config;
    if (error.response?.status !== 419 || config._retried) throw error;
    config._retried = true;
    delete config.headers['X-CSRF-TOKEN'];
    delete config.headers['X-XSRF-TOKEN'];
    await window.axios.get('/attendance', { headers: { Accept: 'text/html' } });
    return window.axios(config);
});

/**
 * Echo exposes an expressive API for subscribing to channels and listening
 * for events that are broadcast by Laravel. Echo and event broadcasting
 * allow your team to quickly build robust real-time web applications.
 */

import './echo';
