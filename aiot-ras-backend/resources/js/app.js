import './bootstrap';
import Alpine from 'alpinejs';
import './chart-module';

window.Alpine = Alpine;
Alpine.start();

// Mengelola fokus untuk dialog modal Blade dan drawer navigasi mobile.
(() => {
    const selector = '[role="dialog"][aria-modal="true"]';
    let activeDialog = null;
    let returnFocus = null;
    let openingControl = null;

    const isVisible = (element) => {
        if (!element.isConnected || getComputedStyle(element).display === 'none') return false;
        return element.getClientRects().length > 0;
    };

    const focusableWithin = (dialog) => Array.from(dialog.querySelectorAll(
        'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
    )).filter((element) => isVisible(element) && element.getAttribute('aria-hidden') !== 'true');

    const syncDialog = () => {
        const visibleDialogs = Array.from(document.querySelectorAll(selector)).filter(isVisible);
        const nextDialog = visibleDialogs.length ? visibleDialogs[visibleDialogs.length - 1] : null;

        if (nextDialog && nextDialog !== activeDialog) {
            if (!activeDialog) returnFocus = openingControl || document.activeElement;
            activeDialog = nextDialog;
            openingControl = null;

            requestAnimationFrame(() => {
                if (activeDialog !== nextDialog || !isVisible(nextDialog)) return;
                const first = focusableWithin(nextDialog)[0];
                if (first) first.focus();
                else {
                    nextDialog.setAttribute('tabindex', '-1');
                    nextDialog.focus();
                }
            });
            return;
        }

        if (!nextDialog && activeDialog) {
            activeDialog = null;
            const target = returnFocus;
            returnFocus = null;
            requestAnimationFrame(() => {
                if (target?.isConnected) target.focus();
            });
        }
    };

    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const control = target?.closest('button, a[href]');
        if (control && !control.closest(selector)) openingControl = control;
    }, true);

    document.addEventListener('keydown', (event) => {
        if (!activeDialog || !isVisible(activeDialog)) return;

        if (event.key === 'Escape') {
            const closeControl = activeDialog.querySelector('[aria-label^="Tutup"]')
                || Array.from(activeDialog.querySelectorAll('button')).find((button) => button.textContent.trim().toLocaleLowerCase('id') === 'batal');
            if (closeControl) {
                event.preventDefault();
                closeControl.click();
            }
            return;
        }

        if (event.key !== 'Tab') return;
        const controls = focusableWithin(activeDialog);
        if (controls.length === 0) {
            event.preventDefault();
            activeDialog.focus();
            return;
        }

        const first = controls[0];
        const last = controls[controls.length - 1];
        if (event.shiftKey && (document.activeElement === first || !activeDialog.contains(document.activeElement))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !activeDialog.contains(document.activeElement))) {
            event.preventDefault();
            first.focus();
        }
    });

    document.addEventListener('focusin', (event) => {
        if (activeDialog && isVisible(activeDialog) && !activeDialog.contains(event.target)) {
            (focusableWithin(activeDialog)[0] || activeDialog).focus();
        }
    });

    new MutationObserver(syncDialog).observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['aria-modal', 'role', 'style', 'hidden'],
        childList: true,
        subtree: true,
    });
    syncDialog();
})();

