/**
 * Kartu "Deteksi kamera" pada Detail Kolam.
 *
 * Kerangka kartu dirender oleh Blade; modul ini mengambil data dari endpoint
 * /api/v1/ponds/{pond}/detections dan /detections/latest memakai sesi web.
 * Modul hanya dimuat bila halaman memuat [data-detection-card].
 *
 * Snapshot tidak pernah memakai URL publik: berkas diambil lewat fetch dengan
 * kredensial sesi, lalu ditampilkan sebagai blob URL yang dilepaskan kembali.
 * Tidak ada warna yang ditulis di sini; chip memakai templat Blade.
 */

const WIB = 'Asia/Jakarta';
const MAX_RECOMMENDATIONS = 3;
const PER_PAGE = 10;

const MODE_LABELS = { kolam: 'Kolam', sampel: 'Sampel' };

class DetectionRequestError extends Error {}
class DetectionSessionExpired extends Error {}

function setVisible(element, visible) {
    if (!element) return;
    element.hidden = !visible;
    element.style.display = visible ? '' : 'none';
}

function createElement(tag, className, text) {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== undefined && text !== null) element.textContent = text;

    return element;
}

class DetectionCard {
    constructor(root) {
        this.root = root;
        this.latestUrl = root.dataset.detectionLatestUrl || '';
        this.historyUrl = root.dataset.detectionHistoryUrl || '';
        this.reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches ?? false;

        this.statusEl = root.querySelector('[data-detection-status]');
        this.loadingEl = root.querySelector('[data-detection-loading]');
        this.errorEl = root.querySelector('[data-detection-error]');
        this.errorText = root.querySelector('[data-detection-error-text]');
        this.emptyEl = root.querySelector('[data-detection-empty]');
        this.emptyTitle = root.querySelector('[data-detection-empty-title]');
        this.emptyText = root.querySelector('[data-detection-empty-text]');
        this.content = root.querySelector('[data-detection-content]');
        this.latestEl = root.querySelector('[data-detection-latest]');
        this.recommendationsWrap = root.querySelector('[data-detection-recommendations-wrap]');
        this.recommendationsEl = root.querySelector('[data-detection-recommendations]');
        this.historySection = root.querySelector('[data-detection-history-section]');
        this.historyBody = root.querySelector('[data-detection-history-body]');
        this.historySummary = root.querySelector('[data-detection-history-summary]');
        this.pageInfo = root.querySelector('[data-detection-page-info]');
        this.prevButton = root.querySelector('[data-detection-prev]');
        this.nextButton = root.querySelector('[data-detection-next]');
        this.refreshButton = root.querySelector('[data-detection-refresh]');
        this.refreshLabel = root.querySelector('[data-detection-refresh-label]');
        this.retryButton = root.querySelector('[data-detection-retry]');
        this.filtersForm = root.querySelector('[data-detection-filters]');
        this.filterLabel = root.querySelector('[data-detection-filter-label]');
        this.filterMode = root.querySelector('[data-detection-filter-mode]');
        this.filterFrom = root.querySelector('[data-detection-filter-from]');
        this.filterTo = root.querySelector('[data-detection-filter-to]');
        this.dialog = root.querySelector('[data-detection-dialog]');
        this.dialogImg = root.querySelector('[data-detection-dialog-img]');
        this.dialogCaption = root.querySelector('[data-detection-dialog-caption]');
        this.dialogError = root.querySelector('[data-detection-dialog-error]');
        this.dialogClose = root.querySelector('[data-detection-dialog-close]');
        this.dialogBackdrop = root.querySelector('[data-detection-dialog-backdrop]');

        this.page = 1;
        this.lastPage = 1;
        this.loading = false;
        this.historyLoading = false;
        this.objectUrls = new Set();
        this.dialogObjectUrl = null;
        this.thumbnailObserver = null;
    }

