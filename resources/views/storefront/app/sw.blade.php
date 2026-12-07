// {{ $operator->name }}: notifications for the installed app. Pages always come from the network.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
self.addEventListener('fetch', () => {});

self.addEventListener('push', (event) => {
    let data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) { data = { title: {{ Js::from($operator->name) }}, body: event.data ? event.data.text() : '' }; }
    event.waitUntil(self.registration.showNotification(data.title || {{ Js::from($operator->name) }}, {
        body: data.body || '',
        icon: data.icon || '/app-icon.png',
        badge: '/app-icon.png',
        data: { url: data.url || '/' },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = (event.notification.data && event.notification.data.url) || '/';
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
        for (const client of list) {
            if ('focus' in client && new URL(client.url).origin === self.location.origin) { client.navigate(url); return client.focus(); }
        }
        return self.clients.openWindow(url);
    }));
});
