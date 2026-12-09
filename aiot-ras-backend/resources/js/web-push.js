// Notifikasi web (FCM) untuk halaman aplikasi. Modul ini hanya dimuat bila
// layout memuat kontrol [data-web-push], sehingga halaman login/welcome tidak
// mengunduh SDK Firebase.

const STORAGE_TOKEN = 'aiot.webPush.token';
const STORAGE_ACTIVE = 'aiot.webPush.active';

// getToken() memakai jaringan internal SDK Firebase dan tidak memakai
// AbortSignal di bawah; batas 20 detik khusus POST pendaftaran token.
const REGISTER_TIMEOUT_MS = 20000;
const DELETE_TIMEOUT_MS = 5000;
const LOGOUT_TIMEOUT_MS = 1000;
const SERVICE_WORKER_TIMEOUT_MS = 15000;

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

const timeoutSignal = (milliseconds) => {
    try {
        return AbortSignal.timeout(milliseconds);
    } catch (error) {
        return undefined;
    }
};

const taggedError = (code, message, cause) => {
    const error = new Error(message);
    error.code = code;

    if (cause) {
        error.cause = cause;
    }

    return error;
};

const errorCode = (error) => {
    if (error && typeof error.code === 'string' && error.code !== '') {
        return error.code;
    }

    if (error && typeof error.name === 'string' && error.name !== '' && error.name !== 'Error') {
        return error.name;
    }

    return 'unknown';
};

// Petunjuk singkat agar kode galat bisa langsung ditindaklanjuti.
const errorHints = {
    SecurityError: 'Service worker memerlukan HTTPS atau localhost.',
    'service-worker/register-timeout': 'Pendaftaran service worker melewati batas waktu.',
    'service-worker/ready-timeout': 'Service worker tidak menjadi aktif; muat ulang halaman.',
    'messaging/token-subscribe-failed': 'Periksa VAPID, pembatasan kunci API, proyek Firebase, dan koneksi ke layanan push.',
    'messaging/failed-service-worker-registration': 'Service worker gagal dipasang; muat ulang halaman.',
    'messaging/permission-blocked': 'Izin notifikasi diblokir peramban.',
    'api/timeout': 'Jaringan lambat; coba lagi.',
    'api/network': 'Koneksi ke server gagal; coba lagi.',
    'api/http-401': 'Sesi berakhir; masuk ulang.',
    'api/http-419': 'Sesi/CSRF kedaluwarsa; muat ulang halaman.',
    'api/http-422': 'Token ditolak validasi server.',
};