// Enhancement bersama untuk login, formulir admin, dialog keluar, dan pesan flash.
(() => {
    const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches ?? false;

    const setFieldError = (field, message) => {
        const form = field.closest('[data-login-form]');
        const error = form?.querySelector(`[data-login-${field.dataset.loginField}-error]`);
        if (!error) return;

        error.querySelector('[data-login-error-text]').textContent = message;
        error.hidden = !message;
        if (message) field.setAttribute('aria-invalid', 'true');
        else field.removeAttribute('aria-invalid');
    };

    const loginMessage = (field) => {
        if (!field.value.trim()) {
            return field.dataset.loginField === 'email' ? 'Masukkan alamat email.' : 'Masukkan kata sandi.';
        }
        if (field.dataset.loginField === 'email' && field.validity.typeMismatch) {
            return 'Masukkan alamat email yang valid.';
        }
        return '';
    };

    document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
        const field = toggle.closest('div')?.querySelector('#password');
        if (!field) return;

        toggle.addEventListener('click', () => {
            const revealing = field.type === 'password';
            field.type = revealing ? 'text' : 'password';
            toggle.setAttribute('aria-pressed', String(revealing));
            toggle.setAttribute('aria-label', revealing ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
            field.focus();
        });
    });

    document.querySelectorAll('[data-login-form]').forEach((form) => {
        const fields = Array.from(form.querySelectorAll('[data-login-field]'));
        const summary = form.querySelector('[data-login-error-summary]');
        const password = fields.find((field) => field.dataset.loginField === 'password');
        const capsWarning = form.querySelector('[data-caps-lock-warning]');

        fields.forEach((field) => {
            field.addEventListener('blur', () => {
                field.dataset.touched = 'true';
                setFieldError(field, loginMessage(field));
                if (summary && fields.every((item) => !loginMessage(item))) summary.classList.add('hidden');
            });
            field.addEventListener('input', () => {
                if (field.dataset.touched === 'true') {
                    setFieldError(field, loginMessage(field));
                    if (summary && fields.every((item) => !loginMessage(item))) summary.classList.add('hidden');
                }
            });
        });

        form.addEventListener('invalid', (event) => {
            const field = event.target;
            if (!(field instanceof HTMLInputElement) || !field.matches('[data-login-field]')) return;
            event.preventDefault();
            field.dataset.touched = 'true';
            setFieldError(field, loginMessage(field));
            if (summary) {
                summary.textContent = 'Periksa kembali alamat email dan kata sandi.';
                summary.classList.remove('hidden');
            }
            requestAnimationFrame(() => fields.find((item) => !item.checkValidity())?.focus());
        }, true);

        password?.addEventListener('keydown', (event) => {
            if (capsWarning) capsWarning.hidden = !event.getModifierState('CapsLock');
        });
        password?.addEventListener('keyup', (event) => {
            if (capsWarning) capsWarning.hidden = !event.getModifierState('CapsLock');
        });
        password?.addEventListener('blur', () => {
            if (capsWarning) capsWarning.hidden = true;
        });

        form.addEventListener('submit', (event) => {
            const invalid = fields.find((field) => Boolean(loginMessage(field)));
            if (invalid) {
                event.preventDefault();
                fields.forEach((field) => {
                    field.dataset.touched = 'true';
                    setFieldError(field, loginMessage(field));
                });
                if (summary) {
                    summary.textContent = 'Periksa kembali alamat email dan kata sandi.';
                    summary.classList.remove('hidden');
                }
                invalid.focus();
                return;
            }

            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }

            form.dataset.submitting = 'true';
            form.setAttribute('aria-busy', 'true');
            Array.from(form.elements).forEach((control) => {
                if (!(control instanceof HTMLInputElement || control instanceof HTMLSelectElement || control instanceof HTMLTextAreaElement)
                    || control.disabled || control.type === 'hidden' || !control.name) return;

                if ((control.type === 'checkbox' || control.type === 'radio') && !control.checked) {
                    control.dataset.loginDisabled = 'true';
                    control.disabled = true;
                    return;
                }
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = control.name;
                hidden.value = control.value;
                hidden.dataset.submitPreserved = 'true';
                form.append(hidden);
                control.dataset.loginDisabled = 'true';
                control.disabled = true;
            });

            const submit = form.querySelector('[data-login-submit]');
            if (submit) {
                submit.dataset.originalMarkup = submit.innerHTML;
                submit.disabled = true;
                submit.classList.add('is-loading');
                const spinner = document.createElement('span');
                spinner.className = 'loading-spinner';
                spinner.setAttribute('aria-hidden', 'true');
                const label = document.createElement('span');
                label.textContent = 'Memproses…';
                submit.replaceChildren(spinner, label);
            }

            document.querySelectorAll('[data-google-login]').forEach((link) => {
                link.setAttribute('aria-disabled', 'true');
                link.tabIndex = -1;
                link.classList.add('is-busy');
            });
        });
    });

    document.querySelectorAll('[data-google-login]').forEach((link) => {
        let redirecting = false;
        link.addEventListener('click', (event) => {
            if (redirecting || link.getAttribute('aria-disabled') === 'true') {
                event.preventDefault();
                return;
            }
            redirecting = true;
            link.setAttribute('aria-disabled', 'true');
            link.tabIndex = -1;
            link.classList.add('is-busy');
            const label = link.querySelector('[data-google-login-label]');
            if (label) label.textContent = 'Mengarahkan ke Google…';
        });
    });

    // Login yang dirender kembali setelah galat server selalu mulai dalam keadaan siap.
    if (document.querySelector('[data-login-server-errors]')) {
        const email = document.querySelector('[data-login-field="email"]');
        document.querySelector('[data-login-server-errors]').classList.add('has-server-error');
        email?.focus();
    }

    const setLoading = (button, label) => {
        if (!button || button.disabled) return;
        button.dataset.originalMarkup = button.innerHTML;
        button.disabled = true;
        button.classList.add('is-loading');
        const spinner = document.createElement('span');
        spinner.className = 'loading-spinner';
        spinner.setAttribute('aria-hidden', 'true');
        const text = document.createElement('span');
        text.textContent = label;
        button.replaceChildren(spinner, text);
    };

    document.querySelectorAll('form[data-submit-feedback]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }
            form.dataset.submitting = 'true';
            form.setAttribute('aria-busy', 'true');

            const isLogout = form.matches('[data-logout-form]');
            const button = isLogout
                ? document.querySelector('[data-logout-confirm]')
                : (event.submitter || form.querySelector('button[type="submit"], input[type="submit"]'));
            if (button) {
                if (isLogout) {
                    button.dataset.originalMarkup = button.innerHTML;
                    button.classList.add('is-loading');
                    const spinner = document.createElement('span');
                    spinner.className = 'loading-spinner';
                    spinner.setAttribute('aria-hidden', 'true');
                    const label = document.createElement('span');
                    label.setAttribute('data-logout-confirm-label', '');
                    label.textContent = 'Memproses…';
                    button.replaceChildren(spinner, label);
                    button.disabled = true;
                } else {
                    setLoading(button, 'Menyimpan…');
                }
            }
        });
    });

    // "Gunakan lokasi saya" pada formulir kolam. Formulir tetap dapat diisi
    // manual bila JavaScript atau Geolocation API tidak tersedia.
    const restoreLoading = (button) => {
        if (!button) return;
        if (button.dataset.originalMarkup) {
            button.innerHTML = button.dataset.originalMarkup;
            delete button.dataset.originalMarkup;
        }
        button.disabled = false;
        button.classList.remove('is-loading');
    };

    document.querySelectorAll('[data-geo-locate]').forEach((button) => {
        const group = button.closest('[data-geo-location]');
        const latitude = group?.querySelector('[data-geo-latitude]');
        const longitude = group?.querySelector('[data-geo-longitude]');
        const status = group?.querySelector('[data-geo-status]');
        if (!group || !latitude || !longitude) return;

        const setStatus = (message, isError = false) => {
            if (!status) return;
            status.textContent = message;
            status.classList.toggle('text-danger', isError);
            status.classList.toggle('text-muted', !isError);
        };

        if (!('geolocation' in navigator)) {
            button.hidden = true;
            setStatus('Perangkat ini tidak mendukung penentuan lokasi. Isi koordinat secara manual.');
            return;
        }

        button.addEventListener('click', () => {
            if (button.disabled) return;

            setLoading(button, 'Mencari lokasi…');
            setStatus('Meminta izin lokasi…');

            navigator.geolocation.getCurrentPosition(
                (position) => {
                    latitude.value = position.coords.latitude.toFixed(7);
                    longitude.value = position.coords.longitude.toFixed(7);
                    latitude.dispatchEvent(new Event('input', { bubbles: true }));
                    longitude.dispatchEvent(new Event('input', { bubbles: true }));
                    setStatus('Koordinat diisi dari lokasi perangkat. Periksa lalu simpan.');
                    restoreLoading(button);
                },
                (error) => {
                    const messages = {
                        1: 'Izin lokasi ditolak. Isi koordinat secara manual.',
                        2: 'Lokasi tidak tersedia saat ini. Coba lagi atau isi manual.',
                        3: 'Waktu pencarian lokasi habis. Coba lagi atau isi manual.',
                    };
                    setStatus(messages[error.code] || 'Lokasi gagal diambil. Isi koordinat secara manual.', true);
                    restoreLoading(button);
                },
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 },
            );
        });
    });

    document.querySelectorAll('form[data-unsaved-form]').forEach((form) => {
        form.addEventListener('input', () => { form.dataset.dirty = 'true'; });
        form.addEventListener('change', () => { form.dataset.dirty = 'true'; });
        form.addEventListener('reset', () => { delete form.dataset.dirty; });
        form.addEventListener('submit', () => { form.dataset.submitting = 'true'; });
    });

    window.addEventListener('beforeunload', (event) => {
        const dirty = document.querySelector('form[data-unsaved-form][data-dirty="true"]:not([data-submitting="true"])');
        if (!dirty) return;
        event.preventDefault();
        event.returnValue = '';
    });

    const dismissToast = (toast) => {
        if (toast.dataset.dismissed === 'true') return;
        toast.dataset.dismissed = 'true';
        toast.classList.add('toast-dismissed');
        window.setTimeout(() => toast.remove(), reducedMotion ? 0 : 180);
    };

    document.querySelectorAll('[data-flash-toast]').forEach((toast) => {
        let remaining = 5000;
        let startedAt = Date.now();
        let timer = null;
        const resume = () => {
            if (timer || toast.matches(':hover') || toast.contains(document.activeElement)) return;
            startedAt = Date.now();
            timer = window.setTimeout(() => dismissToast(toast), remaining);
        };
        const pause = () => {
            if (!timer) return;
            window.clearTimeout(timer);
            timer = null;
            remaining = Math.max(0, remaining - (Date.now() - startedAt));
        };
        toast.addEventListener('pointerenter', pause);
        toast.addEventListener('pointerleave', resume);
        toast.addEventListener('focusin', pause);
        toast.addEventListener('focusout', () => requestAnimationFrame(resume));
        toast.querySelector('[data-toast-close]')?.addEventListener('click', () => dismissToast(toast));
        resume();
    });

    // Fokus/scroll ke galat server pertama; ringkasan galat tetap dirender oleh Blade.
    const invalidControl = document.querySelector('form[data-submit-feedback] [aria-invalid="true"]');
    if (invalidControl && !document.querySelector('[data-login-server-errors]')) {
        invalidControl.scrollIntoView({ block: 'center', behavior: 'auto' });
        invalidControl.focus({ preventScroll: true });
    }

    document.addEventListener('click', (event) => {
        const toggle = event.target instanceof Element ? event.target.closest('[data-theme-toggle]') : null;
        if (!toggle || reducedMotion) return;
        const root = document.documentElement;
        root.classList.add('theme-transition');
        window.setTimeout(() => root.classList.remove('theme-transition'), 200);
    }, true);

    document.querySelectorAll('[data-device-key-copy]').forEach((button) => {
        button.setAttribute('aria-live', 'polite');
    });

    window.addEventListener('pageshow', () => {
        document.querySelectorAll('form[data-submit-feedback], form[data-login-form]').forEach((form) => {
            delete form.dataset.submitting;
            form.removeAttribute('aria-busy');
            form.querySelectorAll('[data-submit-preserved]').forEach((input) => input.remove());
            form.querySelectorAll('button.is-loading, input.is-loading').forEach((button) => {
                if (button.dataset.originalMarkup) button.innerHTML = button.dataset.originalMarkup;
                delete button.dataset.originalMarkup;
                button.disabled = false;
                button.classList.remove('is-loading');
            });
            form.querySelectorAll('[data-login-disabled="true"]').forEach((field) => {
                if (field.dataset.loginDisabled === 'true') {
                    field.disabled = false;
                    delete field.dataset.loginDisabled;
                }
            });
        });
        document.querySelectorAll('[data-google-login]').forEach((link) => {
            link.removeAttribute('aria-disabled');
            link.removeAttribute('tabindex');
            link.classList.remove('is-busy');
            const label = link.querySelector('[data-google-login-label]');
            if (label) label.textContent = 'Masuk dengan Google';
        });
        const logoutConfirm = document.querySelector('[data-logout-confirm]');
        if (logoutConfirm) {
            if (logoutConfirm.dataset.originalMarkup) {
                logoutConfirm.innerHTML = logoutConfirm.dataset.originalMarkup;
                delete logoutConfirm.dataset.originalMarkup;
            }
            logoutConfirm.classList.remove('is-loading');
            logoutConfirm.disabled = false;
            const label = logoutConfirm.querySelector('[data-logout-confirm-label]');
            if (label) label.textContent = 'Keluar';
        }
    });
})();

