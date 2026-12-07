// Notifikasi web (FCM) untuk halaman aplikasi. Modul ini hanya dimuat bila
// layout memuat kontrol [data-web-push], sehingga halaman login/welcome tidak
// mengunduh SDK Firebase.

const STORAGE_TOKEN = 'aiot.webPush.token';
const STORAGE_ACTIVE = 'aiot.webPush.active';

const readStorage = (key) => {
    try {
        return window.localStorage.getItem(key);
    } catch (error) {
        return null;
    }
};

const writeStorage = (key, value) => {
    try {
        if (value === null) {
            window.localStorage.removeItem(key);
        } else {
            window.localStorage.setItem(key, value);
        }
    } catch (error) {
        // Penyimpanan lokal bisa diblokir; status tetap diturunkan dari izin.
    }
};

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

const requestTimeout = () => {
    try {
        return AbortSignal.timeout(5000);
    } catch (error) {
        return undefined;
    }
};

const stateLabels = {
    inactive: {
        button: 'Aktifkan notifikasi',
        status: 'Notifikasi browser belum aktif.',
    },
    active: {
        button: 'Nonaktifkan notifikasi',
        status: 'Notifikasi browser aktif di peramban ini.',
    },
    blocked: {
        button: 'Notifikasi diblokir',
        status: 'Notifikasi diblokir peramban. Buka pengaturan situs lalu izinkan notifikasi.',
    },
    unsupported: {
        button: 'Tidak didukung',
        status: 'Peramban ini tidak mendukung notifikasi web.',
    },
    loading: {
        button: 'Memproses…',
        status: 'Menghubungkan notifikasi…',
    },
};

const showForegroundToast = (payload) => {
    const main = document.querySelector('main');
    if (!main) return;

    const data = payload?.data || {};
    const alertId = data.alert_id ? String(data.alert_id) : null;
    const shown = showForegroundToast.shown || (showForegroundToast.shown = new Set());

    if (alertId && shown.has(alertId)) return;
    if (alertId) shown.add(alertId);

    const level = data.level === 'danger' ? 'danger' : 'warning';
    const title = payload?.notification?.title || 'Peringatan baru';
    const body = payload?.notification?.body || 'Ada peringatan baru pada kolam.';

    const toast = document.createElement('div');
    toast.setAttribute('role', 'status');
    toast.setAttribute('aria-live', 'polite');
    toast.setAttribute('data-flash-toast', '');
    toast.className = level === 'danger'
        ? 'mb-5 flex items-center gap-2 rounded-2xl border border-danger/30 bg-danger-bg p-4 text-sm text-danger-on'
        : 'mb-5 flex items-center gap-2 rounded-2xl border border-warning/30 bg-warning-bg p-4 text-sm text-warning-on';

    const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    icon.setAttribute('viewBox', '0 0 24 24');
    icon.setAttribute('fill', 'none');
    icon.setAttribute('stroke', 'currentColor');
    icon.setAttribute('stroke-width', '1.5');
    icon.setAttribute('aria-hidden', 'true');
    icon.setAttribute('class', 'h-4 w-4 shrink-0');
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('d', 'M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z');
    icon.appendChild(path);

    const text = document.createElement('span');
    text.className = 'min-w-0 flex-1';
    text.textContent = `${title}. ${body}`;

    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-lg hover:bg-surface/60';
    close.setAttribute('aria-label', 'Tutup pesan');
    close.textContent = '×';
    close.addEventListener('click', () => toast.remove());

    toast.append(icon, text, close);
    main.prepend(toast);

    window.setTimeout(() => toast.remove(), level === 'danger' ? 8000 : 5000);
};