    init() {
        if (this.root.dataset.detectionReady === '1' || !this.latestUrl || !this.historyUrl) return;
        this.root.dataset.detectionReady = '1';

        this.refreshButton?.addEventListener('click', () => this.load());
        this.retryButton?.addEventListener('click', () => this.load());

        this.filtersForm?.addEventListener('submit', (event) => {
            event.preventDefault();
            this.applyFilters(true);
        });

        [this.filterLabel, this.filterMode, this.filterFrom, this.filterTo].forEach((element) => {
            element?.addEventListener('change', () => this.applyFilters(false));
        });

        this.prevButton?.addEventListener('click', () => this.changePage(this.page - 1));
        this.nextButton?.addEventListener('click', () => this.changePage(this.page + 1));
        this.dialogClose?.addEventListener('click', () => this.closeDialog());
        this.dialogBackdrop?.addEventListener('click', () => this.closeDialog());
        this.dialogImg?.addEventListener('error', () => this.showDialogError());
        window.addEventListener('pagehide', () => this.releaseObjectUrls());

        this.load();
    }

    setStatus(message) {
        if (this.statusEl) this.statusEl.textContent = message;
    }

    setBusy(busy) {
        if (busy) this.root.setAttribute('aria-busy', 'true');
        else this.root.removeAttribute('aria-busy');

        if (this.refreshButton) this.refreshButton.disabled = busy;
        if (this.refreshLabel) this.refreshLabel.textContent = busy ? 'Memuat…' : 'Segarkan';
        if (this.filtersForm) {
            this.filtersForm.querySelectorAll('button, select, input').forEach((control) => {
                control.disabled = busy;
            });
        }
    }

    async load() {
        if (this.loading) return;

        this.loading = true;
        this.setBusy(true);
        this.closeDialog();
        this.releaseSnapshots();

        setVisible(this.errorEl, false);
        setVisible(this.emptyEl, false);
        setVisible(this.content, false);
        setVisible(this.loadingEl, true);
        this.setStatus('Memuat deteksi…');

        try {
            const [latest, history] = await Promise.all([
                this.request(this.latestUrl),
                this.request(this.historyUrlWithPage(1)),
            ]);

            this.page = 1;
            this.renderLatest(latest);
            this.renderHistory(history);

            const hasDetections = Boolean(latest && latest.has_detections);
            setVisible(this.loadingEl, false);
            setVisible(this.emptyEl, !hasDetections);
            setVisible(this.content, hasDetections);

            if (hasDetections) {
                this.setStatus('Deteksi diperbarui.');
            } else {
                if (this.emptyTitle) this.emptyTitle.textContent = 'Belum ada deteksi kamera';
                if (this.emptyText) {
                    this.emptyText.textContent = 'Perangkat kamera belum mengirimkan hasil deteksi untuk kolam ini.';
                }
                this.setStatus('Belum ada deteksi kamera untuk kolam ini.');
            }
        } catch (error) {
            if (error instanceof DetectionSessionExpired) return;
            this.showError(error, 'Deteksi gagal dimuat.');
        } finally {
            this.loading = false;
            this.setBusy(false);
        }
    }

    async loadHistory(page) {
        if (this.historyLoading) return;

        this.historyLoading = true;
        this.closeDialog();
        this.releaseSnapshots();
        setVisible(this.errorEl, false);
        this.setStatus('Memuat riwayat deteksi…');
        this.syncPagination();

        try {
            const payload = await this.request(this.historyUrlWithPage(page));
            this.renderHistory(payload);
            this.setStatus('Riwayat deteksi diperbarui.');
        } catch (error) {
            if (error instanceof DetectionSessionExpired) return;
            this.showError(error, 'Riwayat deteksi gagal dimuat.');
        } finally {
            this.historyLoading = false;
            this.syncPagination();
        }
    }

