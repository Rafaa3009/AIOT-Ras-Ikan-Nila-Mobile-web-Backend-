/**
 * Kartu "Prediksi AI" pada Detail Kolam.
 *
 * Kerangka kartu dirender oleh Blade; modul ini mengambil data dari endpoint
 * /api/v1/ponds/{pond}/forecast memakai sesi web yang sama dengan modul
 * grafik. Modul hanya dimuat bila halaman memuat [data-forecast-card].
 *
 * Tidak ada warna yang ditulis di sini: chip memakai templat Blade dan grafik
 * memakai token CSS (--primary, --chart-normal-band, --border).
 */

const SVG_NS = 'http://www.w3.org/2000/svg';
const WIB = 'Asia/Jakarta';
const MAX_RECOMMENDATIONS = 3;

const BOUND_LABELS = {
    danger_min: 'batas bahaya bawah',
    danger_max: 'batas bahaya atas',
    normal_min: 'batas normal bawah',
    normal_max: 'batas normal atas',
};

const ANOMALY_LABELS = {
    spike: 'lonjakan mendadak',
    trend: 'perubahan bertahap',
};

class ForecastRequestError extends Error {}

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

class ForecastCard {
    constructor(root) {
        this.root = root;
        this.url = root.dataset.forecastUrl || '';
        this.loading = false;
        this.view = 'chart';

        try {
            this.decimals = JSON.parse(root.dataset.forecastDecimals || '{}') || {};
        } catch {
            this.decimals = {};
        }

        this.statusEl = root.querySelector('[data-forecast-status]');
        this.loadingEl = root.querySelector('[data-forecast-loading]');
        this.errorEl = root.querySelector('[data-forecast-error]');
        this.errorText = root.querySelector('[data-forecast-error-text]');
        this.emptyEl = root.querySelector('[data-forecast-empty]');
        this.emptyTitle = root.querySelector('[data-forecast-empty-title]');
        this.emptyText = root.querySelector('[data-forecast-empty-text]');
        this.emptyChip = root.querySelector('[data-forecast-empty-chip]');
        this.content = root.querySelector('[data-forecast-content]');
        this.summaryChip = root.querySelector('[data-forecast-summary-chip]');
        this.generated = root.querySelector('[data-forecast-generated]');
        this.model = root.querySelector('[data-forecast-model]');
        this.statusReason = root.querySelector('[data-forecast-status-reason]');
        this.disclaimer = root.querySelector('[data-forecast-disclaimer]');
        this.thresholdNote = root.querySelector('[data-forecast-threshold-note]');
        this.thresholdText = root.querySelector('[data-forecast-threshold-text]');
        this.thresholdLink = root.querySelector('[data-forecast-threshold-link]');
        this.parametersEl = root.querySelector('[data-forecast-parameters]');
        this.chartView = root.querySelector('[data-forecast-chart-view]');
        this.tableView = root.querySelector('[data-forecast-table-view]');
        this.tableBody = root.querySelector('[data-forecast-table-body]');
        this.recommendationsWrap = root.querySelector('[data-forecast-recommendations-wrap]');
        this.recommendationsEl = root.querySelector('[data-forecast-recommendations]');
        this.refreshButton = root.querySelector('[data-forecast-refresh]');
        this.refreshLabel = root.querySelector('[data-forecast-refresh-label]');
        this.retryButton = root.querySelector('[data-forecast-retry]');
        this.chartButton = root.querySelector('[data-forecast-view="chart"]');
        this.tableButton = root.querySelector('[data-forecast-view="table"]');
    }

    init() {
        if (this.root.dataset.forecastReady === '1' || !this.url) return;
        this.root.dataset.forecastReady = '1';

        this.refreshButton?.addEventListener('click', () => this.load());
        this.retryButton?.addEventListener('click', () => this.load());
        this.chartButton?.addEventListener('click', () => this.setView('chart'));
        this.tableButton?.addEventListener('click', () => this.setView('table'));

        this.setView('chart');
        this.load();
    }