export const initWebPush = async () => {
    const root = document.querySelector('[data-web-push]');
    if (!root) return;

    const button = root.querySelector('[data-web-push-toggle]');
    const status = root.querySelector('[data-web-push-status]');
    if (!button || !status) return;

    const config = JSON.parse(root.dataset.config || '{}');
    const registerUrl = root.dataset.registerUrl || '/api/v1/push-tokens';
    const deleteUrl = root.dataset.deleteUrl || '/api/v1/push-tokens';
    const swUrl = root.dataset.swUrl || '/firebase-messaging-sw.js';

    let messaging = null;
    let registration = null;

    const setState = (state) => {
        const labels = stateLabels[state] || stateLabels.inactive;
        button.querySelector('[data-web-push-label]').textContent = labels.button;
        status.textContent = labels.status;
        root.dataset.pushState = state;
        button.disabled = state === 'loading' || state === 'unsupported';
        button.setAttribute('aria-busy', state === 'loading' ? 'true' : 'false');
        if (state === 'active') {
            button.setAttribute('aria-pressed', 'true');
        } else {
            button.setAttribute('aria-pressed', 'false');
        }
    };

    const supported = 'Notification' in window
        && 'serviceWorker' in navigator
        && 'PushManager' in window;

    if (!supported) {
        setState('unsupported');
        return;
    }

    let sdk = null;

    // SDK Firebase baru diunduh saat notifikasi benar-benar dipakai, bukan
    // saat halaman lain dibuka.
    const loadSdk = async () => {
        if (sdk) return sdk;

        const appModule = await import('firebase/app');
        const messagingModule = await import('firebase/messaging');
        const app = appModule.getApps().length ? appModule.getApp() : appModule.initializeApp(config);

        sdk = { app, ...messagingModule };
        return sdk;
    };

    const ensureRegistration = async () => {
        if (registration) return registration;
        registration = await navigator.serviceWorker.register(swUrl, { scope: '/' });
        await navigator.serviceWorker.ready;
        return registration;
    };

    const ensureMessaging = async () => {
        if (messaging) return messaging;

        const { getMessaging, onMessage } = await loadSdk();
        const sw = await ensureRegistration();
        messaging = getMessaging(sdk.app, { serviceWorkerRegistration: sw });
        onMessage(messaging, showForegroundToast);
        return messaging;
    };

    const postToken = async (token) => {
        const response = await fetch(registerUrl, {
            method: 'POST',
            credentials: 'same-origin',
            signal: requestTimeout(),
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({
                token,
                platform: 'web',
                device_label: 'Peramban web',
            }),
        });

        if (!response.ok) {
            throw new Error(`Registrasi token gagal (${response.status})`);
        }
    };

    const removeToken = async (token) => {
        const response = await fetch(deleteUrl, {
            method: 'DELETE',
            credentials: 'same-origin',
            signal: requestTimeout(),
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({ token }),
        });

        if (!response.ok) {
            throw new Error(`Penghapusan token gagal (${response.status})`);
        }
    };

    const activate = async () => {
        setState('loading');

        const permission = await Notification.requestPermission();
        if (permission !== 'granted') {
            setState(permission === 'denied' ? 'blocked' : 'inactive');
            return;
        }

        const client = await ensureMessaging();
        const { getToken } = await loadSdk();
        const token = await getToken(client, {
            vapidKey: config.vapidKey,
            serviceWorkerRegistration: registration,
        });

        if (!token) {
            throw new Error('Token FCM kosong');
        }

        await postToken(token);
        writeStorage(STORAGE_TOKEN, token);
        writeStorage(STORAGE_ACTIVE, '1');
        setState('active');
    };

    // Token diambil ulang dari FCM bila penanda lokal tidak tersedia, sehingga
    // penghapusan tetap berjalan meski localStorage diblokir.
    const resolveToken = async () => {
        const stored = readStorage(STORAGE_TOKEN);
        if (stored) return stored;
        if (Notification.permission !== 'granted') return null;

        try {
            const client = await ensureMessaging();
            const { getToken } = await loadSdk();

            return await getToken(client, {
                vapidKey: config.vapidKey,
                serviceWorkerRegistration: registration,
            });
        } catch (error) {
            return null;
        }
    };

    const deactivate = async () => {
        setState('loading');
        const token = await resolveToken();

        if (token) {
            try {
                await removeToken(token);
            } catch (error) {
                // Token mungkin sudah tidak valid di server; token lokal tetap dibersihkan.
            }
        }

        try {
            const client = await ensureMessaging();
            const { deleteToken } = await loadSdk();
            await deleteToken(client);
        } catch (error) {
            // Peramban bisa menolak; penanda lokal tetap dibersihkan.
        }

        writeStorage(STORAGE_TOKEN, null);
        writeStorage(STORAGE_ACTIVE, null);
        setState('inactive');
    };

    button.addEventListener('click', async () => {
        try {
            if (root.dataset.pushState === 'active') {
                await deactivate();
            } else {
                await activate();
            }
        } catch (error) {
            setState(Notification.permission === 'denied' ? 'blocked' : 'inactive');
            status.textContent = 'Tidak dapat mengaktifkan notifikasi. Coba lagi.';
        }
    });

    if (Notification.permission === 'denied') {
        setState('blocked');
    } else if (Notification.permission === 'granted' && readStorage(STORAGE_TOKEN)) {
        setState('active');
        ensureMessaging().catch(() => {});
    } else {
        setState('inactive');
    }

    // Hapus token sebelum sesi berakhir agar perangkat ini berhenti menerima
    // notifikasi milik akun yang logout.
    document.querySelectorAll('[data-logout-form]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.pushCleaned === 'true') return;
            if (Notification.permission !== 'granted' && !readStorage(STORAGE_TOKEN)) return;

            event.preventDefault();
            form.dataset.pushCleaned = 'true';

            resolveToken()
                .then((token) => (token ? removeToken(token) : null))
                .catch(() => {})
                .finally(() => {
                    writeStorage(STORAGE_TOKEN, null);
                    writeStorage(STORAGE_ACTIVE, null);
                    form.requestSubmit();
                });
        });
    });
};