    showError(error, fallbackStatus) {
        setVisible(this.loadingEl, false);
        setVisible(this.errorEl, true);

        const message = error instanceof DetectionRequestError
            ? error.message
            : 'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.';

        if (this.errorText) this.errorText.textContent = message;
        this.setStatus(fallbackStatus);
    }

    async request(url) {
        let response;

        try {
            response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
        } catch {
            throw new DetectionRequestError('Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.');
        }

        if (response.status === 401) {
            this.setStatus('Sesi Anda berakhir. Mengarahkan ke halaman masuk…');
            window.location.assign('/login');
            throw new DetectionSessionExpired('sesi berakhir');
        }

        if (!response.ok) {
            throw new DetectionRequestError(this.messageForStatus(response.status));
        }

        try {
            return await response.json();
        } catch {
            throw new DetectionRequestError('Respons server tidak dapat dibaca. Coba lagi.');
        }
    }

    messageForStatus(status) {
        if (status === 403) return 'Anda tidak memiliki akses untuk melihat deteksi kolam ini.';
        if (status === 404) return 'Kolam atau deteksi tidak ditemukan. Muat ulang halaman ini.';
        if (status === 429) return 'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.';
        if (status >= 500) return 'Server gagal menyiapkan deteksi. Coba lagi beberapa saat.';

        return `Deteksi gagal dimuat (kode ${status}). Coba lagi.`;
    }

    historyUrlWithPage(page) {
        const params = new URLSearchParams({
            per_page: String(PER_PAGE),
            page: String(page),
        });

        const label = this.filterLabel?.value || '';
        const mode = this.filterMode?.value || '';
        const from = this.filterFrom?.value || '';
        const to = this.filterTo?.value || '';

        if (label) params.set('label', label);
        if (mode) params.set('source_mode', mode);
        // Rentang tanggal diartikan sebagai hari WIB, bukan UTC.
        if (from) params.set('from', `${from}T00:00:00+07:00`);
        if (to) params.set('to', `${to}T23:59:59+07:00`);

        return `${this.historyUrl}?${params.toString()}`;
    }

    applyFilters(scrollToHistory) {
        this.page = 1;
        this.loadHistory(1);

        if (scrollToHistory && this.historySection) {
            this.historySection.scrollIntoView({
                behavior: this.reducedMotion ? 'auto' : 'smooth',
                block: 'nearest',
            });
        }
    }

    changePage(page) {
        if (this.historyLoading) return;
        if (page < 1 || page > this.lastPage || page === this.page) return;

        this.loadHistory(page);
    }

    syncPagination() {
        if (this.pageInfo) {
            this.pageInfo.textContent = `Halaman ${this.page} dari ${this.lastPage}`;
        }
        if (this.prevButton) this.prevButton.disabled = this.historyLoading || this.page <= 1;
        if (this.nextButton) this.nextButton.disabled = this.historyLoading || this.page >= this.lastPage;
    }

    renderLatest(payload) {
        const labels = Array.isArray(payload?.labels) ? payload.labels : [];

        if (this.latestEl) {
            const fragment = document.createDocumentFragment();
            labels.forEach((item) => fragment.appendChild(this.buildLatestItem(item)));
            this.latestEl.replaceChildren(fragment);
        }

        this.renderRecommendations(payload?.recommendations);
    }