// Model 3D hanya dimuat di halaman yang memuat wadahnya, dan hanya saat
// wadah mendekati viewport. Three.js tidak diunduh bila model tidak dibuka.
(() => {
    const roots = Array.from(document.querySelectorAll('[data-ras-model]'));
    if (!roots.length) return;

    let started = false;

    const showUnavailable = () => {
        roots.forEach((root) => {
            root.dataset.rasModelState = 'unavailable';
            const status = root.querySelector('[data-ras-model-status]');
            const text = root.querySelector('[data-ras-model-status-text]');
            const button = root.querySelector('[data-ras-model-load]');
            if (status) status.hidden = false;
            if (text) text.textContent = 'Model 3D tidak dapat dimuat. Daftar titik perangkat tetap tersedia di panel samping atau di bawah.';
            if (button) button.hidden = true;
        });
    };

    const start = () => {
        if (started) return;
        started = true;
        import('./ras-model.js')
            .then((module) => {
                roots.forEach((root) => module.initRasModel(root));
            })
            .catch(showUnavailable);
    };

    roots.forEach((root) => {
        const button = root.querySelector('[data-ras-model-load]');
        if (button) button.addEventListener('click', start);

        if (!('IntersectionObserver' in window)) {
            start();
            return;
        }

        const observer = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting)) {
                observer.disconnect();
                start();
            }
        }, { rootMargin: '320px 0px' });
        observer.observe(root);
    });
})();