    setView(view) {
        this.view = view === 'table' ? 'table' : 'chart';

        const activate = (button, active) => {
            if (!button) return;
            button.setAttribute('aria-pressed', String(active));
            button.classList.toggle('bg-surface', active);
            button.classList.toggle('shadow-2xs', active);
            button.classList.toggle('font-semibold', active);
            button.classList.toggle('text-text', active);
            button.classList.toggle('text-muted', !active);
        };

        activate(this.chartButton, this.view === 'chart');
        activate(this.tableButton, this.view === 'table');
        setVisible(this.chartView, this.view === 'chart');
        setVisible(this.tableView, this.view === 'table');
        this.root.dataset.forecastView = this.view;
    }

    setStatus(message) {
        if (this.statusEl) this.statusEl.textContent = message;
    }

    async load() {
        if (this.loading) return;

        this.loading = true;
        if (this.refreshButton) this.refreshButton.disabled = true;
        if (this.refreshLabel) this.refreshLabel.textContent = 'Memuat…';
        this.root.setAttribute('aria-busy', 'true');

        setVisible(this.errorEl, false);
        setVisible(this.emptyEl, false);
        setVisible(this.content, false);
        setVisible(this.loadingEl, true);
        this.setStatus('Memuat prediksi…');

        try {
            const response = await fetch(this.url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (response.status === 401) {
                this.setStatus('Sesi Anda berakhir. Mengarahkan ke halaman masuk…');
                window.location.assign('/login');
                return;
            }

            if (!response.ok) {
                throw new ForecastRequestError(this.messageForStatus(response.status));
            }

            const payload = await response.json();
            this.render(payload);
            setVisible(this.loadingEl, false);
            this.setStatus('Prediksi diperbarui.');
        } catch (error) {
            setVisible(this.loadingEl, false);
            setVisible(this.errorEl, true);

            const message = error instanceof ForecastRequestError
                ? error.message
                : 'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.';

            if (this.errorText) this.errorText.textContent = message;
            this.setStatus('Prediksi gagal dimuat.');
        } finally {
            this.loading = false;
            if (this.refreshButton) this.refreshButton.disabled = false;
            if (this.refreshLabel) this.refreshLabel.textContent = 'Segarkan';
            this.root.removeAttribute('aria-busy');
        }
    }

    messageForStatus(status) {
        if (status === 403) return 'Anda tidak memiliki akses untuk melihat prediksi kolam ini.';
        if (status === 404) return 'Kolam tidak ditemukan. Muat ulang halaman ini.';
        if (status === 429) return 'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.';
        if (status >= 500) return 'Server gagal menyiapkan prediksi. Coba lagi beberapa saat.';

        return `Prediksi gagal dimuat (kode ${status}). Coba lagi.`;
    }

    render(payload) {
        const data = payload && typeof payload === 'object' ? payload : {};
        const status = typeof data.status === 'string' ? data.status : 'ok';
        const parameters = data.parameters && typeof data.parameters === 'object' ? data.parameters : {};
        const horizon = Number(data.horizon_hours) || 0;

        this.renderSummary(data, status, parameters);

        if (status === 'data_tidak_cukup') {
            if (this.emptyChip) {
                this.emptyChip.replaceChildren();
                const chip = this.chip('data_tidak_cukup');
                if (chip) this.emptyChip.appendChild(chip);
            }
            if (this.emptyTitle) this.emptyTitle.textContent = 'Data belum cukup';
            if (this.emptyText) {
                this.emptyText.textContent = data.status_reason
                    || 'Prediksi membutuhkan lebih banyak pembacaan sensor.';
            }

            setVisible(this.emptyEl, true);
            setVisible(this.content, false);
            return;
        }

        setVisible(this.emptyEl, false);
        setVisible(this.content, true);
        this.renderParameters(parameters, horizon);
        this.renderTable(parameters);
        this.renderRecommendations(data.recommendations);
    }

    renderSummary(data, status, parameters) {
        if (this.summaryChip) {
            this.summaryChip.replaceChildren();
            const chip = this.chip(status);
            if (chip) this.summaryChip.appendChild(chip);
        }

        if (this.generated) this.generated.textContent = this.formatTime(data.generated_at);

        const model = data.model && typeof data.model === 'object' ? data.model : {};
        if (this.model) {
            this.model.textContent = [model.name, model.version ? `v${model.version}` : '']
                .filter(Boolean)
                .join(' ');
        }

        if (this.disclaimer) this.disclaimer.textContent = data.disclaimer || '';

        if (this.statusReason) {
            this.statusReason.textContent = data.status_reason || '';
            setVisible(this.statusReason, Boolean(data.status_reason));
        }

        const missing = Object.values(parameters)
            .filter((parameter) => parameter && parameter.status === 'ambang_belum_diatur')
            .map((parameter) => parameter.label)
            .filter(Boolean);

        const showThreshold = status === 'ambang_belum_diatur' || missing.length > 0;
        setVisible(this.thresholdNote, showThreshold);

        if (showThreshold && this.thresholdText) {
            this.thresholdText.textContent = missing.length
                ? `Ambang batas belum diatur untuk: ${missing.join(', ')}.`
                : 'Ambang batas belum diatur.';
        }

        if (this.thresholdLink) setVisible(this.thresholdLink, showThreshold);
    }

    renderParameters(parameters, horizon) {
        if (!this.parametersEl) return;

        const fragment = document.createDocumentFragment();

        Object.entries(parameters).forEach(([key, parameter]) => {
            fragment.appendChild(this.buildParameter(key, parameter, horizon));
        });

        this.parametersEl.replaceChildren(fragment);
    }

    buildParameter(key, parameter, horizon) {
        const data = parameter && typeof parameter === 'object' ? parameter : {};
        const block = createElement('article', 'min-w-0 rounded-xl border border-border bg-surface-alt/40 p-4');
        block.dataset.forecastParameter = key;

        const header = createElement('div', 'flex items-start justify-between gap-3');
        const titleWrap = createElement('div', 'flex min-w-0 items-center gap-2');
        const iconWrap = createElement('span', 'flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-primary-tint text-primary');
        const iconTemplate = this.root.querySelector(`template[data-forecast-param-icon="${key}"]`);

        if (iconTemplate) iconWrap.appendChild(iconTemplate.content.cloneNode(true));

        const heading = createElement('h4', 'truncate text-sm font-semibold text-text', data.label || key);
        titleWrap.append(iconWrap, heading);
        header.appendChild(titleWrap);

        if (data.status === 'data_tidak_cukup' || data.status === 'ambang_belum_diatur') {
            const chip = this.chip(data.status);
            if (chip) header.appendChild(chip);
        }

        block.appendChild(header);

        if (data.status === 'data_tidak_cukup') {
            block.appendChild(createElement(
                'p',
                'mt-2 text-xs text-muted',
                data.reason || 'Data belum cukup untuk parameter ini.'
            ));

            return block;
        }

        const predictions = Array.isArray(data.predictions)
            ? data.predictions.filter((point) => point && Number.isFinite(Number(point.value)))
            : [];
        const unit = typeof data.unit === 'string' ? data.unit : '';
        const last = predictions.length ? predictions[predictions.length - 1] : null;

        const list = createElement('dl', 'mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2');
        const addItem = (label, value) => {
            const item = createElement('div', 'min-w-0');
            const term = createElement('dt', 'text-xs text-muted', label);
            const detail = createElement('dd', 'font-tabular text-sm font-semibold text-text', value);
            item.append(term, detail);
            list.appendChild(item);
        };

        addItem('Sekarang', `${this.formatValue(key, data.current)} ${unit}`.trim());
        addItem(
            horizon > 0 ? `Perkiraan ${this.formatNumber(horizon, 1)} jam` : 'Perkiraan akhir',
            last ? `${this.formatValue(key, last.value)} ${unit}`.trim() : '—'
        );
        block.appendChild(list);

        const directionRow = createElement('p', 'mt-2 flex flex-wrap items-center gap-1.5 text-xs text-muted');
        directionRow.appendChild(createElement('span', '', 'Arah:'));
        const trend = ['up', 'down', 'stable'].includes(data.trend) ? data.trend : 'stable';
        const trendTemplate = this.root.querySelector(`template[data-forecast-trend="${trend}"]`);
        if (trendTemplate?.content.firstElementChild) {
            directionRow.appendChild(trendTemplate.content.firstElementChild.cloneNode(true));
        } else {
            directionRow.appendChild(createElement('span', 'text-text', 'Stabil'));
        }
        block.appendChild(directionRow);

        block.appendChild(createElement(
            'p',
            'mt-1 text-xs text-muted',
            `Perkiraan ambang: ${this.etaText(key, data, horizon)}`
        ));

        if (data.anomaly && data.anomaly.is_anomaly) {
            const anomalyTemplate = this.root.querySelector('template[data-forecast-anomaly]');
            if (anomalyTemplate?.content.firstElementChild) {
                const anomaly = anomalyTemplate.content.firstElementChild.cloneNode(true);
                const label = anomaly.querySelector('[data-forecast-anomaly-text]');
                if (label) {
                    const kind = ANOMALY_LABELS[data.anomaly.kind] || 'pola tidak biasa';
                    label.textContent = `Anomali: ${kind}`;
                }
                const wrap = createElement('div', 'mt-2');
                wrap.appendChild(anomaly);
                block.appendChild(wrap);
            }
        }

        if (predictions.length >= 2) {
            block.appendChild(this.miniChart(key, data, predictions));
        }

        return block;
    }

    etaText(key, data, horizon) {
        if (data.status === 'ambang_belum_diatur') {
            return 'ambang batas belum diatur, waktu melewati ambang tidak dapat diperkirakan.';
        }

        const eta = this.earliestEta(data.threshold_eta);
        const unit = typeof data.unit === 'string' ? data.unit : '';

        if (!eta) {
            return horizon > 0
                ? `tidak diperkirakan melewati ambang dalam ${this.formatNumber(horizon, 1)} jam.`
                : 'tidak diperkirakan melewati ambang.';
        }

        const bound = BOUND_LABELS[eta.key] || 'ambang';
        const value = `${this.formatValue(key, eta.value)} ${unit}`.trim();
        const hours = Number(eta.in_hours);

        if (hours <= 0) {
            return `saat ini sudah melewati ${bound} (${value}).`;
        }

        const minutes = Math.round(hours * 60);
        const duration = minutes < 60
            ? `${minutes} menit lagi`
            : `${this.formatNumber(hours, 1)} jam lagi`;

        return `sekitar ${duration} melewati ${bound} (${value}).`;
    }

    earliestEta(thresholdEta) {
        if (!thresholdEta || typeof thresholdEta !== 'object') return null;

        const entries = Object.entries(thresholdEta)
            .filter(([, item]) => item && Number.isFinite(Number(item.in_hours)))
            .sort((a, b) => Number(a[1].in_hours) - Number(b[1].in_hours));

        if (!entries.length) return null;

        return { key: entries[0][0], ...entries[0][1] };
    }

    miniChart(key, data, predictions) {
        const unit = typeof data.unit === 'string' ? data.unit : '';
        const label = data.label || key;
        const current = Number.isFinite(Number(data.current))
            ? Number(data.current)
            : Number(predictions[0].value);

        const values = predictions.map((point) => Number(point.value));
        const lowers = predictions.map((point) => Number(point.lower));
        const uppers = predictions.map((point) => Number(point.upper));
        const all = [current, ...values, ...lowers, ...uppers].filter((value) => Number.isFinite(value));

        let min = Math.min(...all);
        let max = Math.max(...all);

        if (!Number.isFinite(min) || !Number.isFinite(max)) return document.createDocumentFragment();
        if (min === max) {
            min -= 1;
            max += 1;
        }

        const padding = (max - min) * 0.08;
        min -= padding;
        max += padding;

        const width = 320;
        const height = 96;
        const inset = 6;
        const count = predictions.length;
        const x = (index) => inset + (index / count) * (width - inset * 2);
        const y = (value) => height - inset - ((value - min) / (max - min)) * (height - inset * 2);

        const svg = document.createElementNS(SVG_NS, 'svg');
        svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
        svg.setAttribute('preserveAspectRatio', 'none');
        svg.setAttribute('class', 'mt-3 h-24 w-full');
        svg.setAttribute('role', 'img');
        svg.setAttribute(
            'aria-label',
            `Grafik perkiraan ${label}: dari ${this.formatValue(key, current)} ${unit} ke ${this.formatValue(key, values[values.length - 1])} ${unit}.`
        );

        const upperPoints = uppers.map((value, index) => `${x(index + 1)},${y(value)}`);
        const lowerPoints = lowers.map((value, index) => `${x(index + 1)},${y(value)}`).reverse();
        const band = document.createElementNS(SVG_NS, 'polygon');
        band.setAttribute('points', [`${x(0)},${y(current)}`, ...upperPoints, ...lowerPoints].join(' '));
        band.setAttribute('style', 'fill: var(--chart-normal-band); stroke: none;');
        svg.appendChild(band);

        const line = document.createElementNS(SVG_NS, 'polyline');
        line.setAttribute(
            'points',
            [`${x(0)},${y(current)}`, ...values.map((value, index) => `${x(index + 1)},${y(value)}`)].join(' ')
        );
        line.setAttribute('style', 'fill: none; stroke: var(--primary); stroke-width: 2;');
        line.setAttribute('stroke-dasharray', '5 4');
        line.setAttribute('vector-effect', 'non-scaling-stroke');
        svg.appendChild(line);

        const dot = document.createElementNS(SVG_NS, 'circle');
        dot.setAttribute('cx', String(x(0)));
        dot.setAttribute('cy', String(y(current)));
        dot.setAttribute('r', '3');
        dot.setAttribute('style', 'fill: var(--primary);');
        svg.appendChild(dot);

        return svg;
    }

    renderTable(parameters) {
        if (!this.tableBody) return;

        const fragment = document.createDocumentFragment();
        let rows = 0;

        Object.entries(parameters).forEach(([key, parameter]) => {
            const predictions = Array.isArray(parameter?.predictions)
                ? parameter.predictions.filter((point) => point && Number.isFinite(Number(point.value)))
                : [];

            if (!predictions.length) return;

            const unit = typeof parameter.unit === 'string' ? parameter.unit : '';
            const label = parameter.label || key;

            predictions.forEach((point) => {
                const row = createElement('tr', 'hover:bg-surface-alt/50');
                const cells = [
                    ['Parameter', label],
                    ['Waktu (WIB)', this.formatTime(point.at)],
                    [`Perkiraan (${unit})`, this.formatValue(key, point.value)],
                    [`Batas bawah (${unit})`, this.formatValue(key, point.lower)],
                    [`Batas atas (${unit})`, this.formatValue(key, point.upper)],
                ];

                cells.forEach(([cellLabel, value]) => {
                    const cell = createElement('td', 'px-3 py-2 font-tabular', value);
                    cell.dataset.label = cellLabel;
                    row.appendChild(cell);
                });

                fragment.appendChild(row);
                rows += 1;
            });
        });

        if (!rows) {
            const row = document.createElement('tr');
            const cell = createElement('td', 'px-3 py-3 text-center text-xs text-muted', 'Belum ada perkiraan pada horizon ini.');
            cell.colSpan = 5;
            row.appendChild(cell);
            fragment.appendChild(row);
        }

        this.tableBody.replaceChildren(fragment);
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
            const level = ['info', 'warning', 'danger'].includes(recommendation.level)
                ? recommendation.level
                : 'info';
            const chip = this.chip(level);
            if (chip) header.appendChild(chip);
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

    chip(name) {
        const template = this.root.querySelector(`template[data-forecast-chip="${name}"]`);
        const node = template?.content.firstElementChild?.cloneNode(true);
        if (!node) return null;

        node.removeAttribute('role');

        return node;
    }

    formatValue(key, value) {
        const number = Number(value);
        if (!Number.isFinite(number)) return '—';

        const decimals = Number.isInteger(Number(this.decimals?.[key])) ? Number(this.decimals[key]) : 2;

        return new Intl.NumberFormat('id-ID', { maximumFractionDigits: decimals }).format(number);
    }

    formatNumber(value, maxDecimals) {
        const number = Number(value);
        if (!Number.isFinite(number)) return '—';

        return new Intl.NumberFormat('id-ID', { maximumFractionDigits: maxDecimals }).format(number);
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

export function initForecastCard() {
    document.querySelectorAll('[data-forecast-card]').forEach((root) => {
        new ForecastCard(root).init();
    });
}