    buildLatestItem(item) {
        const data = item && typeof item === 'object' ? item : {};
        const block = createElement('li', 'min-w-0 rounded-xl border border-border bg-surface-alt/40 p-3');

        const header = createElement('div', 'flex flex-wrap items-center gap-2');
        header.appendChild(createElement(
            'span',
            'text-sm font-semibold text-text break-words',
            data.label_name || 'Tidak dikenal'
        ));

        // Label tak dikenal tidak diberi tingkat peringatan.
        if (data.known !== false) {
            const chip = this.chip(data.level);
            if (chip) header.appendChild(chip);
        }

        const mode = this.modeChip(data.source_mode);
        if (mode) header.appendChild(mode);

        block.appendChild(header);

        const list = createElement('dl', 'mt-2 grid grid-cols-2 gap-2');
        const addItem = (term, value) => {
            const wrap = createElement('div', 'min-w-0');
            wrap.appendChild(createElement('dt', 'text-xs text-muted', term));
            wrap.appendChild(createElement('dd', 'font-tabular text-sm font-semibold text-text', value));
            list.appendChild(wrap);
        };

        addItem('Keyakinan', this.formatPercent(data.confidence));
        addItem('Jumlah', `${this.formatCount(data.count)} ikan`);
        addItem('Total terdeteksi', `${this.formatCount(data.total_count)} ikan`);
        addItem('Terakhir', this.formatTime(data.latest_detected_at));
        block.appendChild(list);

        if (data.known === false) {
            block.appendChild(createElement(
                'p',
                'mt-2 text-xs text-muted',
                'Label tidak dikenali katalog. Konfirmasi kondisi ikan secara langsung kepada petugas atau ahli.'
            ));
        }

        return block;
    }

    renderRecommendations(recommendations) {
        if (!this.recommendationsEl) return;

        const list = Array.isArray(recommendations)
            ? recommendations.filter((item) => item && typeof item === 'object').slice(0, MAX_RECOMMENDATIONS)
            : [];

        this.recommendationsEl.replaceChildren();
        setVisible(this.recommendationsWrap, list.length > 0);

        list.forEach((recommendation) => {
            const item = createElement('li', 'rounded-xl border border-border bg-surface-alt/40 p-3');
            const header = createElement('div', 'flex flex-wrap items-center gap-2');

            const chip = this.chip(recommendation.level);
            if (chip) header.appendChild(chip);

            header.appendChild(createElement(
                'span',
                'text-xs font-semibold text-text',
                recommendation.label || 'Dugaan awal'
            ));
            item.appendChild(header);

            if (recommendation.message) {
                item.appendChild(createElement('p', 'mt-2 text-xs font-semibold text-text', recommendation.message));
            }
            if (recommendation.reason) {
                item.appendChild(createElement('p', 'mt-1 text-xs text-muted', recommendation.reason));
            }

            this.recommendationsEl.appendChild(item);
        });
    }

    renderHistory(payload) {
        if (!this.historyBody) return;

        const rows = Array.isArray(payload?.data) ? payload.data : [];
        this.page = Number(payload?.meta?.current_page) || this.page;
        this.lastPage = Number(payload?.meta?.last_page) || 1;

        const fragment = document.createDocumentFragment();

        rows.forEach((row) => fragment.appendChild(this.buildHistoryRow(row)));

        if (!rows.length) {
            const row = document.createElement('tr');
            const cell = createElement('td', 'px-3 py-4 text-center text-xs text-muted', 'Belum ada deteksi pada filter ini.');
            cell.colSpan = 7;
            row.appendChild(cell);
            fragment.appendChild(row);
        }

        this.historyBody.replaceChildren(fragment);

        if (this.historySummary) {
            const total = Number(payload?.meta?.total);
            this.historySummary.textContent = rows.length
                ? `${this.formatCount(total)} deteksi, halaman ${this.page} dari ${this.lastPage}`
                : 'Tidak ada deteksi pada filter ini.';
        }

        this.syncPagination();
        this.observeThumbnails();
    }