// Notifikasi web (FCM) hanya dimuat di halaman aplikasi yang memuat kontrolnya.
// Halaman login dan welcome tidak mengunduh SDK Firebase.
(() => {
    if (!document.querySelector('[data-web-push]')) return;

    import('./web-push')
        .then((module) => module.initWebPush())
        .catch(() => {
            const status = document.querySelector('[data-web-push-status]');
            if (status) status.textContent = 'Notifikasi browser tidak dapat dimuat.';
        });
})();

// Kartu Prediksi AI hanya ada di Detail Kolam. Modul diunduh dari potongan
// terpisah supaya halaman lain tidak memuat kode prediksi.
(() => {
    if (!document.querySelector('[data-forecast-card]')) return;

    import('./forecast-card')
        .then((module) => module.initForecastCard())
        .catch(() => {
            const status = document.querySelector('[data-forecast-status]');
            if (status) status.textContent = 'Prediksi tidak dapat dimuat. Muat ulang halaman ini.';
        });
})();

// Kartu "Deteksi kamera" juga hanya ada di Detail Kolam. Modul dimuat terpisah
// agar halaman lain tidak mengunduh kode deteksi maupun pembaca snapshot.
(() => {
    if (!document.querySelector('[data-detection-card]')) return;

    import('./detection-card')
        .then((module) => module.initDetectionCard())
        .catch(() => {
            const status = document.querySelector('[data-detection-status]');
            if (status) status.textContent = 'Deteksi kamera tidak dapat dimuat. Muat ulang halaman ini.';
        });
})();
