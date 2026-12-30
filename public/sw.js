self.addEventListener('install', (event) => {
    event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', () => {});

self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = event.data ? event.data.json() : {};
    } catch (error) {
        payload = { body: event.data ? event.data.text() : '' };
    }

    const title = payload.title || 'ErlanPro';
    const conversationId = payload.conversation_id || '';

    event.waitUntil(self.registration.showNotification(title, {
        body: payload.body || '',
        icon: '/images/pwa-192.png',
        badge: '/images/pwa-192.png',
        tag: conversationId ? `chat-${conversationId}` : 'messenger',
        data: {
            url: payload.url || '/messenger',
        },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = event.notification.data?.url || '/messenger';

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });

        for (const client of windows) {
            if ('focus' in client) {
                await client.focus();
                if ('navigate' in client) {
                    await client.navigate(url);
                }
                return;
            }
        }

        await self.clients.openWindow(url);
    })());
});