    buildHistoryRow(row) {
        const data = row && typeof row === 'object' ? row : {};
        const tr = createElement('tr', 'hover:bg-surface-alt/50');

        tr.appendChild(this.cell('Snapshot', this.buildThumbnail(data), 'px-3 py-2'));
        tr.appendChild(this.cell('Waktu (WIB)', createElement('span', 'font-tabular text-muted', this.formatTime(data.detected_at))));
        tr.appendChild(this.cell('Label', createElement('span', 'font-semibold', data.label_name || 'Tidak dikenal')));
        tr.appendChild(this.cell('Tingkat', this.levelInline(data)));
        tr.appendChild(this.cell('Keyakinan', createElement('span', 'font-tabular', this.formatPercent(data.confidence)), 'px-3 py-2 text-right'));
        tr.appendChild(this.cell('Jumlah', createElement('span', 'font-tabular', `${this.formatCount(data.count)} ikan`), 'px-3 py-2 text-right'));
        tr.appendChild(this.cell('Mode', createElement('span', '', MODE_LABELS[data.source_mode] || data.source_mode || '—')));

        return tr;
    }

    cell(label, content, className = 'px-3 py-2') {
        const td = createElement('td', className);
        td.dataset.label = label;
        td.appendChild(content);

        return td;
    }

    levelInline(data) {
        if (data.known === false) {
            return createElement('span', 'text-xs text-muted', 'Tidak dikenal');
        }

        const chip = this.chip(data.level);

        return chip || createElement('span', 'text-xs text-muted', 'Info');
    }

    buildThumbnail(data) {
        if (!data.snapshot_available || !data.snapshot_url) {
            return createElement('span', 'inline-flex items-center gap-1 text-xs text-muted', 'Tanpa snapshot');
        }

        const label = data.label_name || 'Tidak dikenal';
        const time = this.formatTime(data.detected_at);
        const alt = `Snapshot deteksi ${label} pada ${time}`;

        const button = createElement(
            'button',
            'relative flex h-14 w-20 items-center justify-center overflow-hidden rounded-lg border border-border bg-surface-alt text-xs text-muted focus:outline-none focus:ring-2 focus:ring-primary'
        );
        button.type = 'button';
        button.setAttribute('aria-label', `Buka ${alt}`);
        button.dataset.detectionSnapshotUrl = data.snapshot_url;
        button.dataset.detectionSnapshotAlt = alt;

        const pending = createElement('span', 'text-xs text-muted', 'Memuat');
        pending.dataset.detectionThumbPending = '';
        button.appendChild(pending);

        const image = document.createElement('img');
        image.dataset.detectionThumbImage = '';
        image.alt = alt;
        image.width = 80;
        image.height = 56;
        image.className = 'h-14 w-20 object-cover';
        image.hidden = true;
        button.appendChild(image);

        button.addEventListener('click', () => this.openDialog(
            button.dataset.detectionSnapshotUrl,
            button.dataset.detectionSnapshotAlt
        ));

        return button;
    }

