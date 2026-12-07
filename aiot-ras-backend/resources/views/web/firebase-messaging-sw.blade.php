importScripts('/vendor/firebase/firebase-app-compat.js', '/vendor/firebase/firebase-messaging-compat.js');

firebase.initializeApp(@json($firebaseConfig));

const messaging = firebase.messaging();

self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

// Pesan dengan payload notification ditampilkan otomatis oleh SDK Firebase.
// Handler ini hanya menampilkan notifikasi untuk pesan data-only agar tidak
// terjadi notifikasi ganda.
messaging.onBackgroundMessage((payload) => {
    if (payload.notification) {
        return;
    }

    const data = payload.data || {};
    const target = data.url || (data.pond_id ? '/ponds/' + data.pond_id : '/alerts');

    self.registration.showNotification(data.title || 'Peringatan Kolam', {
        body: data.body || 'Ada peringatan baru.',
        icon: '/images/logo.png',
        data: Object.assign({}, data, { url: target }),
    });
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const data = event.notification.data || {};
    const target = data.url || (data.pond_id ? '/ponds/' + data.pond_id : '/alerts');

    event.waitUntil((async () => {
        const windows = await clients.matchAll({ type: 'window', includeUncontrolled: true });

        for (const client of windows) {
            if ('focus' in client) {
                await client.focus();

                if ('navigate' in client) {
                    try {
                        await client.navigate(target);
                    } catch (error) {
                        // Navigasi ditolak peramban; tab tetap difokuskan.
                    }
                }

                return;
            }
        }

        if (clients.openWindow) {
            await clients.openWindow(target);
        }
    })());
});
