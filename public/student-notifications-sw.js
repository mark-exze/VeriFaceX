self.addEventListener('push', event => {
    let payload = {};
    try { payload = event.data?.json() || {}; } catch {}
    event.waitUntil(Promise.all([
        self.registration.showNotification('VeriFaceX notification', {
            body: 'You have a new portal update. Sign in to view it.',
            tag: payload.tag || 'verifacex-update', icon: '/images/verifacex-official.png',
            data: { url: /^\/(student|instructor|admin)\/dashboard\?notifications=1$/.test(payload.url || '') ? payload.url : '/login' },
        }),
        self.clients.matchAll({type:'window',includeUncontrolled:true}).then(clients=>clients.forEach(client=>client.postMessage({type:'student-notification'}))),
    ]));
});
self.addEventListener('notificationclick', event => {
    event.notification.close();
    event.waitUntil(self.clients.openWindow(event.notification.data?.url || '/login'));
});
// No authenticated pages or notification records are cached on shared devices.