    observeThumbnails() {
        this.thumbnailObserver?.disconnect();

        const buttons = Array.from(this.historyBody?.querySelectorAll('[data-detection-snapshot-url]') || []);
        if (!buttons.length) return;

        if (!('IntersectionObserver' in window)) {
            buttons.forEach((button) => this.loadThumbnail(button));
            return;
        }

        this.thumbnailObserver = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                this.thumbnailObserver.unobserve(entry.target);
                this.loadThumbnail(entry.target);
            });
        }, { rootMargin: '200px 0px' });

        buttons.forEach((button) => this.thumbnailObserver.observe(button));
    }

    async loadThumbnail(button) {
        const url = button.dataset.detectionSnapshotUrl;
        if (!url || button.dataset.detectionLoaded === '1') return;
        button.dataset.detectionLoaded = '1';

        try {
            const objectUrl = await this.fetchSnapshotUrl(url);
            if (!objectUrl) return;

            const image = button.querySelector('[data-detection-thumb-image]');
            const pending = button.querySelector('[data-detection-thumb-pending]');

            if (image) {
                image.src = objectUrl;
                image.hidden = false;
            }
            if (pending) pending.hidden = true;
        } catch (error) {
            if (error instanceof DetectionSessionExpired) return;

            button.replaceChildren(createElement('span', 'text-xs text-muted', 'Gagal dimuat'));
            button.disabled = true;
            button.title = 'Snapshot gagal dimuat.';
        }
    }

    async openDialog(url, alt) {
        if (!url || !this.dialog) return;

        setVisible(this.dialogError, false);
        setVisible(this.dialogImg, false);
        if (this.dialogCaption) this.dialogCaption.textContent = alt || '';
        if (this.dialogImg) this.dialogImg.alt = alt || 'Snapshot deteksi kamera';

        setVisible(this.dialog, true);

        try {
            const objectUrl = await this.fetchSnapshotUrl(url);
            if (!objectUrl) {
                this.showDialogError();
                return;
            }

            this.releaseDialogUrl();
            this.dialogObjectUrl = objectUrl;

            if (this.dialogImg) {
                this.dialogImg.src = objectUrl;
                setVisible(this.dialogImg, true);
            }
        } catch (error) {
            if (error instanceof DetectionSessionExpired) {
                this.closeDialog();
                return;
            }
            this.showDialogError();
        }
    }

    closeDialog() {
        if (!this.dialog) return;

        setVisible(this.dialog, false);
        this.releaseDialogUrl();

        if (this.dialogImg) {
            this.dialogImg.removeAttribute('src');
            setVisible(this.dialogImg, false);
        }
    }

    showDialogError() {
        setVisible(this.dialogError, true);
    }

    async fetchSnapshotUrl(url) {
        let response;

        try {
            response = await fetch(url, {
                headers: { Accept: 'image/*' },
                credentials: 'same-origin',
            });
        } catch {
            throw new DetectionRequestError('Snapshot gagal dimuat.');
        }

        if (response.status === 401) {
            this.setStatus('Sesi Anda berakhir. Mengarahkan ke halaman masuk…');
            window.location.assign('/login');
            throw new DetectionSessionExpired('sesi berakhir');
        }

        if (!response.ok) {
            throw new DetectionRequestError('Snapshot gagal dimuat.');
        }

        const blob = await response.blob();
        const objectUrl = URL.createObjectURL(blob);
        this.objectUrls.add(objectUrl);

        return objectUrl;
    }

    releaseSnapshots() {
        this.releaseDialogUrl();
        this.thumbnailObserver?.disconnect();
        this.releaseObjectUrls();
    }

    releaseDialogUrl() {
        if (!this.dialogObjectUrl) return;

        URL.revokeObjectURL(this.dialogObjectUrl);
        this.objectUrls.delete(this.dialogObjectUrl);
        this.dialogObjectUrl = null;
    }

    releaseObjectUrls() {
        this.objectUrls.forEach((objectUrl) => URL.revokeObjectURL(objectUrl));
        this.objectUrls.clear();
    }

    chip(level) {
        const name = ['info', 'waspada', 'bahaya'].includes(level) ? level : 'info';
        const template = this.root.querySelector(`template[data-detection-chip="${name}"]`);
        const node = template?.content.firstElementChild?.cloneNode(true);
        if (!node) return null;

        node.removeAttribute('role');

        return node;
    }

    modeChip(mode) {
        if (!mode) return null;

        const template = this.root.querySelector(`template[data-detection-mode="${mode}"]`);

        return template?.content.firstElementChild?.cloneNode(true) || null;
    }

    formatPercent(value) {
        const number = Number(value);
        if (!Number.isFinite(number)) return '—';

        return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(number * 100) + '%';
    }

    formatCount(value) {
        const number = Number(value);
        if (!Number.isFinite(number)) return '—';

        return new Intl.NumberFormat('id-ID').format(number);
    }

    formatTime(iso) {
        if (!iso) return '—';

        const date = new Date(iso);
        if (Number.isNaN(date.getTime())) return '—';

        return date.toLocaleString('id-ID', {
            timeZone: WIB,
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        }) + ' WIB';
    }
}

export function initDetectionCard() {
    document.querySelectorAll('[data-detection-card]').forEach((root) => {
        new DetectionCard(root).init();
    });
}
