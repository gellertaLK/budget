/*
 * Service worker for Web Push only.
 *
 * There is deliberately NO `fetch` listener. When the Cloudflare Access session
 * expires, a request gets a cross-origin redirect to the Access login page; a
 * fetch handler would swallow that redirect and break the login flow. Without
 * a fetch handler the browser handles every request itself.
 *
 * Payload shape: { title, body, data: { url } }
 */
self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = event.data ? event.data.json() : {};
    } catch {
        payload = { body: event.data ? event.data.text() : '' };
    }

    const title = payload.title || 'Budget';
    const url = (payload.data && payload.data.url) || '/';

    event.waitUntil(
        self.registration.showNotification(title, {
            body: payload.body || '',
            icon: '/icon-192.png',
            data: { url },
        }),
    );
});

/** Resolves a notification link and keeps it same-origin; anything else becomes `/`. */
function safeUrl(value) {
    if (typeof value !== 'string') {
        return '/';
    }

    try {
        const u = new URL(value, self.location.origin);

        return u.origin === self.location.origin
            ? u.pathname + u.search + u.hash
            : '/';
    } catch {
        return '/';
    }
}

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const url = safeUrl(event.notification.data && event.notification.data.url);

    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then(async (clients) => {
                const open = clients[0];

                if (!open) {
                    return self.clients.openWindow(url);
                }

                try {
                    const focused = await open.focus();

                    if (typeof focused.navigate === 'function') {
                        return await focused.navigate(url);
                    }
                } catch {
                    // fall through to opening a fresh window
                }

                return self.clients.openWindow(url);
            }),
    );
});