const withTimeout = (promise, milliseconds, code) => new Promise((resolve, reject) => {
    const timer = window.setTimeout(
        () => reject(taggedError(code, `Batas waktu ${milliseconds} ms habis`)),
        milliseconds
    );

    Promise.resolve(promise).then(
        (value) => {
            window.clearTimeout(timer);
            resolve(value);
        },
        (error) => {
            window.clearTimeout(timer);
            reject(error);
        }
    );
});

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

    // Tautan ke kolam bila payload membawa pond_id (termasuk deteksi kamera).
    const pondId = data.pond_id ? String(data.pond_id) : null;
    if (pondId) {
        const link = document.createElement('a');
        link.href = `/ponds/${pondId}`;
        link.className = 'mt-1 inline-block font-semibold underline';
        link.textContent = 'Lihat kolam';
        text.append(document.createElement('br'), link);
    }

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
    let sdk = null;

    const label = button.querySelector('[data-web-push-label]');

    const setState = (state) => {
        const labels = stateLabels[state] || stateLabels.inactive;
        if (label) label.textContent = labels.button;
        status.textContent = labels.status;
        root.dataset.pushState = state;
        button.disabled = state === 'loading' || state === 'unsupported';
        button.setAttribute('aria-busy', state === 'loading' ? 'true' : 'false');
        button.setAttribute('aria-pressed', state === 'active' ? 'true' : 'false');
    };

    // Jangan pernah mencetak token atau kunci publik ke konsol/laporan.
    const redact = (value) => {
        let text = String(value ?? '');

        [config.apiKey, config.vapidKey, readStorage(STORAGE_TOKEN)].forEach((secret) => {
            if (secret && String(secret).length >= 6) {
                text = text.split(String(secret)).join('[disembunyikan]');
            }
        });

        return text;
    };

    // Tampilkan langkah + kode galat yang ringkas, mis.
    // "Gagal (langkah: getToken, kode: messaging/token-subscribe-failed)."
    const fail = (step, error) => {
        const code = errorCode(error);
        const message = redact(error?.message || error || 'Galat tanpa pesan');

        console.error(`[web-push] ${step} gagal`, { step, code, message });

        const hint = errorHints[code] || 'Coba lagi.';

        if (label) label.textContent = stateLabels.inactive.button;
        status.textContent = `Gagal (langkah: ${step}, kode: ${code}). ${hint}`;
        root.dataset.pushState = 'error';
        button.disabled = false;
        button.setAttribute('aria-busy', 'false');
        button.setAttribute('aria-pressed', 'false');
    };

    const supported = 'Notification' in window
        && 'serviceWorker' in navigator
        && 'PushManager' in window;

    if (!supported) {
        setState('unsupported');
        return;
    }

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

        registration = await withTimeout(
            navigator.serviceWorker.register(swUrl, { scope: '/' }),
            SERVICE_WORKER_TIMEOUT_MS,
            'service-worker/register-timeout'
        );
        await withTimeout(
            navigator.serviceWorker.ready,
            SERVICE_WORKER_TIMEOUT_MS,
            'service-worker/ready-timeout'
        );

        return registration;
    };

    const startMessaging = async (sw) => {
        if (messaging) return messaging;

        const { getMessaging, onMessage } = await loadSdk();
        messaging = getMessaging(sdk.app, { serviceWorkerRegistration: sw });
        onMessage(messaging, showForegroundToast);
        return messaging;
    };

    const ensureMessaging = async () => {
        if (messaging) return messaging;
        const sw = await ensureRegistration();
        return startMessaging(sw);
    };

    const postToken = async (token) => {
        let response;

        try {
            response = await fetch(registerUrl, {
                method: 'POST',
                credentials: 'same-origin',
                signal: timeoutSignal(REGISTER_TIMEOUT_MS),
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
        } catch (error) {
            const timedOut = error?.name === 'TimeoutError' || error?.name === 'AbortError';

            throw taggedError(
                timedOut ? 'api/timeout' : 'api/network',
                error?.message || 'Permintaan pendaftaran token gagal',
                error
            );
        }

        if (!response.ok) {
            throw taggedError(`api/http-${response.status}`, `Pendaftaran token ditolak (${response.status})`);
        }
    };

    const removeToken = async (token) => {
        let response;

        try {
            response = await fetch(deleteUrl, {
                method: 'DELETE',
                credentials: 'same-origin',
                signal: timeoutSignal(DELETE_TIMEOUT_MS),
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({ token }),
            });
        } catch (error) {
            const timedOut = error?.name === 'TimeoutError' || error?.name === 'AbortError';

            throw taggedError(
                timedOut ? 'api/timeout' : 'api/network',
                error?.message || 'Permintaan hapus token gagal',
                error
            );
        }

        if (!response.ok) {
            throw taggedError(`api/http-${response.status}`, `Hapus token ditolak (${response.status})`);
        }
    };

    const activate = async () => {
        setState('loading');

        let permission;

        try {
            permission = await Notification.requestPermission();
        } catch (error) {
            fail('requestPermission', error);
            return;
        }

        if (permission === 'denied') {
            console.error('[web-push] requestPermission gagal', {
                step: 'requestPermission',
                code: 'notification/denied',
                message: 'Izin notifikasi ditolak pengguna',
            });
            setState('blocked');
            return;
        }

        if (permission !== 'granted') {
            setState('inactive');
            return;
        }

        try {
            await loadSdk();
        } catch (error) {
            fail('loadSdk', error);
            return;
        }

        let sw;

        try {
            sw = await ensureRegistration();
        } catch (error) {
            fail('serviceWorker', error);
            return;
        }

        let client;

        try {
            client = await startMessaging(sw);
        } catch (error) {
            fail('messaging', error);
            return;
        }

        let token;

        try {
            const { getToken } = await loadSdk();
            token = await getToken(client, {
                vapidKey: config.vapidKey,
                serviceWorkerRegistration: sw,
            });
        } catch (error) {
            fail('getToken', error);
            return;
        }

        if (!token) {
            fail('getToken', taggedError('messaging/empty-token', 'Token FCM kosong'));
            return;
        }

        try {
            await postToken(token);
        } catch (error) {
            fail('registerToken', error);
            return;
        }

        writeStorage(STORAGE_TOKEN, token);
        writeStorage(STORAGE_ACTIVE, '1');
        setState('active');
    };

    // Token diambil ulang dari FCM bila penanda lokal tidak tersedia, sehingga
    // penghapusan tetap berjalan meski localStorage diblokir. Hanya dipakai
    // untuk tombol nonaktifkan, BUKAN untuk logout.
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
            fail('activate', error);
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

    // Logout tidak boleh menunggu jaringan. Bila penanda lokal "aktif" ada,
    // kirim DELETE secara fire-and-forget dengan keepalive dan tenggat 1 detik;
    // form tetap langsung terkirim tanpa preventDefault dan tanpa getToken.
    document.querySelectorAll('[data-logout-form]').forEach((form) => {
        form.addEventListener('submit', () => {
            if (readStorage(STORAGE_ACTIVE) !== '1') return;

            const token = readStorage(STORAGE_TOKEN);
            if (!token) return;

            writeStorage(STORAGE_TOKEN, null);
            writeStorage(STORAGE_ACTIVE, null);

            try {
                fetch(deleteUrl, {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    keepalive: true,
                    signal: timeoutSignal(LOGOUT_TIMEOUT_MS),
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                    body: JSON.stringify({ token }),
                }).catch(() => {});
            } catch (error) {
                // Navigasi logout tetap berjalan meski permintaan tidak terkirim.
            }
        });
    });
};
