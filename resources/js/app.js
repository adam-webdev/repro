import Alpine from 'alpinejs';
import ApexCharts from 'apexcharts';

window.Alpine = Alpine;
window.ApexCharts = ApexCharts;

/* ------------------------------------------------------------------ tema */
window.toggleTheme = () => {
    const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', next);
    try { localStorage.setItem('theme', next); } catch (e) {}
    window.dispatchEvent(new CustomEvent('theme-changed'));
};

/* Sidebar ringkas / lebar (disimpan per browser). Grafik digambar ulang setelah lebar berubah. */
window.toggleSidebar = () => {
    if (window.matchMedia('(max-width: 1023px)').matches) return;
    const root = document.documentElement;
    const collapsed = root.getAttribute('data-sidebar') === 'collapsed';
    if (collapsed) root.removeAttribute('data-sidebar'); else root.setAttribute('data-sidebar', 'collapsed');
    try { localStorage.setItem('sidebar', collapsed ? 'expanded' : 'collapsed'); } catch (e) {}
    setTimeout(() => window.dispatchEvent(new Event('resize')), 230);
};

const isDark = () => document.documentElement.getAttribute('data-theme') === 'dark';
/* Layar HP: label grafik dipersingkat supaya tidak terpotong / keluar bingkai */
const isMobile = () => window.matchMedia('(max-width: 639px)').matches;

/* Palet kategorikal tervalidasi (urutan tetap, tidak pernah diputar) */
const SERIES = {
    light: ['#2a78d6', '#eb6834', '#1baf7a', '#eda100', '#e87ba4', '#008300', '#6250d6', '#e34948'],
    dark: ['#3987e5', '#d95926', '#199e70', '#c98500', '#d55181', '#0ca30c', '#9085e9', '#e66767'],
};
const CRITICAL = '#d03b3b';
const OTHER_GRAY = { light: '#b5b3ad', dark: '#5e5d59' };
/* Warna grafik Performance Mesin, disamakan dengan file Excel GRF PERFORMANCE REPRO (mode gelap: biru tua & hitam dibuat terang supaya tetap terbaca). */
const GRF_COLORS = {
    light: { pc: '#002060', kg: '#FFC000', ct: '#4472C4', su: '#00B0F0', dt: '#FF0000', hours: '#4472C4', kgpc: '#ED7D31', pcjam: '#000000' },
    dark: { pc: '#3d7cf0', kg: '#FFC000', ct: '#9bb8f0', su: '#00B0F0', dt: '#FF3b3b', hours: '#9bb8f0', kgpc: '#ED7D31', pcjam: '#f0efec' },
};
const grfColors = () => (isDark() ? GRF_COLORS.dark : GRF_COLORS.light);
/* Warna bulan grafik Total jam downtime tertinggi, sama dengan grafik Excel (Jul, Agu, Sep, Okt, Nov), lalu lanjut bila rentang > 5 bulan. */
const DT_TOP_MONTH_COLORS = {
    light: ['#84A7D1', '#DED9C3', '#0F1F38', '#A592BE', '#82C5D6', '#E9A15B', '#9BBB59', '#C0504D', '#F2C14E', '#4F81BD', '#8064A2', '#4BACC6'],
    dark: ['#84A7D1', '#DED9C3', '#5b7fc0', '#A592BE', '#82C5D6', '#E9A15B', '#9BBB59', '#C0504D', '#F2C14E', '#4F81BD', '#8064A2', '#4BACC6'],
};

function theme() {
    const d = isDark();
    return {
        mode: d ? 'dark' : 'light',
        series: d ? SERIES.dark : SERIES.light,
        ink: d ? '#f0efec' : '#0b0b0b',
        ink2: d ? '#c3c2b7' : '#52514e',
        muted: '#898781',
        grid: d ? '#2c2c2a' : '#e1e0d9',
        axis: d ? '#383835' : '#c3c2b7',
        surface: d ? '#1a1a19' : '#ffffff',
        other: d ? OTHER_GRAY.dark : OTHER_GRAY.light,
        empty: d ? '#232322' : '#f0efec',
    };
}

const nf = new Intl.NumberFormat('id-ID');
const fmt = (v, d = 0) => (v === null || v === undefined || isNaN(v)) ? '-' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: d, minimumFractionDigits: d }).format(v);
const short = (v) => {
    if (v === null || v === undefined) return '-';
    const a = Math.abs(v);
    if (a >= 1e6) return fmt(v / 1e6, 1) + ' jt';
    if (a >= 1e3) return fmt(v / 1e3, a >= 1e5 ? 0 : 1) + ' rb';
    return fmt(v, 0);
};
/* Batas sumbu yang "bulat" (1 / 2 / 2,5 / 5 × 10^n) supaya label sumbu enak dibaca */
const niceCeil = (v) => {
    if (!(v > 0)) return 1;
    const step = Math.pow(10, Math.floor(Math.log10(v)));
    return [1, 2, 2.5, 5, 10].map(m => m * step).find(x => x >= v);
};
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const fmtDate = (s) => { if (!s) return '-'; const [y, m, d] = s.split('-'); return `${+d} ${MONTHS[+m - 1]}`; };
const periodLabel = (s, period) => {
    if (!s) return '';
    const [y, m, d] = s.split('-');
    if (period === 'month') return `${MONTHS[+m - 1]} ${y.slice(2)}`;
    if (period === 'week') return `Mg ${+d} ${MONTHS[+m - 1]}`;
    return `${+d} ${MONTHS[+m - 1]}`;
};

/* Opsi dasar semua grafik: garis tipis, grid samar, tooltip, tanpa sumbu ganda */
/* Teks dari data (nama customer, kode mesin, area) dimasukkan ke tooltip grafik sebagai HTML: selalu di-escape. */
const esc = (v) => String(v ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));

function base(t, extra = {}) {
    return {
        chart: {
            fontFamily: "'Geist Variable', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif",
            foreColor: t.muted,
            background: 'transparent',
            toolbar: { show: true, tools: { download: true, selection: false, zoom: false, zoomin: false, zoomout: false, pan: false, reset: false } },
            animations: { enabled: false },
            parentHeightOffset: 0,
            ...(extra.chart || {}),
        },
        theme: { mode: t.mode },
        grid: { borderColor: t.grid, strokeDashArray: 0, padding: { left: 6, right: 8 }, xaxis: { lines: { show: false } } },
        dataLabels: { enabled: false },
        legend: { position: 'top', horizontalAlign: 'left', fontSize: '12px', labels: { colors: t.ink2 }, markers: { size: 5, shape: 'circle' }, itemMargin: { horizontal: 8 } },
        states: { hover: { filter: { type: 'darken', value: 0.9 } } },
        ...Object.fromEntries(Object.entries(extra).filter(([k]) => k !== 'chart' && k !== 'tooltip')),
        // judul tooltip (nama kategori) di-escape kecuali grafik memberi formatter sendiri
        tooltip: { theme: t.mode, style: { fontSize: '12px' }, ...(extra.tooltip || {}), x: { formatter: (v) => esc(v), ...(extra.tooltip?.x || {}) } },
    };
}

/* Tanggal panjang untuk judul unduhan: "01–30 November 2026", "24 Oktober – 22 November 2026" */
const MONTHS_FULL = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const fmtRangeLong = (from, to) => {
    if (!from || !to) return '';
    const [y1, m1, d1] = from.split('-'), [y2, m2, d2] = to.split('-');
    if (from === to) return `${d1} ${MONTHS_FULL[+m1 - 1]} ${y1}`;
    if (y1 === y2 && m1 === m2) return `${d1}–${d2} ${MONTHS_FULL[+m1 - 1]} ${y1}`;
    if (y1 === y2) return `${d1} ${MONTHS_FULL[+m1 - 1]} – ${d2} ${MONTHS_FULL[+m2 - 1]} ${y2}`;
    return `${d1} ${MONTHS_FULL[+m1 - 1]} ${y1} – ${d2} ${MONTHS_FULL[+m2 - 1]} ${y2}`;
};
const DOWNLOAD_ICON = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg>';

/* Unduh grafik sebagai PNG dengan judul di atas gambar (judul di kartu tidak ikut terekam oleh ApexCharts). */
async function downloadChartPng(chart, title) {
    const t = theme(), scale = 2;
    const { imgURI } = await chart.dataURI({ scale });
    const img = await new Promise((resolve, reject) => { const i = new Image(); i.onload = () => resolve(i); i.onerror = reject; i.src = imgURI; });
    const pad = 16 * scale, size = 15 * scale, lineH = 21 * scale;
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d');
    ctx.font = `600 ${size}px 'Geist Variable', ui-sans-serif, system-ui, sans-serif`;
    // judul dibungkus per kata bila lebih lebar dari gambar
    const lines = [];
    let line = '';
    for (const word of title.split(' ')) {
        const next = line ? line + ' ' + word : word;
        if (line && ctx.measureText(next).width > img.width - pad * 2) { lines.push(line); line = word; } else { line = next; }
    }
    lines.push(line);
    const head = pad + lines.length * lineH + pad / 2;
    canvas.width = img.width;
    canvas.height = img.height + head;
    ctx.fillStyle = t.surface;
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.font = `600 ${size}px 'Geist Variable', ui-sans-serif, system-ui, sans-serif`;
    ctx.fillStyle = t.ink;
    ctx.textBaseline = 'top';
    lines.forEach((l, i) => ctx.fillText(l, pad, pad + i * lineH));
    ctx.drawImage(img, 0, head);
    const a = document.createElement('a');
    a.href = canvas.toDataURL('image/png');
    a.download = title.replace(/[\\/:*?"<>|]+/g, '-').replace(/\s+/g, ' ').trim() + '.png';
    document.body.appendChild(a);
    a.click();
    a.remove();
}

/* ------------------------------------------------------------------ komponen dashboard */
Alpine.data('dashboard', (cfg) => ({
    cfg,
    f: { from: cfg.filters.from, to: cfg.filters.to, period: cfg.filters.period, shift: '', area_id: '', building: '', processes: [], machine_ids: [] },
    initial: null,
    d: null,
    loading: false,
    preset: '30d',
    prodMode: 'stack',
    charts: {},
    full: null, // id grafik yang sedang dibuka layar penuh
    // urutan tabel per mesin: prod = Produktivitas (hasil baik terbesar), qual = Kualitas (reject % terbesar)
    sorts: { prod: { key: 'ok', dir: -1 }, qual: { key: 'reject_pct', dir: -1 } },
    // tabel Evaluasi Set Up & Downtime (halaman Downtime)
    ev: { cat: '', q: '', sort: 'hours', dir: -1 },
    // Planned vs Unplanned DT: jenis mesin milik grafik ('' = ikut filter utama)
    tp: { process: '', data: null, reqId: 0 },
    // Total jam downtime tertinggi per jenis mesin & rentang bulan (filter sendiri)
    tt: { process: Object.keys(cfg.perfProcesses || {})[0] || '', from: '', to: '', data: null, reqId: 0 },
    evalCols: [
        { key: 'hours', label: 'Jam' }, { key: 'occurrences', label: 'Kejadian' },
        { key: 'avg_minutes', label: 'Rata-rata' }, { key: 'share', label: '% kelompok' },
    ],
    reqId: 0,
    dt: { open: false, loading: false, key: '', name: '', color: '', bucket: null, reason: null, machine: null, anchor: 'trend', data: null, reqId: 0 },
    // rincian di bawah grafik Cutting time per mesin: selalu tampil (semua mesin terfilter, atau satu mesin yang diklik)
    // isinya panjang: disembunyikan dulu (collapsed), terbuka sendiri saat batang mesin diklik
    dm: { open: false, collapsed: true, loading: false, key: '', name: '', color: '', bucket: null, reason: null, machine: null, anchor: 'machine', data: null, reqId: 0 },
    // KPI Repro (KPI Dept dari data import, KPI Individu dari Form Rekapan karu)
    kp: { type: 'dept', area_id: '', user_ids: [], month: (cfg.maxDate || '').slice(0, 7), range: 6, metric: 'prod', data: null, loading: false, error: '', reqId: 0 },
    kpiRanges: [1, 3, 6, 9, 12],
    // filter area & mesin milik grafik Hasil produksi / Yield (di luar filter utama)
    cf: { production: { area_id: '', machine_id: '' }, yield: { area_id: '', machine_id: '' } },
    cdata: { production: null, yield: null },
    creq: { production: 0, yield: 0 },
    presets: [
        { key: '1d', label: 'Hari terakhir' },
        { key: '7d', label: '7 hari' },
        { key: '30d', label: '30 hari' },
        { key: 'mtd', label: 'Bulan ini' },
        { key: '90d', label: '3 bulan' },
        { key: 'all', label: 'Semua' },
    ],
    // kolom tabel per mesin di halaman Production: produktivitas & kualitas
    machineCols: [
        { key: 'code', label: 'Mesin' }, { key: 'area', label: 'Area' }, { key: 'ok', label: 'Baik (pcs)', num: true },
        { key: 'ok_kg', label: 'Baik (ton)', num: true }, { key: 'working_hours', label: 'Jam kerja', num: true },
        { key: 'cutting_pct', label: 'Cutting time', num: true }, { key: 'achievement', label: 'Capaian', num: true },
    ],
    qualityCols: [
        { key: 'code', label: 'Mesin' }, { key: 'area', label: 'Area' }, { key: 'total', label: 'Total (pcs)', num: true },
        { key: 'nc', label: 'NC (pcs)', num: true }, { key: 'nc_pct', label: 'NC %', num: true },
        { key: 'reject', label: 'Reject (pcs)', num: true }, { key: 'reject_pct', label: 'Reject %', num: true },
        { key: 'yield_sap', label: 'Yield', num: true },
    ],

    init() {
        this.initial = JSON.parse(JSON.stringify(this.f));
        // grafik Total jam downtime tertinggi punya filter sendiri, dimuat apa pun filter utamanya
        if (cfg.page === 'downtime') this.loadTop();
        window.addEventListener('theme-changed', () => this.renderAll());
        window.matchMedia('(max-width: 639px)').addEventListener('change', () => this.renderAll());
        window.addEventListener('keydown', (e) => { if (e.key === 'Escape' && this.full) this.toggleFull(this.full); });
        // Filter terakhir dipakai lagi saat kembali ke halaman ini (sampai user menekan Reset).
        const saved = this.loadSaved();
        if (saved) {
            const { machine_id: oldMachine, ...rest } = saved.f; // format lama: satu mesin
            Object.assign(this.f, rest);
            if (!Array.isArray(this.f.machine_ids)) this.f.machine_ids = oldMachine ? [String(oldMachine)] : [];
            this.f.processes = (Array.isArray(this.f.processes) ? this.f.processes : []).filter(p => (cfg.processes || []).some(o => o.key === p));
            // area / mesin yang sudah tidak ada (mis. Area 04 digabung ke Area 03) kembali ke "Semua"
            if (this.f.area_id && !cfg.machines.some(m => String(m.area_id) === String(this.f.area_id))) this.f.area_id = '';
            this.f.machine_ids = this.f.machine_ids.map(String).filter(id => cfg.machines.some(m => String(m.id) === id));
            this.preset = saved.preset;
            // Periode cepat (mis. "30 hari") dihitung ulang dari data terbaru; tanggal manual dipakai apa adanya.
            if (saved.preset && saved.preset !== 'custom') return this.applyPreset(saved.preset);
        }
        this.load();
        if (cfg.kpiEndpoint) this.loadKpi();
    },
    storeKey() { return 'filters:' + (cfg.mode || 'dashboard'); },
    loadSaved() {
        try {
            const s = JSON.parse(localStorage.getItem(this.storeKey()) || 'null');
            return s && s.f ? s : null;
        } catch (e) { return null; }
    },
    saveFilters() {
        try {
            if (this.isFiltered() || this.preset !== '30d') localStorage.setItem(this.storeKey(), JSON.stringify({ f: this.f, preset: this.preset }));
            else localStorage.removeItem(this.storeKey());
        } catch (e) {}
    },

    // ---------- util tampilan
    num: (v, d = 0) => fmt(v, d),
    short: (v) => short(v),
    pct: (v) => (v === null || v === undefined) ? '-' : fmt(v, 1) + '%',
    fmtDate,
    fmtRange(r) { return r ? `${fmtDate(r[0])} – ${fmtDate(r[1])}` : ''; },
    periodLabel() { return { day: 'hari', week: 'minggu', month: 'bulan' }[this.f.period]; },
    badge(v, good, warn) { if (v === null) return 'chip-muted'; return v >= good ? 'chip-ok' : (v >= warn ? 'chip-warn' : 'chip-crit'); },
    /* Untuk angka yang makin kecil makin bagus (NC %, Reject %). */
    /* Untuk NC % / Reject % (makin kecil makin bagus), dibanding rata-rata periode: ≤ rata-rata hijau, sampai 1,5× kuning, di atasnya merah. */
    badgeVsAvg(v, avg) {
        if (v === null || v === undefined || !avg) return 'chip-muted';
        return v <= avg ? 'chip-ok' : (v <= avg * 1.5 ? 'chip-warn' : 'chip-crit');
    },
    isFiltered() { return JSON.stringify(this.f) !== JSON.stringify(this.initial); },
    machineOptions() {
        return cfg.machines.filter(m => (!this.f.area_id || String(m.area_id) === String(this.f.area_id)) && (!this.f.building || m.building === this.f.building)
            && (!this.f.processes.length || this.processTypes().includes(m.type)));
    },
    /* jenis mesin milik proses terpilih, mis. Circle = CUTC, CUTH, CUTS */
    processTypes() {
        return (cfg.processes || []).filter(p => this.f.processes.includes(p.key)).flatMap(p => p.types);
    },
    toggleProcess(key) {
        this.f.processes = this.f.processes.includes(key) ? this.f.processes.filter(x => x !== key) : [...this.f.processes, key];
        // mesin yang dicentang tapi bukan proses terpilih dilepas
        const allowed = this.machineOptions().map(m => String(m.id));
        this.f.machine_ids = this.f.machine_ids.filter(id => allowed.includes(id));
    },
    processLabel() {
        const names = this.f.processes.map(k => (cfg.processes || []).find(p => p.key === k)?.label || k);
        if (!names.length) return 'Semua';
        return names.length <= 2 ? names.join(', ') : `${names.slice(0, 2).join(', ')} +${names.length - 2}`;
    },
    /* Cakupan filter utama untuk judul: "Mesin CUTP-506 & CUTP-507", "Mesin Haven Area 03", "Mesin Area 02", "Semua Mesin" */
    scopeText({ areaId = this.f.area_id, machineIds = this.f.machine_ids } = {}) {
        const codes = machineIds.map(id => cfg.machines.find(m => String(m.id) === String(id))?.code).filter(Boolean);
        const area = this.areaName(areaId);
        const procs = this.f.processes.map(k => (cfg.processes || []).find(p => p.key === k)?.label || k);
        let text;
        if (codes.length) text = 'Mesin ' + (codes.length <= 4 ? codes.join(' & ') : `${codes.slice(0, 4).join(', ')} +${codes.length - 4} mesin`);
        else if (procs.length) text = 'Mesin ' + procs.join(' & ') + (area ? ' ' + area : '');
        else text = area ? 'Mesin ' + area : 'Semua Mesin';
        if (this.f.building) text += ' ' + this.f.building;
        if (this.f.shift) text += ' Shift ' + this.f.shift;
        return text;
    },
    /* Judul gambar unduhan per grafik, mis. "Grafik Pareto DT Top 10 Mesin CUTP-506 & CUTP-507 Periode 01–30 November 2026" */
    chartTitle(id) {
        const names = {
            'ch-cutting-machine': 'Grafik Cutting Time', 'ch-production': 'Grafik Hasil Produksi', 'ch-yield': 'Grafik Tren Kualitas',
            'ch-downtime-trend': 'Grafik Tren Set Up & Downtime', 'ch-downtime-cat': 'Grafik Komposisi Set Up & Downtime', 'ch-downtime-type': 'Grafik Planned vs Unplanned DT', 'ch-downtime-top': 'Grafik Total Jam Downtime Tertinggi',
            'ch-downtime-pareto': 'Grafik Pareto DT Top 10', 'ch-downtime-freq': 'Grafik DT Paling Sering Top 10', 'ch-defect-pareto': 'Grafik Pareto Reject Top 10', 'ch-nc': 'Grafik Penyebab NC',
            'ch-shift': 'Grafik Perbandingan Shift', 'ch-area': 'Grafik Perbandingan Area', 'ch-customers': 'Grafik Customer Teratas', 'ch-kpi-trend': 'Grafik Perbandingan KPI Repro',
        };
        const chart = { 'ch-production': 'production', 'ch-yield': 'yield' }[id];
        const c = chart && this.hasChartFilter(chart) ? this.cf[chart] : null;
        const scope = c ? this.scopeText({ areaId: c.area_id, machineIds: c.machine_id ? [c.machine_id] : [] }) : this.scopeText();
        if (id === 'ch-downtime-top' && this.tt.data) return `${names[id]} ${this.tt.data.label} ${this.monthRangeLabel(this.tt.data.from, this.tt.data.to)}`;
        if (id === 'ch-downtime-type' && this.tp.process) return `${names[id]} Mesin ${this.perfLabel(this.tp.process)} Periode ${fmtRangeLong(this.f.from, this.f.to)}`;
        return `${names[id] || 'Grafik'} ${scope} Periode ${fmtRangeLong(this.f.from, this.f.to)}`;
    },
    toggleMachine(id) {
        id = String(id);
        this.f.machine_ids = this.f.machine_ids.includes(id) ? this.f.machine_ids.filter(x => x !== id) : [...this.f.machine_ids, id];
    },
    machineLabel() {
        const codes = this.f.machine_ids.map(id => cfg.machines.find(m => String(m.id) === id)?.code).filter(Boolean);
        if (!codes.length) return 'Semua';
        return codes.length <= 2 ? codes.join(', ') : `${codes.slice(0, 2).join(', ')} +${codes.length - 2}`;
    },
    areaName(id) { return cfg.areas.find(a => String(a.id) === String(id))?.name || ''; },
    /* Parameter URL: array mesin dikirim sebagai "1,2,3" */
    query(extra = {}) {
        const params = { ...this.f, machine_ids: this.f.machine_ids.join(','), processes: this.f.processes.join(','), ...extra };
        return new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined));
    },
    reset() { this.f = JSON.parse(JSON.stringify(this.initial)); this.preset = '30d'; this.load(); },

    // ---------- filter area & mesin per grafik
    hasChartFilter(key) { return !!(this.cf[key].area_id || this.cf[key].machine_id); },
    chartMachineOptions(key) {
        const area = this.cf[key].area_id;
        return cfg.machines.filter(m => (!area || String(m.area_id) === String(area)) && (!this.f.building || m.building === this.f.building));
    },
    chartScope(key) {
        const c = this.cf[key];
        if (c.machine_id) return 'Mesin ' + (cfg.machines.find(m => String(m.id) === String(c.machine_id))?.code || '');
        if (c.area_id) return cfg.areas.find(a => String(a.id) === String(c.area_id))?.name || '';
        return '';
    },
    chartTrend(key) { return this.hasChartFilter(key) ? (this.cdata[key] || []) : (this.d?.trend || []); },
    renderChart(key) { return key === 'production' ? this.renderProduction() : this.renderYield(); },
    async loadChart(key) {
        if (!this.d) return;
        if (!this.hasChartFilter(key)) { this.cdata[key] = null; return this.renderChart(key); }
        const id = ++this.creq[key];
        const c = this.cf[key];
        const qs = this.query({ area_id: c.area_id, machine_id: c.machine_id });
        const res = await fetch(cfg.trendEndpoint + '?' + qs, { headers: { Accept: 'application/json' } });
        const data = await res.json();
        if (id !== this.creq[key]) return;
        this.cdata[key] = data.trend;
        this.$nextTick(() => this.renderChart(key));
    },

    applyPreset(key) {
        this.preset = key;
        const max = cfg.maxDate ? new Date(cfg.maxDate + 'T00:00:00') : new Date();
        const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
        const sub = (n) => { const d = new Date(max); d.setDate(d.getDate() - n); return d; };
        let from = max;
        if (key === '7d') from = sub(6);
        if (key === '30d') from = sub(29);
        if (key === '90d') from = sub(89);
        if (key === 'mtd') from = new Date(max.getFullYear(), max.getMonth(), 1);
        if (key === 'all') from = cfg.minDate ? new Date(cfg.minDate + 'T00:00:00') : sub(365);
        this.f.from = iso(from);
        this.f.to = iso(max);
        const days = (max - from) / 864e5 + 1;
        this.f.period = days <= 45 ? 'day' : (days <= 200 ? 'week' : 'month');
        this.load();
    },

    async load() {
        this.saveFilters();
        const id = ++this.reqId;
        this.loading = true;
        const qs = this.query();
        try {
            const res = await fetch(cfg.endpoint + '?' + qs, { headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (id !== this.reqId) return; // abaikan respons lama
            this.d = data;
            this.f.period = data.filters.period;
            this.$nextTick(() => this.renderAll());
            ['production', 'yield'].forEach(k => this.hasChartFilter(k) && this.loadChart(k));
            if (this.tp.process) this.loadDtType();
            // filter berubah: rincian ikut periode baru; rincian di bawah cutting time kembali ke semua mesin terfilter
            if (this.dt.open) this.openDowntime(this.dt.key, { machine: this.dt.machine, reason: this.dt.reason, anchor: this.dt.anchor, scroll: false });
            if (cfg.page === 'production') this.openDowntime(this.dm.key || 'downtime', { anchor: 'machine', scroll: false });
        } finally {
            if (id === this.reqId) this.loading = false;
        }
    },

    kpis() {
        const k = this.d?.kpi || {}, p = this.d?.kpi_prev || {};
        const delta = (cur, prev, higherIsGood = true, isPct = false) => {
            if (cur === null || cur === undefined || prev === null || prev === undefined || (!isPct && !prev)) return { delta: null };
            const diff = isPct ? cur - prev : (cur - prev) / prev * 100;
            const good = higherIsGood ? diff >= 0 : diff <= 0;
            const arrow = diff >= 0 ? '▲' : '▼';
            return { delta: diff, good, deltaText: `${arrow} ${fmt(Math.abs(diff), 1)}${isPct ? ' poin' : '%'}` };
        };
        // tiap halaman punya kartu KPI sendiri, tidak ada yang tampil di dua halaman
        const keys = { production: ['ok', 'cut', 'work', 'ach', 'yield', 'nc', 'reject'], downtime: ['dt', 'setup', 'lost'] }[cfg.page || 'production'];
        const lost = (x) => (x.downtime_hours === undefined && x.setup_hours === undefined) ? null : (x.downtime_hours || 0) + (x.setup_hours || 0);
        const all = [
            { key: 'ok', label: 'Hasil baik', hint: 'pcs', value: short(k.ok), sub: `${fmt(k.ok_kg / 1000, 1)} ton · ${fmt(k.reports)} laporan`, ...delta(k.ok, p.ok),
                info: '<b>Hasil baik</b> = total pcs OK.<br><b>Ton</b> = total berat OK ÷ 1.000. <b>Laporan</b> = jumlah baris laporan produksi.' },
            { key: 'yield', label: 'Yield', hint: '(Baik+NC) ÷ bahan', value: this.pct(k.yield_sap), sub: 'Sesuai kolom Yield di Excel', ...delta(k.yield_sap, p.yield_sap, true, true),
                info: '<b>Yield</b> = Σ (panjang hasil × (Baik + NC)) ÷ Σ (panjang bahan × qty bahan) × 100.' },
            { key: 'nc', label: 'NC', hint: '% total', value: this.pct(k.nc_pct), sub: `${short(k.nc)} pcs`, ...delta(k.nc_pct, p.nc_pct, false, true),
                info: '<b>NC %</b> = pcs NC ÷ total pcs cutting × 100. Makin kecil makin bagus.' },
            { key: 'reject', label: 'Reject', hint: '% total', value: this.pct(k.reject_pct), sub: `${short(k.reject)} pcs`, ...delta(k.reject_pct, p.reject_pct, false, true),
                info: '<b>Reject %</b> = pcs reject ÷ total pcs cutting × 100. Makin kecil makin bagus.' },
            { key: 'cut', label: 'Cutting time', hint: '% jam kerja', value: this.pct(k.cutting_pct), sub: `dari ${fmt(k.working_hours, 0)} jam kerja`, ...delta(k.cutting_pct, p.cutting_pct, true, true),
                info: '<b>Cutting time %</b> = Cutting time ÷ Jam kerja × 100.' },
            { key: 'work', label: 'Jam kerja', hint: 'jam', value: fmt(k.working_hours, 0) + ' j', sub: `${k.machines || 0} mesin · ${k.days || 0} hari`, ...delta(k.working_hours, p.working_hours),
                info: '<b>Jam kerja</b> = total waktu kerja semua mesin ÷ 60 (jam).<br><b>Mesin / hari</b> = jumlah mesin &amp; tanggal yang punya data.' },
            { key: 'ach', label: 'Capaian kapasitas', hint: '% kapasitas', value: this.pct(k.achievement), sub: 'Kapasitas cutting ÷ kapasitas', ...delta(k.achievement, p.achievement, true, true),
                info: '<b>Capaian</b> = kapasitas cutting ÷ kapasitas × 100.' },
            { key: 'dt', label: 'Downtime', hint: 'jam · frekuensi', value: fmt(k.downtime_hours, 0) + ' j', sub: '', ...delta(k.downtime_hours, p.downtime_hours, false),
                extra: { text: `${fmt(k.downtime_freq)}× kejadian`, ...delta(k.downtime_freq, p.downtime_freq, false) },
                info: '<b>Downtime</b> = total menit kolom kelompok Downtime di sheet DT ÷ 60 (jam), tanpa Set Up.<br><b>Frekuensi</b> = jumlah kejadian downtime (tiap kolom DT yang terisi per mesin, shift &amp; hari).' },
            { key: 'setup', label: 'Set Up', hint: 'jam · frekuensi', value: fmt(k.setup_hours, 0) + ' j', sub: '', ...delta(k.setup_hours, p.setup_hours, false),
                extra: { text: `${fmt(k.setup_freq)}× kejadian`, ...delta(k.setup_freq, p.setup_freq, false) },
                info: '<b>Set Up</b> = total menit Set Up (kolom kelompok Set Up di sheet DT) ÷ 60 (jam).<br><b>Frekuensi</b> = jumlah kejadian Set Up (tiap kolom Set Up yang terisi per mesin, shift &amp; hari).' },
            { key: 'lost', label: 'Jam hilang', hint: 'Set Up + Downtime', value: fmt(lost(k), 0) + ' j',
                sub: k.working_hours ? `${fmt(lost(k) / k.working_hours * 100, 1)}% dari jam kerja · ${k.machines || 0} mesin · ${k.days || 0} hari` : '', ...delta(lost(k), lost(p), false),
                info: '<b>Jam hilang</b> = jam Set Up + jam Downtime.<br><b>% jam kerja</b> = jam hilang ÷ total jam kerja × 100.<br><b>Mesin / hari</b> = jumlah mesin &amp; tanggal yang punya data.' },
        ];
        return keys ? keys.map(k => all.find(x => x.key === k)) : all;
    },

    // ---------- evaluasi Set Up & Downtime (halaman Downtime)
    evalAll() {
        const rows = this.d?.downtime_evaluation || [];
        return this.ev.cat ? rows.filter(r => r.category_key === this.ev.cat) : rows;
    },
    evalRows() {
        const q = this.ev.q.trim().toLowerCase(), { sort, dir } = this.ev;
        return this.evalAll()
            .filter(r => !q || r.name.toLowerCase().includes(q) || r.machines.some(m => m.code.toLowerCase().includes(q)))
            .sort((a, b) => ((a[sort] ?? -1) - (b[sort] ?? -1)) * dir);
    },
    evalSortBy(key) { this.ev = { ...this.ev, sort: key, dir: this.ev.sort === key ? -this.ev.dir : -1 }; },
    /* Prioritas dibanding rata-rata semua penyebab pada kelompok yang sedang dipilih. */
    evalPriority(r) {
        const rows = this.evalAll(), n = rows.length || 1;
        const avgH = rows.reduce((t, x) => t + x.hours, 0) / n, avgN = rows.reduce((t, x) => t + x.occurrences, 0) / n;
        const big = r.hours >= avgH, often = r.occurrences >= avgN;
        if (big && often) return { label: 'Besar & sering', chip: 'chip-crit' };
        if (big) return { label: 'Lama', chip: 'chip-warn' };
        if (often) return { label: 'Sering', chip: 'chip-warn' };
        return { label: 'Pantau', chip: 'chip-muted' };
    },
    evalHighlights() {
        const rows = this.evalAll(), top = (k, filter = () => true) => rows.filter(filter).reduce((a, r) => (!a || (r[k] ?? -1) > (a[k] ?? -1) ? r : a), null);
        return [
            { key: 'hours', label: 'Jam terbesar', tone: 'var(--bad)', row: top('hours'), text: r => `${this.num(r.hours, 1)} jam · ${this.pct(r.share)} dari ${r.category} · ${this.num(r.occurrences)}× kejadian` },
            { key: 'freq', label: 'Paling sering', tone: 'var(--warn)', row: top('occurrences'), text: r => `${this.num(r.occurrences)}× kejadian · ${this.num(r.hours, 1)} jam · rata-rata ${this.num(r.avg_minutes, 1)} mnt` },
            { key: 'avg', label: 'Paling lama per kejadian', tone: 'var(--ink-2)', row: top('avg_minutes', r => r.occurrences >= 3), text: r => `rata-rata ${this.num(r.avg_minutes, 1)} mnt · ${this.num(r.occurrences)}× kejadian (min. 3×)` },
        ];
    },
    openEval(r) { this.openDowntime(r.category_key, { reason: r.name, anchor: 'eval' }); },
    /* Pareto frekuensi: 10 kolom DT dengan kejadian terbanyak (share & kumulatif dari total kejadian). */
    freqRows() {
        const rows = [...(this.d?.downtime_evaluation || [])].sort((a, b) => b.occurrences - a.occurrences);
        const total = Math.max(1, rows.reduce((t, r) => t + r.occurrences, 0));
        let cum = 0;
        return rows.slice(0, 10).map(r => { cum += r.occurrences; return { ...r, machines: null, share: r.occurrences / total * 100, cumulative: cum / total * 100 }; });
    },

    sortBy(key, table = 'prod') {
        const cur = this.sorts[table];
        this.sorts[table] = cur.key === key ? { key, dir: -cur.dir } : { key, dir: key === 'code' || key === 'area' ? 1 : -1 };
    },
    sortedMachines(table = 'prod') {
        const rows = [...(this.d?.machines || [])];
        const { key, dir } = this.sorts[table];
        return rows.sort((a, b) => {
            const x = a[key], y = b[key];
            if (x === null || x === undefined) return 1;
            if (y === null || y === undefined) return -1;
            return (typeof x === 'string' ? x.localeCompare(y) : x - y) * dir;
        });
    },

    // ---------- grafik
    /* Perbesar satu grafik ke layar penuh; tekan lagi / Esc / klik luar untuk kembali. */
    toggleFull(id) {
        this.full = this.full === id ? null : id;
        document.body.style.overflow = this.full ? 'hidden' : '';
        this.$nextTick(() => this.renderAll());
    },
    draw(id, options) {
        const el = document.getElementById(id);
        if (!el) return;
        if (this.charts[id]) { this.charts[id].destroy(); }
        el.innerHTML = '';
        if (this.full === id) options.chart.height = Math.max(340, window.innerHeight - (id === 'ch-downtime-top' ? 220 : 150));
        if (options.chart?.toolbar?.show !== false) {
            options.chart.toolbar = { ...options.chart.toolbar, tools: { ...options.chart.toolbar.tools, download: false,
                customIcons: [{ icon: DOWNLOAD_ICON, title: 'Unduh gambar (PNG) dengan judul', class: 'chart-dl', click: () => downloadChartPng(this.charts[id], this.chartTitle(id)) }] } };
        }
        this.charts[id] = new ApexCharts(el, options);
        this.charts[id].render();
    },
    empty(id, text = 'Belum ada data untuk filter ini') {
        if (this.charts[id]) { this.charts[id].destroy(); delete this.charts[id]; }
        const el = document.getElementById(id);
        if (el) el.innerHTML = `<div class="grid place-items-center h-[260px] text-[13px]" style="color:var(--muted)">${text}</div>`;
    },

    renderAll() {
        if (!this.d) return;
        this.renderProduction();
        this.renderYield();
        this.renderDowntimeTrend();
        this.renderDowntimeCat();
        this.renderDowntimeType();
        if (this.tt.data) this.renderDowntimeTop();
        this.renderPareto('ch-downtime-pareto', this.d.downtime_pareto, 'hours', 'jam', 0,
            (r) => this.openDowntime(r.category_key, { reason: r.name, anchor: 'pareto' }));
        this.renderPareto('ch-downtime-freq', this.freqRows(), 'occurrences', 'kali', 0,
            (r) => this.openDowntime(r.category_key, { reason: r.name, anchor: 'pareto' }));
        this.renderPareto('ch-defect-pareto', this.d.defect_pareto, 'qty', 'pcs', 0);
        this.renderNc();
        this.renderShift();
        this.renderArea();
        this.renderCuttingMachines();
        this.renderCustomers();
        if (this.kp.data) this.renderKpiTrend();
    },

    /* Legend satu baris untuk grafik Hasil produksi (warna sama dengan renderProduction). */
    prodLegend() {
        const t = theme();
        return [
            { name: 'Baik', color: t.series[0] }, { name: 'NC', color: t.series[1] }, { name: 'Reject', color: t.series[7] },
            { name: 'Cutting time %', color: t.series[2], line: true },
        ];
    },

    renderProduction() {
        const t = theme(), tr = this.chartTrend('production');
        if (!tr.length) return this.empty('ch-production');
        const pctMode = this.prodMode === 'pct';
        const keys = ['ok', 'nc', 'reject'];
        const tot = (r) => r.ok + r.nc + r.reject;
        // mode Persen dihitung sendiri (bukan stackType 100%) supaya garis Cutting time tidak ikut dinormalkan
        const val = (r, k) => pctMode ? (tot(r) ? Math.round(r[k] / tot(r) * 1000) / 10 : 0) : r[k];
        const n = tr.length, bars = keys.length;
        const step = Math.ceil(n / 10); // label total & garis dijarangkan bila batang rapat supaya tidak bertumpuk
        const lineStep = Math.ceil(n / 10);
        const cut = tr.map(r => r.cutting_pct);
        this.draw('ch-production', base(t, {
            chart: { type: 'line', height: 320, stacked: true, stackOnlyBar: true },
            legend: { show: false }, // legend satu baris dibuat di Blade (legend bawaan tersusun ke bawah pada grafik campuran)
            series: [
                { name: 'Baik', type: 'column', data: tr.map(r => val(r, 'ok')) },
                { name: 'NC', type: 'column', data: tr.map(r => val(r, 'nc')) },
                { name: 'Reject', type: 'column', data: tr.map(r => val(r, 'reject')) },
                { name: 'Cutting time', type: 'line', data: cut },
            ],
            colors: [t.series[0], t.series[1], t.series[7], t.series[2]], // Baik biru, NC oranye, Reject merah, Cutting time hijau
            plotOptions: { bar: { columnWidth: n > 20 ? '70%' : '50%', borderRadius: 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last',
                dataLabels: { total: { enabled: !pctMode, offsetY: -2, style: { fontSize: '10px', fontWeight: 600, color: t.ink2 },
                    formatter: (v, o) => (o?.dataPointIndex ?? 0) % step === 0 ? short(v) : '' } } } },
            // angka di dalam batang hanya bila segmennya cukup besar (NC / Reject yang kecil lihat tooltip); garis cutting time diberi label %
            dataLabels: { enabled: true, style: { fontSize: '9.5px', fontWeight: 600 }, dropShadow: { enabled: false },
                background: { enabled: true, borderWidth: 0, borderRadius: 3, padding: 3, opacity: 0.9 },
                formatter: (v, o) => {
                    if (o.seriesIndex === bars) return v === null || (o.dataPointIndex % lineStep !== 0 && o.dataPointIndex !== n - 1) ? '' : fmt(v, 0) + '%';
                    const r = tr[o.dataPointIndex], all = tot(r), share = pctMode ? v : (all ? v / all * 100 : 0);
                    if (n > 31 || share < (n > 14 ? 25 : 12)) return '';
                    return pctMode ? fmt(v, 0) + '%' : short(v);
                } },
            stroke: { width: [2, 2, 2, 2.5], colors: [t.surface, t.surface, t.surface, t.series[2]], curve: 'smooth' },
            markers: { size: [0, 0, 0, n > 20 ? 2 : 4], strokeWidth: 2, strokeColors: t.surface, hover: { size: 6 } },
            xaxis: { categories: tr.map(r => periodLabel(r.period, this.f.period)), axisBorder: { color: t.axis }, axisTicks: { show: false },
                labels: { rotate: -45, hideOverlappingLabels: true, style: { fontSize: '11px' } }, tooltip: { enabled: false } },
            yaxis: [
                // batang memakai ±⅔ tinggi grafik supaya tidak bertabrakan dengan garis cutting time (umumnya 80–95%)
                ...keys.map((k, i) => ({ seriesName: 'Baik', show: i === 0, min: 0, max: pctMode ? 150 : niceCeil(Math.max(...tr.map(tot)) * 1.5), tickAmount: pctMode ? 6 : 5,
                    title: { text: pctMode ? 'Persen hasil' : 'Hasil (pcs)', style: { fontSize: '11px', fontWeight: 500, color: t.muted } },
                    labels: { formatter: v => pctMode ? (v > 100 ? '' : fmt(v, 0) + '%') : short(v) } })),
                { seriesName: 'Cutting time', opposite: true, min: 0, max: 100, tickAmount: 5,
                    title: { text: 'Cutting time (%)', style: { fontSize: '11px', fontWeight: 500, color: t.muted } }, labels: { formatter: v => fmt(v, 0) + '%' } },
            ],
            tooltip: { theme: t.mode, shared: true, intersect: false, y: { formatter: (v, o) => {
                if (o.seriesIndex === bars) return v === null || v === undefined ? '-' : fmt(v, 1) + '% jam kerja';
                const r = tr[o.dataPointIndex], all = tot(r), qty = r[keys[o.seriesIndex]];
                return `${fmt(qty)} pcs (${fmt(all ? qty / all * 100 : 0, 1)}%)`;
            } } },
        }));
    },

    qualLegend() {
        const t = theme();
        return [{ name: 'NC %', color: t.series[1] }, { name: 'Reject %', color: t.series[7] }, { name: 'Yield', color: t.series[0], line: true }];
    },
    /* Tren kualitas (halaman Quality): garis Yield (sumbu kiri) + batang NC % & Reject % (sumbu kanan). */
    renderYield() {
        const t = theme(), tr = this.chartTrend('yield');
        if (!tr.length) return this.empty('ch-yield');
        const yields = tr.map(r => r.yield_sap).filter(v => v !== null);
        const defects = tr.flatMap(r => [r.nc_pct, r.reject_pct]).filter(v => v !== null);
        if (!yields.length && !defects.length) return this.empty('ch-yield');
        const step = Math.ceil(tr.length / 12); // angka dijarangkan bila titik sangat rapat
        const yMin = yields.length ? Math.max(0, Math.floor(Math.min(...yields) / 5) * 5 - 5) : 0;
        const yMax = yields.length ? Math.min(100, Math.ceil(Math.max(...yields) / 5) * 5 + 5) : 100;
        const dMax = Math.max(1, Math.ceil(Math.max(0, ...defects) * 1.4));
        this.draw('ch-yield', base(t, {
            chart: { type: 'line', height: 320 },
            series: [
                { name: 'NC %', type: 'column', data: tr.map(r => r.nc_pct) },
                { name: 'Reject %', type: 'column', data: tr.map(r => r.reject_pct) },
                { name: 'Yield', type: 'line', data: tr.map(r => r.yield_sap) },
            ],
            colors: [t.series[1], t.series[7], t.series[0]],
            plotOptions: { bar: { columnWidth: tr.length > 20 ? '75%' : '55%', borderRadius: 2 } },
            stroke: { width: [0, 0, 2.5], curve: 'smooth' },
            markers: { size: [0, 0, tr.length > 20 ? 2 : 4], strokeWidth: 2, strokeColors: t.surface, hover: { size: 6 } },
            dataLabels: { enabled: true, enabledOnSeries: [2], offsetY: -6, style: { fontSize: '9.5px', fontWeight: 600 },
                background: { enabled: true, borderWidth: 0, borderRadius: 3, padding: 3, opacity: 0.9 },
                formatter: (v, o) => v === null || (o.dataPointIndex % step !== 0 && o.dataPointIndex !== tr.length - 1) ? '' : fmt(v, 1) + '%' },
            legend: { show: false },
            xaxis: { categories: tr.map(r => periodLabel(r.period, this.f.period)), axisBorder: { color: t.axis }, axisTicks: { show: false },
                labels: { rotate: -45, hideOverlappingLabels: true, style: { fontSize: '11px' } }, tickAmount: Math.min(tr.length, 10), tooltip: { enabled: false } },
            yaxis: [
                { seriesName: 'NC %', opposite: true, min: 0, max: dMax, tickAmount: 5, title: { text: 'NC / Reject %', style: { fontSize: '11px', fontWeight: 500 } },
                    labels: { formatter: v => fmt(v, 1) + '%' } },
                { seriesName: 'NC %', show: false, min: 0, max: dMax },
                { seriesName: 'Yield', min: yMin, max: yMax, tickAmount: 5, title: { text: 'Yield %', style: { fontSize: '11px', fontWeight: 500 } },
                    labels: { formatter: v => fmt(v, 0) + '%' } },
            ],
            tooltip: { theme: t.mode, shared: true, intersect: false, y: { formatter: v => v === null || v === undefined ? '-' : fmt(v, 2) + '%' } },
        }));
    },

    renderDowntimeTrend() {
        const t = theme(), dt = this.d.downtime_trend;
        if (!dt.periods.length) return this.empty('ch-downtime-trend');
        const colorOf = this.categoryColors(t);
        const n = dt.periods.length, bars = dt.series.length;
        const step = Math.ceil(n / 16); // angka dijarangkan bila batang sangat rapat
        const barMax = Math.max(...dt.periods.map((p, i) => dt.series.reduce((a, s) => a + (s.data[i] || 0), 0)));
        const open = (si, bucket) => si < bars && this.openDowntime(dt.series[si].key, { bucket, anchor: 'trend' });
        this.draw('ch-downtime-trend', base(t, {
            chart: { type: 'line', height: 320, stacked: true, stackOnlyBar: true, events: {
                dataPointSelection: (e, ctx, o) => open(o.seriesIndex, dt.periods[o.dataPointIndex]),
                legendClick: (ctx, i) => open(i, null),
            } },
            legend: { ...base(t).legend, onItemClick: { toggleDataSeries: false } },
            series: [
                ...dt.series.map(s => ({ name: s.name, type: 'column', data: s.data })),
                { name: 'Cutting time', type: 'line', data: dt.cutting || [] },
            ],
            colors: [...dt.series.map(s => colorOf[s.key]), colorOf.cutting],
            plotOptions: { bar: { columnWidth: n > 20 ? '72%' : '50%', borderRadius: 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last',
                dataLabels: { total: { enabled: true, offsetY: -2, style: { fontSize: '10px', fontWeight: 600, color: t.ink2 },
                    formatter: (v, o) => (o?.dataPointIndex ?? 0) % step === 0 ? fmt(v, 0) : '' } } } },
            stroke: { width: [...dt.series.map(() => 0), 2.5], curve: 'smooth' },
            markers: { size: [...dt.series.map(() => 0), n > 20 ? 2 : 4], strokeWidth: 2, strokeColors: t.surface, hover: { size: 6 } },
            dataLabels: { enabled: true, enabledOnSeries: [bars], offsetY: -8, style: { fontSize: '9.5px', fontWeight: 600 },
                background: { enabled: true, borderWidth: 0, borderRadius: 3, padding: 3, opacity: 0.9 },
                formatter: (v, o) => !v || (o.dataPointIndex % step !== 0 && o.dataPointIndex !== n - 1) ? '' : fmt(v, 0) },
            xaxis: { categories: dt.periods.map(p => periodLabel(p, this.f.period)), axisBorder: { color: t.axis }, axisTicks: { show: false },
                labels: { rotate: -45, hideOverlappingLabels: true, style: { fontSize: '11px' } }, tooltip: { enabled: false } },
            yaxis: [
                ...dt.series.map((s, i) => ({ seriesName: dt.series[0].name, show: i === 0, min: 0, max: niceCeil(barMax * 1.15), tickAmount: 4,
                    title: { text: 'Set Up & Downtime (jam)', style: { fontSize: '11px', fontWeight: 500, color: t.muted } }, labels: { formatter: v => fmt(v, 0) } })),
                { seriesName: 'Cutting time', opposite: true, min: 0, max: niceCeil(Math.max(1, ...(dt.cutting || [0])) * 1.15), tickAmount: 4,
                    title: { text: 'Cutting time (jam)', style: { fontSize: '11px', fontWeight: 500, color: t.muted } }, labels: { formatter: v => fmt(v, 0) } },
            ],
            tooltip: { theme: t.mode, shared: true, intersect: false, y: { formatter: v => v === null || v === undefined ? '-' : fmt(v, 1) + ' jam' } },
        }));
    },

    categoryColors(t) {
        return { setup: t.series[3], downtime: t.series[0], cutting: t.series[2] }; // kelompok sesuai sheet DT Excel + cutting time
    },

    /*
     * Klik grafik Set Up & Downtime: tampilkan penyebab (kolom sheet DT), mesin & catatan keterangan.
     * opts: bucket (batang tren yang diklik), reason (batang pareto = satu kolom DT), machine ({id, code}: batang cutting time per mesin),
     * anchor (panel muncul di dekat grafik yang diklik: trend / pareto / machine).
     */
    async openDowntime(key, { bucket = null, reason = null, machine = null, anchor = 'trend', scroll = true } = {}) {
        if (!['setup', 'downtime'].includes(key)) return; // cutting time tidak punya rincian penyebab
        const s = anchor === 'machine' ? this.dm : this.dt;
        if (anchor === 'machine' && scroll) s.collapsed = false; // batang Cutting time per mesin diklik
        const id = ++s.reqId;
        Object.assign(s, {
            open: true, loading: true, key, bucket, reason, machine, anchor, data: null,
            name: { setup: 'Set Up', downtime: 'Downtime' }[key] || key, color: this.categoryColors(theme())[key],
        });
        if (scroll) this.$nextTick(() => document.getElementById('dt-detail-' + anchor)?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
        const qs = this.query();
        qs.set('category', key);
        if (bucket) qs.set('bucket', bucket);
        if (reason) qs.set('reason', reason);
        if (machine) { qs.set('machine_id', machine.id); qs.delete('machine_ids'); qs.delete('area_id'); qs.delete('processes'); }
        try {
            const res = await fetch(cfg.detailEndpoint + '?' + qs, { headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (id === s.reqId) s.data = data;
        } finally {
            if (id === s.reqId) s.loading = false;
        }
    },
    dtTitle(s = this.dt) {
        const what = s.reason || s.data?.category || s.name;
        const scope = s.machine ? 'mesin ' + s.machine.code : (s.anchor === 'machine' ? this.scopeText() : '');
        return 'Rincian ' + what + (scope ? ' · ' + scope : '') + ' · ' + this.dtRange(s);
    },
    dtSub(s = this.dt) {
        const r = s.data;
        if (!r) return '';
        if (s.reason) return `Total ${fmt(r.total_hours, 1)} jam · ${r.machines.length} mesin · kelompok ${r.category}`;
        return `Total ${fmt(r.total_hours, 1)} jam · ${r.reasons.length} penyebab (kolom sheet DT)`;
    },
    dtRange(s = this.dt) {
        const r = s.data;
        if (!r) return s.bucket ? periodLabel(s.bucket, this.f.period) : 'seluruh periode filter';
        return r.from === r.to ? fmtDate(r.from) : `${fmtDate(r.from)} – ${fmtDate(r.to)}`;
    },
    /* rata-rata menit per kejadian, mis. 7,4 jam ÷ 59× = 7,5 menit */
    avgPerEvent(minutes, n) { return n ? fmt(minutes / n, 1) + ' mnt/kejadian' : '-'; },

    // ---------- KPI Repro
    kpiKarus() { return cfg.karus || []; },
    /* KPI Individu: beberapa karu bisa dicentang untuk dibandingkan */
    kpiKaruLabel() {
        const ids = this.kp.user_ids.map(String), names = this.kpiKarus().filter(k => ids.includes(String(k.id))).map(k => k.name);
        return names.length > 2 ? `${names.length} karu` : names.join(' vs ');
    },
    kpiCompare() { return this.kp.type === 'individu' && (this.kp.data?.karus?.length || 0) > 1; },
    /* Tabel perbandingan karu bulan terpilih: nilai, ▲▼ vs bulan lalu, dan tanda terbaik per KPI */
    kpiCompareRows() {
        const karus = this.kp.data?.karus || [], metrics = this.kpiMetrics();
        const best = Object.fromEntries(metrics.map(m => {
            const vals = karus.map(k => k.current[m.field]).filter(v => v !== null);
            return [m.key, vals.length > 1 ? (m.better === 'naik' ? Math.max(...vals) : Math.min(...vals)) : null];
        }));
        return karus.map(k => ({ id: k.id, name: k.name, rows: k.current.rows, cells: metrics.map(m => {
            const v = k.current[m.field], p = k.previous[m.field];
            const diff = v !== null && p !== null ? v - p : null;
            return { key: m.key, text: v === null ? '–' : fmt(v, m.dec) + (m.unit === '%' ? '%' : ''), best: v !== null && v === best[m.key],
                delta: diff === null ? '' : `${diff >= 0 ? '▲' : '▼'} ${fmt(Math.abs(diff), m.dec)}`, good: diff === null ? null : (m.better === 'naik' ? diff >= 0 : diff <= 0) };
        }) }));
    },
    async loadKpi() {
        if (!cfg.kpiEndpoint || !this.kp.month) return;
        if (this.kp.type === 'individu' && !this.kp.user_ids.length) { this.kp.data = null; this.kp.error = ''; return; }
        const id = ++this.kp.reqId;
        this.kp.loading = true;
        this.kp.error = '';
        const qs = new URLSearchParams(Object.entries({ type: this.kp.type, month: this.kp.month, range: this.kp.range, area_id: this.kp.area_id })
            .filter(([, v]) => v !== '' && v !== null && v !== undefined));
        if (this.kp.type === 'individu') this.kp.user_ids.forEach(id => qs.append('user_ids[]', id));
        try {
            const res = await fetch(cfg.kpiEndpoint + '?' + qs, { headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (id !== this.kp.reqId) return;
            if (!res.ok) { this.kp.data = null; this.kp.error = Object.values(data.errors || {})[0]?.[0] || 'KPI gagal dimuat.'; return; }
            this.kp.data = data;
            this.$nextTick(() => this.renderKpiTrend());
        } catch (e) {
            if (id === this.kp.reqId) this.kp.error = 'Koneksi terputus, coba lagi.';
        } finally {
            if (id === this.kp.reqId) this.kp.loading = false;
        }
    },
    kpiTitle() {
        const [y, m] = (this.kp.month || '').split('-');
        const month = y ? `${MONTHS_FULL[+m - 1]} ${y}` : '';
        const area = this.areaName(this.kp.area_id) || 'Semua area';
        if (this.kp.type === 'individu') {
            const karu = this.kpiKaruLabel();
            return ['KPI Karu', area, karu, month].filter(Boolean).join(' · ');
        }
        return ['KPI Dept', area, month].join(' · ');
    },
    /* Grafik perbandingan KPI per bulan: satu metrik dipilih, bulan terpilih disorot, garis putus-putus = rata-rata rentang. */
    kpiMetrics() {
        return [
            { key: 'prod', label: 'Produktivitas', field: 'productivity', unit: 'pcs/jam', dec: 1, better: 'naik' },
            { key: 'cut', label: 'Cutting time', field: 'cutting_gap_hours', unit: 'jam di luar cutting', dec: 1, better: 'turun' },
            { key: 'defect', label: 'Defect ratio', field: 'defect_ratio', unit: '%', dec: 2, better: 'turun' },
        ];
    },
    kpiMetric() { return this.kpiMetrics().find(m => m.key === this.kp.metric); },
    kpiAvgText() {
        if (this.kpiCompare()) return 'batang per karu';
        const m = this.kpiMetric(), vals = (this.kp.data?.trend || []).map(r => r[m.field]).filter(v => v !== null);
        return vals.length ? `rata-rata ${vals.length} bulan ${fmt(vals.reduce((a, v) => a + v, 0) / vals.length, m.dec)}${m.unit === '%' ? '%' : ' ' + m.unit} (garis putus-putus)` : '';
    },
    renderKpiTrend() {
        if (this.kpiCompare()) return this.renderKpiCompare();
        const rows = this.kp.data?.trend || [], m = this.kpiMetric(), t = theme();
        const vals = rows.map(r => r[m.field]);
        if (!vals.some(v => v !== null)) return this.empty('ch-kpi-trend', 'Belum ada data KPI pada rentang ini');
        const known = vals.filter(v => v !== null), avg = known.reduce((a, v) => a + v, 0) / known.length;
        const label = (ym) => { const [y, mo] = ym.split('-'); return `${MONTHS[+mo - 1]} ${y.slice(2)}`; };
        const suffix = m.unit === '%' ? '%' : '';
        const brand = getComputedStyle(document.documentElement).getPropertyValue('--brand').trim() || '#ec1c24';
        this.draw('ch-kpi-trend', base(t, {
            chart: { type: 'bar', height: 280 },
            series: [{ name: m.label, data: vals }],
            colors: [({ dataPointIndex }) => dataPointIndex === rows.length - 1 ? brand : t.series[0]],
            plotOptions: { bar: { columnWidth: rows.length > 6 ? '60%' : '42%', borderRadius: 4, borderRadiusApplication: 'end', dataLabels: { position: 'top' } } },
            dataLabels: { enabled: true, offsetY: -18, formatter: v => v === null ? '' : fmt(v, m.dec) + suffix, style: { fontSize: '11px', fontWeight: 600, colors: [t.ink] } },
            annotations: { yaxis: [{ y: avg, strokeDashArray: 4, borderColor: t.muted }] },
            xaxis: { categories: rows.map(r => label(r.month)), axisTicks: { show: false } },
            yaxis: { min: 0, max: niceCeil(Math.max(...known, avg) * 1.2), tickAmount: 4, labels: { formatter: v => fmt(v, m.dec === 2 ? 1 : 0) + suffix } },
            tooltip: { theme: t.mode, y: { formatter: (v, o) => v === null ? 'belum ada data'
                : `${fmt(v, m.dec)} ${m.unit}` + (o.dataPointIndex > 0 && vals[o.dataPointIndex - 1] !== null
                    ? ` · ${v - vals[o.dataPointIndex - 1] >= 0 ? '▲' : '▼'} ${fmt(Math.abs(v - vals[o.dataPointIndex - 1]), m.dec)} vs bulan sebelumnya` : '') } },
        }));
    },
    /* Beberapa karu: batang per karu berdampingan tiap bulan untuk KPI yang dipilih */
    renderKpiCompare() {
        const karus = this.kp.data.karus, m = this.kpiMetric(), t = theme(), months = karus[0].trend.map(r => r.month);
        const all = karus.flatMap(k => k.trend.map(r => r[m.field])).filter(v => v !== null);
        if (!all.length) return this.empty('ch-kpi-trend', 'Belum ada data KPI karu terpilih pada rentang ini');
        const label = (ym) => { const [y, mo] = ym.split('-'); return `${MONTHS[+mo - 1]} ${y.slice(2)}`; };
        const suffix = m.unit === '%' ? '%' : '';
        const dense = karus.length * months.length > 24;
        this.draw('ch-kpi-trend', base(t, {
            chart: { type: 'bar', height: 300 },
            series: karus.map(k => ({ name: k.name, data: k.trend.map(r => r[m.field]) })),
            colors: karus.map((k, i) => t.series[i % t.series.length]),
            plotOptions: { bar: { columnWidth: Math.min(85, 30 + karus.length * 12) + '%', borderRadius: 3, borderRadiusApplication: 'end', dataLabels: { position: 'top' } } },
            dataLabels: { enabled: !dense, offsetY: -16, formatter: v => v === null ? '' : fmt(v, m.dec === 2 ? 1 : 0) + suffix, style: { fontSize: '10px', fontWeight: 600, colors: [t.ink] } },
            xaxis: { categories: months.map(label), axisTicks: { show: false } },
            yaxis: { min: 0, max: niceCeil(Math.max(...all) * 1.2), tickAmount: 4, labels: { formatter: v => fmt(v, m.dec === 2 ? 1 : 0) + suffix } },
            legend: { show: true, position: 'top', horizontalAlign: 'left', fontSize: '12px', labels: { colors: t.ink2 }, markers: { size: 5, shape: 'circle' } },
            tooltip: { theme: t.mode, shared: true, intersect: false, y: { formatter: v => v === null ? 'belum ada data' : `${fmt(v, m.dec)} ${m.unit}` } },
        }));
    },
    kpiCards() {
        const c = this.kp.data?.current || {}, p = this.kp.data?.previous || {};
        const delta = (cur, prev, higherIsGood, unit) => {
            if (cur === null || cur === undefined || prev === null || prev === undefined) return { delta: null };
            const diff = cur - prev;
            return { delta: diff, good: higherIsGood ? diff >= 0 : diff <= 0, deltaText: `${diff >= 0 ? '▲' : '▼'} ${fmt(Math.abs(diff), unit === '%' ? 2 : 1)}${unit === '%' ? ' poin' : ''}` };
        };
        return [
            { key: 'prod', label: 'Produktivitas', unit: 'pcs/jam', value: c.productivity === null ? '-' : fmt(c.productivity, 1), ...delta(c.productivity, p.productivity, true, 'pcs'),
                formula: 'Total output ÷ total jam kerja', detail: `${fmt(c.output)} pcs ÷ ${fmt(c.working_hours, 1)} jam` },
            // KPI Dept & Individu: waktu kerja − cutting time (jam di luar cutting: set up, bongkar, downtime), makin kecil makin baik
            { key: 'cut', label: 'Cutting time', unit: 'jam (waktu kerja − cutting)', value: c.cutting_gap_hours == null ? '-' : fmt(c.cutting_gap_hours, 1), ...delta(c.cutting_gap_hours, p.cutting_gap_hours, false, 'jam'),
                formula: 'Total waktu kerja − total cutting time', detail: `${fmt(c.working_hours, 1)} jam − ${fmt(c.cutting_hours, 1)} jam` },
            { key: 'defect', label: 'Defect ratio', unit: '% NG', value: c.defect_ratio === null ? '-' : fmt(c.defect_ratio, 2) + '%', ...delta(c.defect_ratio, p.defect_ratio, false, '%'),
                formula: 'Total NG ÷ total cutting × 100', detail: `${fmt(c.ng)} pcs NG ÷ ${fmt(c.total)} pcs cutting` },
        ];
    },

    perfLabel(key) { return (cfg.perfProcesses || {})[key] || key; },
    dtTypeData() { return this.tp.process ? this.tp.data : this.d?.downtime_type; },
    async loadDtType() {
        if (!this.tp.process) { this.tp.data = null; return this.renderDowntimeType(); }
        const id = ++this.tp.reqId;
        const res = await fetch(cfg.typeEndpoint + '?' + this.query({ type_process: this.tp.process }), { headers: { Accept: 'application/json' } });
        const data = await res.json();
        if (id !== this.tp.reqId) return;
        this.tp.data = data.downtime_type;
        this.$nextTick(() => this.renderDowntimeType());
    },
    async loadTop() {
        const id = ++this.tt.reqId;
        const qs = new URLSearchParams(Object.entries({ process: this.tt.process, from: this.tt.from, to: this.tt.to }).filter(([, v]) => v));
        const res = await fetch(cfg.topEndpoint + '?' + qs, { headers: { Accept: 'application/json' } });
        if (!res.ok) return;
        const data = await res.json();
        if (id !== this.tt.reqId) return;
        Object.assign(this.tt, { data, from: data.from, to: data.to });
        this.$nextTick(() => this.renderDowntimeTop());
    },
    monthShort(ym) { const [y, m] = ym.split('-'); return `${MONTHS[+m - 1]} ${y.slice(2)}`; },
    monthRangeLabel(from, to) {
        const f = from.split('-'), t = to.split('-');
        if (from === to) return `${MONTHS_FULL[+f[1] - 1]} ${f[0]}`;
        return `${MONTHS[+f[1] - 1]}${f[0] !== t[0] ? ' ' + f[0] : ''} s.d. ${MONTHS[+t[1] - 1]} ${t[0]}`;
    },
    topMonthColor(i) { const c = isDark() ? DT_TOP_MONTH_COLORS.dark : DT_TOP_MONTH_COLORS.light; return c[i % c.length]; },
    /* Baris tipe di tabel: kolom berurutan dengan tipe sama digabung (seperti sel merge di Excel) */
    topTypeGroups() {
        const groups = [];
        (this.tt.data?.reasons || []).forEach((r, i) => {
            const last = groups[groups.length - 1];
            if (last && last.type === r.dt_type) last.span++;
            else groups.push({ start: i, span: 1, type: r.dt_type, label: { planned: 'Planned DT', unplanned: 'Unplanned DT' }[r.dt_type] || r.dt_type });
        });
        return groups;
    },
    renderDowntimeTop() {
        const t = theme(), d = this.tt.data, id = 'ch-downtime-top';
        if (!d || !d.reasons.length) return this.empty(id, 'Belum ada downtime untuk jenis mesin & bulan ini');
        const mobile = isMobile();
        // nama DT dipecah per kata supaya muat di bawah batang
        const wrap = (name) => name.split(/\s+/).reduce((lines, w) => {
            const last = lines[lines.length - 1];
            if (last && (last + ' ' + w).length <= 14) lines[lines.length - 1] = last + ' ' + w; else lines.push(w);
            return lines;
        }, []);
        this.draw(id, base(t, {
            chart: { type: 'bar', height: 380 },
            series: d.months.map((m, i) => ({ name: this.monthShort(m), data: d.reasons.map(r => r.data[i]) })),
            colors: d.months.map((m, i) => this.topMonthColor(i)),
            fill: { opacity: 1 },
            plotOptions: { bar: { columnWidth: d.months.length > 6 ? '88%' : '78%', borderRadius: 2, dataLabels: { position: 'top' } } },
            dataLabels: { enabled: !mobile && d.months.length <= 6, offsetY: -16, style: { fontSize: '9.5px', fontWeight: 500, colors: [t.ink2] },
                formatter: v => v ? fmt(v, 0) : '' },
            xaxis: { categories: d.reasons.map(r => wrap(r.name)), axisBorder: { color: t.axis }, axisTicks: { show: false },
                labels: { rotate: 0, hideOverlappingLabels: false, trim: false, style: { fontSize: mobile ? '9px' : '11px' } }, tooltip: { enabled: false } },
            yaxis: { min: 0, max: niceCeil(Math.max(...d.reasons.flatMap(r => r.data)) * 1.15), tickAmount: 4, labels: { formatter: v => fmt(v, 0) },
                title: { text: 'Jam', style: { fontSize: '11px', fontWeight: 500, color: t.muted } } },
            tooltip: { theme: t.mode, shared: true, intersect: false, x: { formatter: (v, o) => esc(d.reasons[o.dataPointIndex]?.name || '') },
                y: { formatter: v => v === null || v === undefined ? '-' : fmt(v, 1) + ' jam' } },
        }));
    },

    dtTypeColor(key) {
        const t = theme();
        return { setup: t.series[3], planned: t.series[0], unplanned: CRITICAL }[key] || t.other;
    },
    /* share satu tipe terhadap total Set Up + Planned + Unplanned */
    dtTypeShare(s) {
        const total = (this.dtTypeData()?.series || []).reduce((a, x) => a + x.hours, 0);
        return total > 0 ? s.hours / total * 100 : 0;
    },

    renderDowntimeType() {
        const t = theme(), dt = this.dtTypeData();
        if (!dt || !dt.periods.length) return this.empty('ch-downtime-type');
        const n = dt.periods.length, step = Math.ceil(n / 16);
        this.draw('ch-downtime-type', base(t, {
            chart: { type: 'bar', height: 320, stacked: true },
            series: dt.series.map(s => ({ name: s.name, data: s.data })),
            colors: dt.series.map(s => this.dtTypeColor(s.key)),
            plotOptions: { bar: { columnWidth: n > 20 ? '72%' : '50%', borderRadius: 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last',
                dataLabels: { total: { enabled: true, offsetY: -2, style: { fontSize: '10px', fontWeight: 600, color: t.ink2 },
                    formatter: (v, o) => (o?.dataPointIndex ?? 0) % step === 0 ? fmt(v, 0) : '' } } } },
            xaxis: { categories: dt.periods.map(p => periodLabel(p, this.f.period)), axisBorder: { color: t.axis }, axisTicks: { show: false },
                labels: { rotate: -45, hideOverlappingLabels: true, style: { fontSize: '11px' } }, tooltip: { enabled: false } },
            yaxis: { min: 0, tickAmount: 4, title: { text: 'Jam', style: { fontSize: '11px', fontWeight: 500, color: t.muted } }, labels: { formatter: v => fmt(v, 0) } },
            tooltip: { theme: t.mode, shared: true, intersect: false, y: { formatter: v => v === null || v === undefined ? '-' : fmt(v, 1) + ' jam' } },
        }));
    },

    renderDowntimeCat() {
        const t = theme(), rows = this.d.downtime_category.filter(r => r.hours > 0);
        if (!rows.length) return this.empty('ch-downtime-cat');
        const colorOf = this.categoryColors(t);
        const total = rows.reduce((a, r) => a + r.hours, 0);
        this.draw('ch-downtime-cat', base(t, {
            chart: { type: 'donut', height: 320, events: {
                dataPointSelection: (e, ctx, o) => this.openDowntime(rows[o.dataPointIndex].key, { anchor: 'trend' }),
                legendClick: (ctx, i) => this.openDowntime(rows[i].key, { anchor: 'trend' }),
            } },
            series: rows.map(r => r.hours),
            labels: rows.map(r => r.name),
            colors: rows.map(r => colorOf[r.key]),
            stroke: { width: 2, colors: [t.surface] },
            dataLabels: { enabled: true, formatter: v => fmt(v, 1) + '%', style: { fontSize: '11px', fontWeight: 600, colors: ['#fff'] }, dropShadow: { enabled: false } },
            legend: { position: 'bottom', fontSize: '12px', labels: { colors: t.ink2 }, markers: { size: 5, shape: 'circle' }, onItemClick: { toggleDataSeries: false },
                formatter: (name, o) => `${name}: ${fmt(rows[o.seriesIndex].hours, 0)} j` },
            plotOptions: { pie: { donut: { size: '62%', labels: { show: true,
                name: { fontSize: '12px', color: t.muted },
                value: { fontSize: '22px', fontWeight: 600, color: t.ink, formatter: v => fmt(+v, 0) + ' j' },
                total: { show: true, label: 'Total jam kerja', color: t.muted, fontSize: '12px', formatter: () => fmt(total, 0) + ' j' } } } } },
            tooltip: { theme: t.mode, y: { formatter: v => `${fmt(v, 1)} jam (${fmt(v / total * 100, 1)}%)` } },
        }));
    },

    renderPareto(id, rows, field, unit, dec, onClick = null) {
        const t = theme(), mobile = isMobile();
        if (!rows.length) return this.empty(id);
        // reject: tampilkan mesin penyumbang (mis. Coaxial Over hanya di mesin swaging)
        const machineText = (r, max) => !r.machines ? '' : r.machines.slice(0, max).map(m => m.code).join(', ') + (r.machines.length > max ? ` +${r.machines.length - max}` : '');
        this.draw(id, base(t, {
            chart: { type: 'bar', height: 340, events: onClick ? { dataPointSelection: (e, ctx, o) => onClick(rows[o.dataPointIndex]) } : {} },
            series: [{ name: { jam: 'Downtime', mnt: 'Menit', kali: 'Kejadian' }[unit] || 'Reject', data: rows.map(r => r[field]) }],
            colors: [t.series[0]],
            plotOptions: { bar: { horizontal: true, barHeight: '62%', borderRadius: 4, borderRadiusApplication: 'end', dataLabels: { position: 'top' } } },
            dataLabels: { enabled: true, textAnchor: 'start', offsetX: 8, style: { fontSize: '11px', fontWeight: 500, colors: [t.ink2] },
                formatter: (v, o) => {
                    const r = rows[o.dataPointIndex], m = machineText(r, 2);
                    if (mobile) return `${fmt(v, dec)} ${unit} · kum ${fmt(r.cumulative, 0)}%`;
                    return `${fmt(v, dec)} ${unit} · ${fmt(r.share, 0)}% · kum ${fmt(r.cumulative, 0)}%` + (m ? ` · ${m}` : '');
                } },
            xaxis: { categories: rows.map(r => r.name), labels: { formatter: v => short(v) }, axisBorder: { show: false }, axisTicks: { show: false },
                min: 0, max: niceCeil(Math.max(...rows.map(r => r[field])) * (mobile ? 1.6 : (rows[0].machines ? 2.3 : 1.6))), tickAmount: mobile ? 2 : 4 },
            yaxis: { labels: { maxWidth: mobile ? 110 : 190, style: { fontSize: mobile ? '11px' : '12px', colors: t.ink2 } } },
            grid: { borderColor: t.grid, xaxis: { lines: { show: true } }, yaxis: { lines: { show: false } } },
            legend: { show: false },
            tooltip: { theme: t.mode, y: { formatter: (v, o) => {
                const r = rows[o.dataPointIndex];
                return `${fmt(v, 1)} ${unit} · ${fmt(r.share, 1)}% · kumulatif ${fmt(r.cumulative, 1)}%` + (r.category ? ` · ${esc(r.category)}` : '')
                    + (r.machines ? '<br>Mesin: ' + r.machines.slice(0, 8).map(m => `${esc(m.code)} (${fmt(m.qty)})`).join(', ') + (r.machines.length > 8 ? ` +${r.machines.length - 8} lainnya` : '') : '');
            } } },
        }));
    },

    renderNc() {
        const t = theme(), rows = this.d.nc_causes;
        if (!rows.length) return this.empty('ch-nc', 'Tidak ada NC pada periode ini');
        const total = rows.reduce((a, r) => a + r.qty, 0);
        this.draw('ch-nc', base(t, {
            chart: { type: 'pie', height: 320 },
            series: rows.map(r => r.qty),
            labels: rows.map(r => r.name),
            colors: rows.map((r, i) => r.name === 'Lainnya' ? t.other : t.series[i]),
            stroke: { width: 2, colors: [t.surface] },
            dataLabels: { enabled: true, formatter: v => v >= 6 ? fmt(v, 0) + '%' : '', style: { fontSize: '11px', fontWeight: 600, colors: ['#fff'] }, dropShadow: { enabled: false } },
            legend: { position: 'bottom', fontSize: '12px', labels: { colors: t.ink2 }, markers: { size: 5, shape: 'circle' } },
            tooltip: { theme: t.mode, y: { formatter: v => `${fmt(v)} pcs (${fmt(v / total * 100, 1)}%)` } },
        }));
    },

    renderShift() {
        const t = theme(), rows = this.d.shifts;
        if (!rows.length) return this.empty('ch-shift');
        this.draw('ch-shift', base(t, {
            chart: { type: 'bar', height: 200, stacked: true },
            series: [
                { name: 'Baik', data: rows.map(r => r.ok) },
                { name: 'NC', data: rows.map(r => r.nc) },
                { name: 'Reject', data: rows.map(r => r.reject) },
            ],
            colors: [t.series[0], t.series[1], t.series[7]], // Baik biru, NC oranye, Reject merah
            plotOptions: { bar: { horizontal: true, barHeight: '55%', borderRadius: 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last' } },
            stroke: { show: true, width: 2, colors: [t.surface] },
            xaxis: { categories: rows.map(r => 'Shift ' + r.shift), labels: { formatter: v => short(v) }, axisBorder: { show: false }, axisTicks: { show: false }, min: 0, tickAmount: 4 },
            yaxis: { labels: { style: { colors: t.ink2, fontSize: '12px' } } },
            grid: { borderColor: t.grid, xaxis: { lines: { show: true } }, yaxis: { lines: { show: false } } },
            tooltip: { theme: t.mode, shared: true, intersect: false, y: { formatter: v => fmt(v) + ' pcs' } },
        }));
    },

    renderArea() {
        const t = theme(), rows = this.d.areas;
        if (!rows.length) return this.empty('ch-area');
        this.draw('ch-area', base(t, {
            chart: { type: 'bar', height: 260, stacked: true },
            series: [
                { name: 'Baik', data: rows.map(r => r.ok) },
                { name: 'NC', data: rows.map(r => r.nc) },
                { name: 'Reject', data: rows.map(r => r.reject) },
            ],
            colors: [t.series[0], t.series[1], t.series[7]], // Baik biru, NC oranye, Reject merah
            plotOptions: { bar: { columnWidth: '52%', borderRadius: 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last',
                dataLabels: { total: { enabled: true, offsetY: -2, style: { fontSize: '10.5px', fontWeight: 600, color: t.ink2 }, formatter: v => short(v) } } } },
            stroke: { show: true, width: 2, colors: [t.surface] },
            xaxis: { categories: rows.map(r => r.area), axisBorder: { color: t.axis }, axisTicks: { show: false },
                labels: { style: { fontSize: '11px' } } },
            yaxis: { labels: { formatter: v => short(v) } },
            tooltip: { theme: t.mode, shared: true, intersect: false, y: { formatter: (v, o) => {
                const r = rows[o.dataPointIndex];
                return `${fmt(v)} pcs` + (o.seriesIndex === 0 ? ` · cutting time ${this.pct(r.cutting_pct)} · ${r.machines.length} mesin` : '');
            } } },
        }));
    },

    /* Cutting time % per mesin: batang berwarna status + garis yang menyambung puncak batang + garis rata-rata. */
    renderCuttingMachines() {
        const t = theme();
        const rows = (this.d.machines || []).filter(m => m.cutting_pct !== null);
        if (!rows.length) return this.empty('ch-cutting-machine');
        const avg = this.d.kpi?.cutting_pct;
        const color = (v) => v >= 85 ? t.series[2] : (v >= 75 ? t.series[3] : CRITICAL);
        this.draw('ch-cutting-machine', base(t, {
            chart: { type: 'line', height: 340, events: {
                dataPointSelection: (e, ctx, o) => this.openDowntime('downtime', { machine: { id: rows[o.dataPointIndex].id, code: rows[o.dataPointIndex].code }, anchor: 'machine' }),
            } },
            series: [
                { name: 'Cutting time', type: 'column', data: rows.map(r => ({ x: r.code, y: r.cutting_pct, fillColor: color(r.cutting_pct) })) },
                { name: 'Garis tren', type: 'line', data: rows.map(r => ({ x: r.code, y: r.cutting_pct })) },
            ],
            colors: [t.series[0], t.ink2],
            stroke: { width: [0, 2.5], curve: 'smooth' },
            fill: { opacity: [0.92, 1] },
            markers: { size: [0, 4], strokeWidth: 2, strokeColors: t.surface, colors: [t.ink2], hover: { size: 6 } },
            plotOptions: { bar: { columnWidth: rows.length > 25 ? '72%' : '55%', borderRadius: 4, borderRadiusApplication: 'end', dataLabels: { position: 'top' } } },
            dataLabels: { enabled: true, enabledOnSeries: [0], offsetY: -18, formatter: v => fmt(v, 0) + '%',
                style: { fontSize: '10.5px', fontWeight: 600, colors: [t.ink2] }, background: { enabled: false } },
            xaxis: { type: 'category', axisBorder: { color: t.axis }, axisTicks: { show: false },
                labels: { rotate: -45, rotateAlways: rows.length > (isMobile() ? 6 : 14), style: { fontSize: isMobile() ? '10px' : '11px' } } },
            yaxis: { min: 0, max: 110, tickAmount: 5, labels: { formatter: v => fmt(v, 0) + '%' } },
            annotations: avg === null || avg === undefined ? {} : { yaxis: [{ y: avg, borderColor: t.series[0], strokeDashArray: 5, borderWidth: 1.5,
                label: { text: 'Rata-rata ' + fmt(avg, 1) + '%', position: 'left', textAnchor: 'start', borderWidth: 0,
                    style: { background: t.series[0], color: '#fff', fontSize: '11px', padding: { left: 6, right: 6, top: 2, bottom: 2 } } } }] },
            legend: { show: false },
            tooltip: { theme: t.mode, shared: true, intersect: false, custom: ({ dataPointIndex: i }) => {
                const r = rows[i];
                return `<div class="px-3 py-2 text-[12px]"><div class="font-semibold mb-0.5">${esc(r.code)}</div>`
                    + `Cutting time ${fmt(r.cutting_pct, 1)}%<br>Downtime ${fmt(r.downtime_hours, 1)} jam · ${esc(r.area || '-')}`
                    + `<div class="mt-1" style="opacity:.7">Klik untuk lihat penyebab downtime</div></div>`;
            } },
        }));
    },

    renderCustomers() {
        const t = theme(), rows = this.d.customers;
        if (!rows.length) return this.empty('ch-customers');
        this.draw('ch-customers', base(t, {
            chart: { type: 'bar', height: 380, events: cfg.customerUrl ? {
                dataPointSelection: (e, ctx, o) => { location.href = cfg.customerUrl.replace('__ID__', rows[o.dataPointIndex].id); },
            } : {} },
            series: [{ name: 'Hasil baik', data: rows.map(r => r.qty) }],
            colors: [t.series[0]],
            plotOptions: { bar: { horizontal: true, barHeight: '60%', borderRadius: 4, borderRadiusApplication: 'end', dataLabels: { position: 'top' } } },
            dataLabels: { enabled: true, textAnchor: 'start', offsetX: 8, style: { fontSize: '11px', fontWeight: 500, colors: [t.ink2] }, formatter: v => short(v) },
            xaxis: { categories: rows.map(r => r.name), labels: { formatter: v => short(v) }, axisBorder: { show: false }, axisTicks: { show: false },
                min: 0, max: Math.max(...rows.map(r => r.qty)) * 1.3, tickAmount: 3 },
            yaxis: { labels: { maxWidth: isMobile() ? 100 : 150, style: { fontSize: '11.5px', colors: t.ink2 } } },
            grid: { borderColor: t.grid, xaxis: { lines: { show: true } }, yaxis: { lines: { show: false } } },
            legend: { show: false },
            tooltip: { theme: t.mode, y: { formatter: (v, o) => `${fmt(v)} pcs · ${fmt(rows[o.dataPointIndex].kg / 1000, 1)} ton` } },
        }));
    },
}));

/* ------------------------------------------------------------------ monitoring karu (Monitoring Daily) */
/* Palet papan Monitoring Daily: mengikuti tema aplikasi (terang / gelap) dengan warna aksen papan. */
function boardTheme() {
    const d = isDark();
    return {
        ...theme(),
        teal: d ? '#3ccf9b' : '#13956a', blue: d ? '#60a5fa' : '#2a78d6', gold: d ? '#f5b301' : '#d98a00', pink: d ? '#f472b6' : '#d6457f',
        green: d ? '#86d46b' : '#5aa83a', good: d ? '#22c55e' : '#13956a', bad: d ? '#ef4444' : '#d9443f',
    };
}

/* ------------------------------------------------------------------ Dashboard › Performance Mesin (sheet Excel GRF) */
Alpine.data('performance', (cfg) => ({
    d: cfg.data,
    charts: {},
    full: null, // id grafik yang sedang dibuka layar penuh

    init() {
        this.renderAll();
        window.addEventListener('theme-changed', () => this.renderAll());
        window.matchMedia('(max-width: 639px)').addEventListener('change', () => this.renderAll());
        window.addEventListener('keydown', (e) => { if (e.key === 'Escape' && this.full) this.toggleFull(this.full); });
    },
    /* Perbesar satu grafik ke layar penuh (tabel disembunyikan); tekan lagi / Esc / klik luar untuk kembali. */
    toggleFull(id) {
        this.full = this.full === id ? null : id;
        document.body.style.overflow = this.full ? 'hidden' : '';
        this.$nextTick(() => this.renderAll());
    },
    yearData(y) { return this.d.monthly[y] || { total: {}, months: [] }; },
    kpis() {
        const c = this.yearData(this.d.year).total, p = this.yearData(this.d.year - 1).total;
        const prev = (v, f) => `${this.d.year - 1}: ${v === null || v === undefined || (!v && !p.hours) ? '–' : f(v)}`;
        const pct = (v) => fmt(v, 1) + '%';
        return [
            { key: 'pc', label: 'Total PC', value: short(c.pc), prev: prev(p.pc, short) },
            { key: 'kg', label: 'Total KG', value: short(c.kg), prev: prev(p.kg, short) },
            { key: 'ct', label: 'CT%', value: c.ct_pct === null ? '–' : pct(c.ct_pct), prev: prev(p.ct_pct, pct) },
            { key: 'su', label: 'SU%', value: c.su_pct === null ? '–' : pct(c.su_pct), prev: prev(p.su_pct, pct) },
            { key: 'dt', label: 'DT%', value: c.dt_pct === null ? '–' : pct(c.dt_pct), prev: prev(p.dt_pct, pct) },
            { key: 'jk', label: 'Jam kerja', value: fmt(c.hours, 0), prev: prev(p.hours, v => fmt(v, 0)) },
            { key: 'kgpc', label: 'KG/PC', value: c.kg_per_pc === null ? '–' : fmt(c.kg_per_pc, 3), prev: prev(p.kg_per_pc, v => fmt(v, 3)) },
            { key: 'pcjam', label: 'PC/Jam (jam kerja)', value: c.pc_per_hour === null ? '–' : fmt(c.pc_per_hour, 0), prev: prev(p.pc_per_hour, v => fmt(v, 0)) },
            { key: 'pcct', label: 'PC/Jam (net CT)', value: c.pc_per_cut_hour == null ? '–' : fmt(c.pc_per_cut_hour, 0), prev: prev(p.pc_per_cut_hour, v => fmt(v, 0)) },
            { key: 'kgjam', label: 'KG/Jam (jam kerja)', value: c.kg_per_hour == null ? '–' : fmt(c.kg_per_hour, 0), prev: prev(p.kg_per_hour, v => fmt(v, 0)) },
            { key: 'kgct', label: 'KG/Jam (net CT)', value: c.kg_per_cut_hour == null ? '–' : fmt(c.kg_per_cut_hour, 0), prev: prev(p.kg_per_cut_hour, v => fmt(v, 0)) },
        ];
    },

    draw(id, title, options) {
        const el = document.getElementById(id);
        if (!el) return;
        if (this.charts[id]) this.charts[id].destroy();
        el.innerHTML = '';
        if (this.full === id) options.chart.height = Math.max(340, window.innerHeight - 150);
        options.chart.toolbar = { ...options.chart.toolbar, tools: { ...options.chart.toolbar.tools, download: false,
            customIcons: [{ icon: DOWNLOAD_ICON, title: 'Unduh gambar (PNG) dengan judul', class: 'chart-dl', click: () => downloadChartPng(this.charts[id], title) }] } };
        this.charts[id] = new ApexCharts(el, options);
        this.charts[id].render();
    },
    empty(id, text) {
        if (this.charts[id]) { this.charts[id].destroy(); delete this.charts[id]; }
        const el = document.getElementById(id);
        if (el) el.innerHTML = `<div class="grid place-items-center h-[280px] text-[13px]" style="color:var(--muted)">${esc(text)}</div>`;
    },

    /* Batang Total PC & Total KG (sumbu kiri) + garis CT%, SU%, DT% (sumbu kanan), seperti grafik "OUTPUT VS CT" di Excel. */
    outputVsCt(id, title, categories, rows) {
        const t = theme(), mobile = isMobile();
        const barMax = Math.max(1, ...rows.map(r => Math.max(r.pc || 0, r.kg || 0)));
        const c = grfColors();
        const pctSeries = [['CT%', 'ct_pct', c.ct], ['SU%', 'su_pct', c.su], ['DT%', 'dt_pct', c.dt]];
        this.draw(id, title, base(t, {
            chart: { type: 'line', height: 340 },
            series: [
                { name: 'Total PC', type: 'column', data: rows.map(r => r.hours ? r.pc : null) },
                { name: 'Total KG', type: 'column', data: rows.map(r => r.hours ? Math.round(r.kg) : null) },
                ...pctSeries.map(([name, key]) => ({ name, type: 'line', data: rows.map(r => r[key]) })),
            ],
            colors: [c.pc, c.kg, ...pctSeries.map(s => s[2])],
            plotOptions: { bar: { columnWidth: rows.length > 14 ? '78%' : '62%', borderRadius: 3, borderRadiusApplication: 'end' } },
            stroke: { width: [0, 0, 2.5, 2, 2], curve: 'smooth' },
            markers: { size: [0, 0, 4, 3, 3], strokeWidth: 2, strokeColors: t.surface, hover: { size: 6 } },
            dataLabels: { enabled: !mobile, enabledOnSeries: [2], offsetY: -8, style: { fontSize: '9.5px', fontWeight: 600 },
                background: { enabled: true, borderWidth: 0, borderRadius: 3, padding: 3, opacity: 0.9 },
                formatter: v => v === null || v === undefined ? '' : fmt(v, 1) + '%' },
            xaxis: { categories, axisBorder: { color: t.axis }, axisTicks: { show: false },
                labels: { rotate: -45, hideOverlappingLabels: false, trim: false, style: { fontSize: '11px' } }, tooltip: { enabled: false } },
            yaxis: [
                { seriesName: ['Total PC', 'Total KG'], min: 0, max: niceCeil(barMax * 1.1), tickAmount: 4, labels: { formatter: v => short(v) },
                    title: { text: 'PC / KG', style: { fontSize: '11px', fontWeight: 500, color: t.muted } } },
                { seriesName: ['CT%', 'SU%', 'DT%'], opposite: true, min: 0, max: 100, tickAmount: 4, labels: { formatter: v => fmt(v, 0) + '%' },
                    title: { text: 'CT / SU / DT %', style: { fontSize: '11px', fontWeight: 500, color: t.muted } } },
            ],
            tooltip: { theme: t.mode, shared: true, intersect: false, y: { formatter: (v, o) => v === null || v === undefined ? '-'
                : (o.seriesIndex >= 2 ? fmt(v, 2) + '%' : fmt(v, 0) + (o.seriesIndex === 1 ? ' kg' : ' pcs')) } },
        }));
    },

    /* Batang Total PC & KG + garis jam kerja per bulan ("OT VS OUTPUT, JK" di Excel; OT belum ada di data). */
    hoursVsOutput(id, title, categories, rows) {
        const t = theme(), c = grfColors();
        const barMax = Math.max(1, ...rows.map(r => Math.max(r.pc || 0, r.kg || 0)));
        this.draw(id, title, base(t, {
            chart: { type: 'line', height: 340 },
            series: [
                { name: 'Total PC', type: 'column', data: rows.map(r => r.hours ? r.pc : null) },
                { name: 'Total KG', type: 'column', data: rows.map(r => r.hours ? Math.round(r.kg) : null) },
                { name: 'Jam kerja', type: 'line', data: rows.map(r => r.hours || null) },
            ],
            colors: [c.pc, c.kg, c.hours],
            plotOptions: { bar: { columnWidth: '62%', borderRadius: 3, borderRadiusApplication: 'end' } },
            stroke: { width: [0, 0, 2.5], curve: 'smooth' },
            markers: { size: [0, 0, 4], strokeWidth: 2, strokeColors: t.surface, hover: { size: 6 } },
            dataLabels: { enabled: !isMobile(), enabledOnSeries: [2], offsetY: -8, style: { fontSize: '9.5px', fontWeight: 600 },
                background: { enabled: true, borderWidth: 0, borderRadius: 3, padding: 3, opacity: 0.9 }, formatter: v => v ? fmt(v, 0) : '' },
            xaxis: { categories, axisBorder: { color: t.axis }, axisTicks: { show: false }, labels: { style: { fontSize: '11px' } }, tooltip: { enabled: false } },
            yaxis: [
                { seriesName: ['Total PC', 'Total KG'], min: 0, max: niceCeil(barMax * 1.1), tickAmount: 4, labels: { formatter: v => short(v) },
                    title: { text: 'PC / KG', style: { fontSize: '11px', fontWeight: 500, color: t.muted } } },
                { seriesName: 'Jam kerja', opposite: true, min: 0, max: niceCeil(Math.max(1, ...rows.map(r => r.hours || 0)) * 1.15), tickAmount: 4,
                    labels: { formatter: v => fmt(v, 0) }, title: { text: 'Jam kerja', style: { fontSize: '11px', fontWeight: 500, color: t.muted } } },
            ],
            tooltip: { theme: t.mode, shared: true, intersect: false, y: { formatter: (v, o) => v === null || v === undefined ? '-'
                : fmt(v, o.seriesIndex === 2 ? 1 : 0) + [' pcs', ' kg', ' jam'][o.seriesIndex] } },
        }));
    },

    /*
     * Produktivitas per mesin: batang per jam kerja (impact downtime) di samping batang per jam net cutting time (speed potong).
     * unit = 'pc' | 'kg' → kolom {unit}_per_hour & {unit}_per_cut_hour.
     */
    productivity(id, title, rows, unit) {
        const t = theme(), c = grfColors(), mobile = isMobile();
        const name = unit === 'kg' ? 'KG/Jam' : 'PC/Jam';
        const jk = rows.map(r => r[`${unit}_per_hour`]), ct = rows.map(r => r[`${unit}_per_cut_hour`]);
        this.draw(id, title, base(t, {
            chart: { type: 'bar', height: 340 },
            series: [{ name: `${name} (jam kerja)`, data: jk }, { name: `${name} (net cutting time)`, data: ct }],
            colors: unit === 'kg' ? [c.kgpc, c.kg] : [c.ct, c.pc],
            plotOptions: { bar: { columnWidth: rows.length > 10 ? '80%' : '62%', borderRadius: 3, borderRadiusApplication: 'end',
                dataLabels: { position: 'top' } } },
            dataLabels: { enabled: !mobile && rows.length <= 14, offsetY: -16, style: { fontSize: '9.5px', fontWeight: 600, colors: [t.ink2] },
                formatter: v => v === null || v === undefined ? '' : fmt(v, 0) },
            xaxis: { categories: rows.map(r => r.code), axisBorder: { color: t.axis }, axisTicks: { show: false },
                labels: { rotate: -45, hideOverlappingLabels: false, style: { fontSize: '11px' } }, tooltip: { enabled: false } },
            yaxis: { min: 0, max: niceCeil(Math.max(1, ...jk, ...ct) * 1.15), tickAmount: 4, labels: { formatter: v => fmt(v, 0) },
                title: { text: name, style: { fontSize: '11px', fontWeight: 500, color: t.muted } } },
            tooltip: { theme: t.mode, shared: true, intersect: false, y: { formatter: v => v === null || v === undefined ? '-' : fmt(v, 1) + (unit === 'kg' ? ' kg/jam' : ' pcs/jam') } },
        }));
    },

    renderAll() {
        const L = cfg.label, months = MONTHS;
        const has = (rows) => rows.some(r => r.hours > 0);
        for (const y of this.d.years) {
            const m = this.yearData(y).months;
            if (has(m)) {
                this.outputVsCt(`perf-month-${y}`, `Output vs CT Mesin ${L} ${y}`, months, m);
                this.hoursVsOutput(`perf-hours-${y}`, `Jam Kerja vs Output Mesin ${L} ${y}`, months, m);
            } else {
                this.empty(`perf-month-${y}`, `Belum ada data ${L} tahun ${y}`);
                this.empty(`perf-hours-${y}`, `Belum ada data ${L} tahun ${y}`);
            }
            const mc = this.d.machines[y].rows;
            const scope = this.d.month ? MONTHS_FULL[this.d.month - 1] + ' ' : '';
            if (has(mc)) this.outputVsCt(`perf-machine-${y}`, `Output vs CT ${L} per Mesin ${scope}${y}`, mc.map(r => r.code), mc);
            else this.empty(`perf-machine-${y}`, `Belum ada data ${L} ${scope}${y}`);
            if (y === this.d.year) {
                if (has(mc)) {
                    this.productivity('perf-pcjam', `PC/Jam per Mesin ${L} ${scope}${y}`, mc, 'pc');
                    this.productivity('perf-kgjam', `KG/Jam per Mesin ${L} ${scope}${y}`, mc, 'kg');
                } else {
                    this.empty('perf-pcjam', `Belum ada data ${L} ${scope}${y}`);
                    this.empty('perf-kgjam', `Belum ada data ${L} ${scope}${y}`);
                }
            }
        }
        this.d.areas.forEach((a, i) => {
            const rows = this.d.years.flatMap(y => a.years[y].rows.map(r => ({ ...r, label: [r.code, String(y)] })));
            if (has(rows)) this.outputVsCt(`perf-area-${i}`, `Output vs CT ${L} ${a.name} ${this.d.years.join('-')}`, rows.map(r => r.label), rows);
            else this.empty(`perf-area-${i}`, 'Belum ada data');
        });
        this.renderTrend();
    },

    renderTrend() {
        const t = theme(), c = grfColors(), rows = this.d.trend, id = 'perf-trend';
        if (!rows.some(r => r.pc_per_hour)) return this.empty(id, 'Belum ada data');
        const kg = rows.map(r => r.kg_per_pc), pcs = rows.map(r => r.pc_per_hour);
        const kgVals = kg.filter(v => v !== null);
        this.draw(id, `KG/PC vs PC/Jam Output Mesin ${cfg.label} ${this.d.years.join(' s.d. ')}`, base(t, {
            chart: { type: 'line', height: 340 },
            series: [{ name: 'KG/PC', data: kg }, { name: 'PC/Jam', data: pcs }],
            colors: [c.kgpc, c.pcjam],
            stroke: { width: [2.5, 2.5], curve: 'smooth' },
            markers: { size: 4, strokeWidth: 2, strokeColors: t.surface, hover: { size: 6 } },
            xaxis: { categories: rows.map(r => `${MONTHS[r.month - 1]} ${String(r.year).slice(2)}`), axisBorder: { color: t.axis }, axisTicks: { show: false },
                labels: { rotate: -45, style: { fontSize: '11px' } }, tooltip: { enabled: false } },
            yaxis: [
                { seriesName: 'KG/PC', min: 0, max: Math.max(0.1, Math.ceil(Math.max(...kgVals, 0) * 1.25 * 100) / 100), tickAmount: 4,
                    labels: { formatter: v => fmt(v, 2) }, title: { text: 'KG/PC', style: { fontSize: '11px', fontWeight: 500, color: t.muted } } },
                { seriesName: 'PC/Jam', opposite: true, min: 0, max: niceCeil(Math.max(1, ...pcs.filter(v => v !== null)) * 1.15), tickAmount: 4,
                    labels: { formatter: v => fmt(v, 0) }, title: { text: 'PC/Jam', style: { fontSize: '11px', fontWeight: 500, color: t.muted } } },
            ],
            tooltip: { theme: t.mode, shared: true, intersect: false, y: { formatter: (v, o) => v === null || v === undefined ? '-' : (o.seriesIndex === 0 ? fmt(v, 3) + ' kg/pc' : fmt(v, 1) + ' pc/jam') } },
        }));
    },
}));

Alpine.data('monitoringDaily', (cfg) => ({
    followUpMinutes: cfg.followUpMinutes, // downtime >= menit ini tampil dengan root cause, tindakan, status & PIC
    f: { groups: cfg.filters.groups || [], area_id: cfg.filters.area_id ? String(cfg.filters.area_id) : '', date: cfg.filters.date, shift: cfg.filters.shift ? String(cfg.filters.shift) : '' },
    initial: null,
    d: null,
    loading: false,
    charts: {},
    reqId: 0,
    full: null, // id grafik yang sedang dibuka layar penuh
    pro: null, // kartu mesin yang sedang dibuka rincian PRO-nya
    ng: null, // batang NG tertinggi yang diklik: PRO & keterangan NG mesin itu
    showLoss: false, // grafik Set Up & Downtime bulanan disembunyikan sampai diminta
    mFocus: null, // rincian per mesin: null = tersembunyi, 'all' = semua mesin, angka = id mesin yang diklik di grafik Performance

    init() {
        this.initial = { groups: [], area_id: '', date: cfg.today, shift: '' };
        window.addEventListener('theme-changed', () => this.renderAll());
        window.addEventListener('keydown', (e) => { if (e.key === 'Escape' && this.full) this.toggleFull(this.full); });
        let resizeTimer;
        window.addEventListener('resize', () => { if (!this.full) return; clearTimeout(resizeTimer); resizeTimer = setTimeout(() => this.renderAll(), 200); });
        // Filter terakhir dipakai lagi saat kembali ke halaman ini (sampai user menekan Reset).
        try {
            const saved = JSON.parse(localStorage.getItem('filters:monitoring-daily') || 'null');
            if (saved) {
                // filter lama (satu grup) ikut dipakai sebagai pilihan grup
                if (saved.group !== undefined) { saved.groups = saved.group ? [saved.group] : []; delete saved.group; }
                Object.assign(this.f, saved);
            }
        } catch (e) {}
        this.load();
    },
    toggleGroup(g) {
        this.f.groups = this.f.groups.includes(g) ? this.f.groups.filter(x => x !== g) : [...this.f.groups, g];
    },
    isFiltered() { return JSON.stringify(this.f) !== JSON.stringify(this.initial); },
    reset() { this.f = { ...this.initial }; this.load(); },
    num: (v, d = 0) => fmt(v, d),
    shortDate(s) {
        if (!s) return '';
        const [y, m, d] = s.split('-');
        return `${d}-${m}-${y}`;
    },
    groupShort() { return this.d ? [this.d.group_label, this.d.area_label].filter(Boolean).join(' · ') : ''; },

    async load() {
        try {
            if (this.isFiltered()) localStorage.setItem('filters:monitoring-daily', JSON.stringify(this.f));
            else localStorage.removeItem('filters:monitoring-daily');
        } catch (e) {}
        const id = ++this.reqId;
        this.loading = true;
        const qs = new URLSearchParams();
        Object.entries(this.f).forEach(([k, v]) => {
            if (Array.isArray(v)) v.forEach(x => qs.append(k + '[]', x));
            else if (v !== '' && v !== null) qs.set(k, v);
        });
        try {
            const res = await fetch(cfg.endpoint + '?' + qs, { headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (id !== this.reqId) return;
            this.d = data;
            this.f.date = data.filters.date;
            // popup rincian PRO yang terbuka ikut data baru (tertutup bila mesinnya tidak ada lagi di filter baru)
            if (this.pro) this.pro = data.machines.find(m => m.machine_id === this.pro.machine_id && m.pros?.length) || null;
            if (this.ng) this.ng = data.ng_top.find(r => r.machine_id === this.ng.machine_id) || null;
            if (typeof this.mFocus === 'number' && !data.machines.some(m => m.machine_id === this.mFocus)) this.mFocus = null;
            if (!this.pro) document.body.style.overflow = this.full ? 'hidden' : '';
            this.$nextTick(() => this.renderAll());
        } finally {
            if (id === this.reqId) this.loading = false;
        }
    },

    kpis() {
        const k = this.d?.kpi || {}, c = this.d?.kpi_change || {};
        const has = (v) => v !== null && v !== undefined;
        return [
            { key: 'pc', label: 'Total PC', value: fmt(k.total_pc), change: c.total_pc ?? null, sub: 'vs kemarin',
                info: '<b>Total PC</b> = Hasil OK + Reject + Hasil NC semua mesin.' },
            { key: 'cut', label: 'Cutting time', value: has(k.cutting_pct) ? fmt(k.cutting_pct, 0) + '%' : '-', change: c.cutting_pct ?? null, sub: 'vs kemarin',
                info: '<b>Cutting time %</b> = Cutting time ÷ Jam kerja × 100.<br><b>Cutting time</b> = Jam kerja − (Downtime + Set Up + Bongkar).' },
            { key: 'pch', label: 'PC / jam', value: has(k.pcs_per_hour) ? fmt(k.pcs_per_hour, 0) : '-', change: c.pcs_per_hour ?? null,
                sub: k.work_minutes ? `jam kerja ${fmt(k.work_minutes / 60, 1)} jam` : 'belum ada jam kerja',
                info: '<b>PC / jam</b> = Total output (Total PC) ÷ Jam kerja (jam).' },
        ];
    },

    /* Perbesar satu grafik ke layar penuh (grafik kecil di baris 3 kolom jadi mudah dibaca); tekan lagi / Esc / klik luar untuk kembali. */
    toggleFull(id) {
        this.full = this.full === id ? null : id;
        document.body.style.overflow = this.full ? 'hidden' : '';
        this.$nextTick(() => this.renderAll());
    },
    draw(id, options) {
        const el = document.getElementById(id);
        if (!el) return;
        // layar penuh: tinggi grafik mengikuti tinggi layar
        if (this.full === id) options = { ...options, chart: { ...options.chart, height: Math.max(320, window.innerHeight - 150) } };
        if (this.charts[id]) this.charts[id].destroy();
        el.innerHTML = '';
        this.charts[id] = new ApexCharts(el, options);
        this.charts[id].render();
    },
    empty(id, text = 'Belum ada data Form Rekapan karu', h = 200) {
        if (this.charts[id]) { this.charts[id].destroy(); delete this.charts[id]; }
        const el = document.getElementById(id);
        if (el) el.innerHTML = `<div class="grid place-items-center text-[13px]" style="height:${h}px;color:var(--md-muted)">${text}</div>`;
    },

    renderAll() {
        if (!this.d) return;
        if (this.pro) this.renderPros();
        this.renderActStd();
        if (this.showLoss) this.renderLoss();
        this.renderProduction();
        this.renderEfficiency();
        this.renderNg();
    },

    toggleLoss() {
        this.showLoss = !this.showLoss;
        if (!this.showLoss && this.full === 'ch-md-loss') this.toggleFull('ch-md-loss');
        if (this.showLoss && this.d) this.$nextTick(() => this.renderLoss());
    },
    /* Klik batang grafik Performance mesin: tampilkan kartu rincian mesin itu dan gulir ke sana. */
    focusMachine(id) {
        if (this.full) this.toggleFull(this.full);
        this.mFocus = id;
        this.$nextTick(() => document.getElementById('md-machines')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    },
    /* Klik batang NG tertinggi: tabel PRO yang NG beserta keterangan NG-nya. */
    openNg(row) {
        if (this.full) this.toggleFull(this.full);
        this.ng = row;
        this.$nextTick(() => document.getElementById('md-ng-detail')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
    },

    /* Rincian PRO satu mesin: PRO mana yang menyumbang Set Up & Downtime (popup dari tombol di kartu mesin). */
    openPros(m) {
        this.pro = m;
        document.body.style.overflow = 'hidden';
        this.$nextTick(() => this.renderPros());
    },
    closePros() {
        if (this.charts['ch-md-pros']) { this.charts['ch-md-pros'].destroy(); delete this.charts['ch-md-pros']; }
        this.pro = null;
        document.body.style.overflow = this.full ? 'hidden' : '';
    },
    proCounts(m) {
        const pros = m?.pros || [];
        return { total: pros.length, setup: pros.filter(r => r.setup_minutes > 0).length, dt: pros.filter(r => r.dt_minutes > 0).length };
    },
    /* Nama karu hanya dikirim untuk supervisor / admin (karu tidak melihat nama karu lain) */
    proHasKaru() { return (this.pro?.pros || []).some(r => r.karus); },
    proSummaryShort(m) {
        const c = this.proCounts(m);
        return `${c.setup} kena SU · ${c.dt} kena DT`;
    },
    proKpis() {
        const m = this.pro, c = this.proCounts(m), t = boardTheme();
        return [
            { label: 'PRO jalan', value: fmt(c.total), sub: fmt(m.pcs) + ' pcs' },
            { label: 'PRO kena Set Up', value: fmt(c.setup), sub: fmt(m.setup_minutes) + ' mnt total', color: t.gold },
            { label: 'PRO kena Downtime', value: fmt(c.dt), sub: fmt(m.downtime_minutes) + ' mnt total', color: t.bad },
            { label: 'Set Up + DT', value: fmt(m.setup_minutes + m.downtime_minutes) + ' mnt', sub: fmt(m.loss_pct, 0) + '% dari jam kerja' },
        ];
    },
    /* Bar horizontal bertumpuk per PRO: menit Set Up (+ Bongkar) & Downtime, urut dari penyumbang terbesar */
    renderPros() {
        const t = boardTheme(), rows = (this.pro?.pros || []).filter(r => r.setup_minutes + r.dt_minutes > 0);
        if (!rows.length) return this.empty('ch-md-pros', 'Tidak ada Set Up / Downtime di PRO mesin ini', 120);
        const label = (r) => r.order_no || '(tanpa PRO)';
        this.draw('ch-md-pros', base(t, {
            chart: { type: 'bar', height: Math.max(160, rows.length * 34 + 70), stacked: true, toolbar: { show: false } },
            series: [{ name: 'Set Up + Bongkar', data: rows.map(r => r.setup_minutes) }, { name: 'Downtime', data: rows.map(r => r.dt_minutes) }],
            colors: [t.gold, t.bad],
            plotOptions: { bar: { horizontal: true, barHeight: '62%', borderRadius: 3, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last' } },
            dataLabels: { enabled: true, formatter: v => v ? fmt(v) : '', style: { fontSize: '10.5px', fontWeight: 700, colors: ['#fff'] } },
            xaxis: { categories: rows.map(label), axisBorder: { color: t.axis }, axisTicks: { show: false },
                title: { text: 'menit', style: { fontSize: '10.5px', color: t.ink2, fontWeight: 500 } }, labels: { formatter: v => fmt(v), style: { fontSize: '10px' } } },
            yaxis: { labels: { style: { fontSize: '11px' }, maxWidth: 140 } },
            grid: { borderColor: t.grid, padding: { left: 4, right: 12, top: 0 } },
            legend: { position: 'top', horizontalAlign: 'right', fontSize: '11px', labels: { colors: t.ink2 }, markers: { size: 4 } },
            tooltip: { theme: t.mode, shared: true, intersect: false, custom: ({ dataPointIndex: i }) => {
                const r = rows[i];
                const reasons = r.reasons.slice(0, 5).map(x => `${x.kind === 'dt' ? 'DT' : 'SU'} ${esc(x.name)}: ${fmt(x.minutes)} mnt (${x.freq}×)`).join('<br>');
                return `<div class="px-3 py-2 text-[12px] max-w-[300px]"><div class="font-semibold mb-0.5">PRO ${esc(label(r))}</div>`
                    + (r.customer ? `${esc(r.customer)}<br>` : '')
                    + (r.karus ? r.karus.map(k => `S${k.shift} · ${esc(k.name)}`).join('<br>') + '<br>' : `Shift ${r.shifts.join(', ')} · `)
                    + `${fmt(r.pcs)} pcs<br>Set Up ${fmt(r.setup_minutes)} mnt · Downtime ${fmt(r.dt_minutes)} mnt (${fmt(r.loss_pct, 0)}% jam kerja)`
                    + (reasons ? `<div class="mt-1 pt-1" style="border-top:1px solid rgba(127,127,127,.3)">${reasons}</div>` : '') + '</div>';
            } },
        }));
    },

    /* 3. ACTUAL / STANDART per mesin = Act output ÷ Std output × 100 (hijau ≥ 100%, kuning 90–99%, merah < 90%) */
    renderActStd() {
        const t = boardTheme(), rows = this.d.machines.filter(r => r.actual_standard !== null && r.actual_standard !== undefined);
        if (!rows.length) return this.empty('ch-md-actstd', 'Belum ada Act output & Std output di Form Rekapan');
        const max = Math.max(110, niceCeil(Math.max(...rows.map(r => r.actual_standard)) * 1.12));
        const color = (v) => v >= 100 ? t.good : (v >= 90 ? t.gold : t.bad);
        this.draw('ch-md-actstd', base(t, {
            chart: { type: 'bar', height: 210, toolbar: { show: false }, events: {
                dataPointSelection: (e, ctx, o) => this.focusMachine(rows[o.dataPointIndex].machine_id),
                xAxisLabelClick: (e, ctx, o) => o?.labelIndex >= 0 && this.focusMachine(rows[o.labelIndex].machine_id),
            } },
            series: [{ name: 'Actual / Standart', data: rows.map(r => r.actual_standard) }],
            colors: [({ value }) => color(value)],
            annotations: { yaxis: [{ y: 100, strokeDashArray: 4, borderColor: t.ink2, opacity: .6 }] },
            plotOptions: { bar: { columnWidth: rows.length > 12 ? '70%' : '55%', borderRadius: 3, borderRadiusApplication: 'end', dataLabels: { position: 'top' } } },
            dataLabels: { enabled: true, offsetY: -16, formatter: v => fmt(v, 1) + '%', style: { fontSize: '9.5px', fontWeight: 600, colors: [t.ink] } },
            xaxis: { categories: rows.map(r => r.code), axisBorder: { color: t.axis }, axisTicks: { show: false },
                labels: { rotate: -45, rotateAlways: rows.length > 8, style: { fontSize: '10px' } } },
            yaxis: { min: 0, max, tickAmount: 4, labels: { formatter: v => fmt(v, 0) + '%', style: { fontSize: '10px' } } },
            grid: { borderColor: t.grid, padding: { left: 0, right: 4, top: 0 } },
            legend: { show: false },
            tooltip: { theme: t.mode, custom: ({ dataPointIndex: i }) => {
                const r = rows[i];
                return `<div class="px-3 py-2 text-[12px]"><div class="font-semibold mb-0.5">${esc(r.code)}</div>`
                    + `Actual / Standart ${fmt(r.actual_standard, 1)}%<br>Act output ${fmt(r.act_output, 1)} · Std output ${fmt(r.std_output, 1)} pcs/jam</div>`;
            } },
        }));
    },

    /* 4. Stacked bar menit Set Up & Downtime per tanggal */
    renderLoss() {
        const t = boardTheme(), days = this.d.month.days;
        if (!days.some(r => r.setup + r.downtime > 0)) return this.empty('ch-md-loss', 'Belum ada Set Up / Downtime');
        this.draw('ch-md-loss', base(t, {
            chart: { type: 'bar', height: 210, stacked: true, toolbar: { show: false } },
            series: [{ name: 'Set up + Bongkar', data: days.map(r => r.setup) }, { name: 'Downtime', data: days.map(r => r.downtime) }],
            colors: [t.gold, t.bad],
            plotOptions: { bar: { columnWidth: '70%', borderRadius: 2, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last' } },
            xaxis: { categories: days.map(r => String(r.day)), axisBorder: { color: t.axis }, axisTicks: { show: false },
                labels: { rotate: 0, hideOverlappingLabels: true, style: { fontSize: '9px' } } },
            yaxis: { labels: { formatter: v => fmt(v), style: { fontSize: '10px' } } },
            grid: { borderColor: t.grid, padding: { left: 0, right: 4, top: 0 } },
            legend: { position: 'top', horizontalAlign: 'right', fontSize: '11px', labels: { colors: t.ink2 }, markers: { size: 4 } },
            tooltip: { theme: t.mode, shared: true, intersect: false, y: { formatter: v => fmt(v) + ' mnt' } },
        }));
    },

    /* 5. Bar total pcs per mesin + garis Cutting Time % dan DT & SU Rate % (sumbu kanan) */
    renderProduction() {
        const t = boardTheme(), rows = this.d.machines;
        if (!rows.length) return this.empty('ch-md-production', undefined, 300);
        const maxPcs = niceCeil(Math.max(1, ...rows.map(r => r.pcs)) * 1.15);
        this.draw('ch-md-production', base(t, {
            chart: { type: 'line', height: 310, toolbar: { show: false }, events: {
                dataPointSelection: (e, ctx, o) => this.focusMachine(rows[o.dataPointIndex].machine_id),
                xAxisLabelClick: (e, ctx, o) => o?.labelIndex >= 0 && this.focusMachine(rows[o.labelIndex].machine_id),
            } },
            series: [
                { name: 'Total cutting pcs', type: 'column', data: rows.map(r => r.pcs) },
                { name: 'Cutting time %', type: 'line', data: rows.map(r => r.cutting_pct) },
                { name: 'DT & SU rate %', type: 'line', data: rows.map(r => r.loss_pct) },
            ],
            colors: [t.teal, t.blue, t.gold],
            stroke: { width: [0, 2.5, 2.5], curve: 'straight' },
            markers: { size: [0, 4, 4], strokeWidth: 0 },
            plotOptions: { bar: { columnWidth: '55%', borderRadius: 3, borderRadiusApplication: 'end', dataLabels: { position: 'top' } } },
            dataLabels: { enabled: true, offsetY: -6, formatter: (v, o) => o.seriesIndex === 0 ? fmt(v) : fmt(v, 0) + '%',
                style: { fontSize: '9.5px', fontWeight: 600, colors: [t.ink, t.blue, t.gold] }, background: { enabled: false } },
            xaxis: { categories: rows.map(r => r.code), axisBorder: { color: t.axis }, axisTicks: { show: false },
                labels: { rotate: -45, rotateAlways: rows.length > 8, style: { fontSize: '10px' } } },
            yaxis: [
                { seriesName: 'Total cutting pcs', min: 0, max: maxPcs, tickAmount: 4, labels: { formatter: v => short(v), style: { fontSize: '10px' } } },
                { seriesName: 'Cutting time %', opposite: true, min: 0, max: 100, tickAmount: 4, labels: { formatter: v => fmt(v, 0) + '%', style: { fontSize: '10px' } } },
                { seriesName: 'Cutting time %', show: false, min: 0, max: 100 },
            ],
            legend: { position: 'bottom', horizontalAlign: 'center', fontSize: '11px', labels: { colors: t.ink2 }, markers: { size: 4 } },
            tooltip: { theme: t.mode, shared: true, intersect: false, y: { formatter: (v, o) => o.seriesIndex === 0 ? fmt(v) + ' pcs' : fmt(v, 1) + '%' } },
        }));
    },

    /*
     * 6. Presentase Actual / Planning: batang Actual & Planning (pcs) per mesin + garis Actual ÷ Planning % (sumbu kanan).
     * Titik hijau ≥ 100%, kuning 90–99%, merah < 90%.
     */
    renderEfficiency() {
        const t = boardTheme(), rows = this.d.machines;
        if (!rows.length) return this.empty('ch-md-eff', undefined, 300);
        const pcsMax = niceCeil(Math.max(1, ...rows.map(r => Math.max(r.pcs, r.planned_qty || 0))) * 1.15);
        const ratio = (r) => r.productivity === null || r.productivity === undefined ? null : r.productivity;
        const effMax = Math.max(120, niceCeil(Math.max(0, ...rows.map(r => ratio(r) || 0)) * 1.1));
        const effColor = (r) => ratio(r) === null ? t.muted : (ratio(r) >= 100 ? t.good : (ratio(r) >= 90 ? t.gold : t.bad));
        this.draw('ch-md-eff', base(t, {
            chart: { type: 'line', height: 310, toolbar: { show: false } },
            series: [
                { name: 'Actual', type: 'column', data: rows.map(r => r.pcs) },
                { name: 'Planning', type: 'column', data: rows.map(r => r.planned_qty || null) },
                { name: 'Actual / Planning', type: 'line', data: rows.map(ratio) },
            ],
            colors: [t.teal, t.blue, t.gold],
            stroke: { width: [0, 0, 2], curve: 'straight' },
            markers: { size: [0, 0, 5], strokeWidth: 2, strokeColors: t.surface, hover: { size: 7 },
                discrete: rows.map((r, i) => ({ seriesIndex: 2, dataPointIndex: i, fillColor: effColor(r), strokeColor: t.surface, size: 5 })) },
            plotOptions: { bar: { columnWidth: '70%', borderRadius: 3, borderRadiusApplication: 'end', dataLabels: { position: 'top' } } },
            dataLabels: { enabled: true, enabledOnSeries: [0, 1, 2], offsetY: -6,
                formatter: (v, o) => v === null || v === undefined ? '' : (o.seriesIndex === 2 ? fmt(v, 0) + '%' : short(v)),
                style: { fontSize: '9px', fontWeight: 600, colors: [t.ink, t.ink2, t.gold] }, background: { enabled: false } },
            xaxis: { categories: rows.map(r => r.code), axisBorder: { color: t.axis }, axisTicks: { show: false }, tooltip: { enabled: false },
                labels: { rotate: -45, rotateAlways: rows.length > 8, style: { fontSize: '10px' } } },
            yaxis: [
                { seriesName: 'Actual', min: 0, max: pcsMax, tickAmount: 4, labels: { formatter: v => short(v), style: { fontSize: '10px' } } },
                { seriesName: 'Actual', show: false, min: 0, max: pcsMax },
                { seriesName: 'Actual / Planning', opposite: true, min: 0, max: effMax, tickAmount: 4, labels: { formatter: v => fmt(v, 0) + '%', style: { fontSize: '10px' } } },
            ],
            legend: { position: 'bottom', horizontalAlign: 'center', fontSize: '11px', labels: { colors: t.ink2 }, markers: { size: 4 } },
            tooltip: { theme: t.mode, shared: true, intersect: false, custom: ({ dataPointIndex: i }) => {
                const r = rows[i];
                return `<div class="px-3 py-2 text-[12px]"><div class="font-semibold mb-0.5">${esc(r.code)}</div>`
                    + `Actual ${fmt(r.pcs)} pcs · Planning ${r.planned_qty ? fmt(r.planned_qty) + ' pcs' : 'belum ada'}<br>`
                    + `Actual / Planning ${ratio(r) === null ? '-' : fmt(ratio(r), 1) + '%'}</div>`;
            } },
        }));
    },

    /* 7. NG tertinggi per mesin (hasil NG = Reject, NG rate %), urut terbesar */
    renderNg() {
        const t = boardTheme(), rows = this.d.ng_top;
        if (!rows.length) return this.empty('ch-md-ng', 'Tidak ada NG pada tanggal ini', 300);
        this.draw('ch-md-ng', base(t, {
            chart: { type: 'bar', height: 310, toolbar: { show: false }, events: { dataPointSelection: (e, ctx, o) => this.openNg(rows[o.dataPointIndex]) } },
            series: [{ name: 'NG rate', data: rows.map(r => r.rate) }],
            colors: [t.pink],
            plotOptions: { bar: { columnWidth: '55%', borderRadius: 3, borderRadiusApplication: 'end', dataLabels: { position: 'top' } } },
            dataLabels: { enabled: true, offsetY: -16, formatter: v => fmt(v, 1) + '%', style: { fontSize: '10px', fontWeight: 600, colors: [t.ink] } },
            xaxis: { categories: rows.map(r => r.code), axisBorder: { color: t.axis }, axisTicks: { show: false },
                labels: { rotate: -45, rotateAlways: rows.length > 5, style: { fontSize: '10px' } } },
            yaxis: { min: 0, max: niceCeil(Math.max(...rows.map(r => r.rate)) * 1.25), tickAmount: 4, labels: { formatter: v => fmt(v, 1) + '%', style: { fontSize: '10px' } } },
            legend: { show: false },
            tooltip: { theme: t.mode, y: { formatter: (v, o) => `${fmt(v, 2)}% · ${fmt(rows[o.dataPointIndex].ng)} dari ${fmt(rows[o.dataPointIndex].pcs)} pcs` } },
        }));
    },
}));

/* ------------------------------------------------------------------ ⓘ rumus & sumber data (komponen <x-info-tip>) */
Alpine.data('infoTip', () => ({
    open: false,
    style: '',
    toggle() {
        if (this.open) { this.open = false; return; }
        const r = this.$refs.btn.getBoundingClientRect();
        const w = Math.min(360, window.innerWidth - 32);
        const left = Math.min(Math.max(16, r.left), window.innerWidth - 16 - w);
        const below = window.innerHeight - r.bottom;
        // tampil di bawah tombol; jika ruang di bawah sempit, tampil di atasnya
        this.style = below >= 220 || below >= r.top
            ? `left:${left}px;top:${r.bottom + 6}px;width:${w}px;max-height:${below - 22}px`
            : `left:${left}px;bottom:${window.innerHeight - r.top + 6}px;width:${w}px;max-height:${r.top - 22}px`;
        this.open = true;
    },
    init() {
        // panel ber-posisi tetap: tutup saat halaman / tabel digulir supaya tidak "melayang" terpisah dari tombolnya
        const close = (e) => { if (this.open && !e?.target?.closest?.('.info-pop')) this.open = false; };
        window.addEventListener('scroll', close, { passive: true, capture: true });
        window.addEventListener('resize', close);
    },
}));

/* ------------------------------------------------------------------ detail laporan (halaman data produksi) */
Alpine.data('reportDetail', () => ({
    open: false,
    loading: false,
    r: null,
    async show(url) {
        this.open = true;
        this.loading = true;
        this.r = null;
        try {
            this.r = await (await fetch(url, { headers: { Accept: 'application/json' } })).json();
        } finally {
            this.loading = false;
        }
    },
    fmt: (v) => nf.format(v),
}));

/* ------------------------------------------------------------------ schedule produksi: tambah / edit satu baris */
Alpine.data('scheduleEditor', (cfg) => ({
    cfg,
    /* Pilih customer yang bisa dicari (forms._customer_search) memakai fungsi yang sama dengan form karu */
    ...(({ comboPlace, searchLabels, isNewLabel }) => ({ comboPlace, searchLabels, isNewLabel }))(karuFormBase({})),
    /* Error validasi server per kolom (hanya untuk isian form tambah / edit) */
    err(field) { return cfg.old ? (cfg.errors?.[field]?.[0] || '') : ''; },
    show: false,
    row: {},
    st: { show: false, order_no: '', status: 'open', note: '', pro_ok: 0, pro_plan: 0 },
    nf: (v) => nf.format(v || 0),
    /* Status PRO: Open / Proses dihitung otomatis; tiap tombol (Selesai / Cancel / Buka lagi) membuka konfirmasi untuk aksinya sendiri */
    openStatus(p, status) {
        this.st = { show: true, order_no: p.order_no, status, note: status === 'open' ? '' : (p.note || ''), pro_ok: p.pro_ok, pro_plan: p.pro_plan };
    },
    blank() {
        return { id: null, past: false, filled: [], schedule_date: cfg.defaultDate, machine_id: '', order_no: '', customer: '', material_code: '', ps: '', spec: '',
            diameter_mm: '', thickness_mm: '', length_mm: '', std_per_hour: '', material_lt: '', planned_qty: '', daily_planned_qty: '', planned_kg: '', setup_time: '', work_time: '', remarks: '', total_hours: '',
            ppic_status: '', size_code: '', running_hours: '', start_hour: '', stop_hour: '' };
    },
    /* Gagal simpan (validasi server) → form dibuka lagi dengan isian terakhir */
    init() {
        if (cfg.old) this.openRow({ ...this.blank(), ...cfg.old, id: cfg.old.id || null });
    },
    /* bukan open(): nama itu dipakai kartu import di dalamnya */
    openRow(row) {
        this.row = { ...row, machine_id: row.machine_id ? String(row.machine_id) : '' };
        this.show = true;
    },
    openNew() { this.openRow(this.blank()); },
    /* Baris tanggal lalu: kolom yang sudah terisi tidak bisa diubah (server tetap memakai nilai lama) */
    locked(field) { return !!this.row.past && (this.row.filled || []).includes(field); },
    openEdit(row) { this.openRow(row); },
}));

/* ------------------------------------------------------------------ kartu karyawan (klik nama pengguna) */
/*
 * Menu samping bertingkat: parent dibuka / ditutup, status tiap parent diingat di browser (localStorage "nav-open").
 * Parent berisi halaman yang sedang dibuka selalu terbuka saat halaman dimuat. Default: semua parent terbuka.
 */
Alpine.data('navTree', (keys, activeKey) => ({
    open: {},
    init() {
        let saved = {};
        try { saved = JSON.parse(localStorage.getItem('nav-open') || '{}') || {}; } catch (e) { saved = {}; }
        this.open = Object.fromEntries(keys.map(k => [k, k === activeKey ? true : saved[k] !== false]));
    },
    isOpen(key) { return !!this.open[key]; },
    toggle(key) {
        this.open[key] = !this.open[key];
        try { localStorage.setItem('nav-open', JSON.stringify(this.open)); } catch (e) {}
    },
}));

/*
 * Form tambah / edit di halaman Data master (modal). cfg: storeUrl, updateUrl (dengan __ID__), blank (isian kosong),
 * numeric (kolom angka: koma diubah jadi titik sebelum dikirim). Berhasil → halaman dimuat ulang (pesan sukses dari server).
 */
Alpine.data('masterForm', (cfg) => ({
    show: false,
    mode: 'create',
    id: null,
    record: null,
    f: { ...cfg.blank },
    errors: {},
    saving: false,
    failed: '',
    openCreate(preset = {}) {
        Object.assign(this, { mode: 'create', id: null, record: null, f: { ...cfg.blank, ...preset }, errors: {}, failed: '', show: true });
        this.focusFirst();
    },
    openEdit(record) {
        const f = { ...cfg.blank };
        Object.keys(f).forEach(k => { if (record[k] !== undefined && record[k] !== null) f[k] = typeof record[k] === 'number' ? String(record[k]).replace('.', ',') : record[k]; });
        Object.assign(this, { mode: 'edit', id: record.id, record, f, errors: {}, failed: '', show: true });
        this.focusFirst();
    },
    close() { if (!this.saving) this.show = false; },
    focusFirst() { this.$nextTick(() => this.$refs.panel?.querySelector('input:not([disabled]):not([type=hidden]), select:not([disabled])')?.focus()); },
    err(k) { return this.errors[k]?.[0] || ''; },
    async save() {
        if (this.saving) return;
        this.saving = true; this.errors = {}; this.failed = '';
        const body = { ...this.f };
        (cfg.numeric || []).forEach(k => { body[k] = String(body[k] ?? '').trim().replace(',', '.') || null; });
        Object.keys(body).forEach(k => { if (body[k] === '') body[k] = null; });
        if (this.mode === 'edit') body._method = 'PUT';
        try {
            const res = await fetch(this.mode === 'edit' ? cfg.updateUrl.replace('__ID__', this.id) : cfg.storeUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify(body),
            });
            if (res.status === 422) { this.errors = (await res.json()).errors || {}; return; }
            if (!res.ok) { this.failed = res.status === 419 ? 'Sesi habis, muat ulang halaman lalu coba lagi.' : 'Gagal menyimpan (' + res.status + '). Coba lagi.'; return; }
            window.location.reload();
        } catch (e) {
            this.failed = 'Tidak bisa terhubung ke server. Cek koneksi lalu coba lagi.';
        } finally {
            this.saving = false;
        }
    },
}));

Alpine.data('employeeCard', () => ({
    show: false,
    loading: false,
    e: null,
    async open(url) {
        this.show = true;
        this.loading = true;
        this.e = null;
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            if (res.ok) this.e = await res.json();
        } finally {
            this.loading = false;
        }
    },
    initials() { return (this.e?.name || '?').split(/\s+/).slice(0, 2).map(s => s[0]).join('').toUpperCase(); },
}));

/* ------------------------------------------------------------------ form karu (HP) */
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content;
/* Jam sekarang dalam WIB (Asia/Jakarta), tidak tergantung pengaturan zona waktu HP */
const wibHour = () => {
    try {
        return Number(new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Jakarta', hour: '2-digit', hourCycle: 'h23' }).format(new Date()));
    } catch (e) {
        return new Date().getHours();
    }
};
const guessFormDate = (today) => {
    if (wibHour() >= 7) return today;
    const d = new Date(today + 'T12:00:00');
    d.setDate(d.getDate() - 1);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

/*
 * Kamera di dalam halaman (getUserMedia). Foto langsung jadi JPEG di memori browser, tidak lewat aplikasi kamera HP:
 * aplikasi kamera bisa gagal menyerahkan foto ke browser saat penyimpanan HP hampir penuh, dan browser kadang memuat
 * ulang halaman ketika aplikasi kamera dibuka. Hasil: File (foto), null (dibatalkan), undefined (kamera tidak tersedia).
 */
let inPageCameraBlocked = false;
async function takePhoto(max = 1600, quality = 0.82) {
    if (inPageCameraBlocked || !navigator.mediaDevices?.getUserMedia) return undefined;
    let stream;
    try {
        stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } } });
    } catch (e) {
        inPageCameraBlocked = true; // izin ditolak / tidak ada kamera: berikutnya langsung pakai kamera bawaan HP
        return undefined;
    }
    return new Promise((resolve) => {
        const wrap = document.createElement('div');
        wrap.className = 'cam-overlay';
        wrap.innerHTML = '<video playsinline autoplay muted></video>'
            + '<div class="cam-bar"><button type="button" class="btn" data-act="cancel">Batal</button>'
            + '<button type="button" class="cam-shutter" data-act="shot" aria-label="Ambil foto"></button><span class="cam-spacer"></span></div>';
        const video = wrap.querySelector('video');
        const done = (file) => {
            stream.getTracks().forEach(t => t.stop());
            document.removeEventListener('keydown', onKey);
            wrap.remove();
            resolve(file);
        };
        const onKey = (e) => { if (e.key === 'Escape') done(null); };
        wrap.querySelector('[data-act=cancel]').addEventListener('click', () => done(null));
        wrap.querySelector('[data-act=shot]').addEventListener('click', () => {
            if (!video.videoWidth) return; // kamera belum siap
            const scale = Math.min(1, max / Math.max(video.videoWidth, video.videoHeight));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(video.videoWidth * scale);
            canvas.height = Math.round(video.videoHeight * scale);
            canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
            canvas.toBlob(b => done(b ? new File([b], 'foto-' + Date.now() + '.jpg', { type: 'image/jpeg' }) : null), 'image/jpeg', quality);
        });
        document.addEventListener('keydown', onKey);
        document.body.appendChild(wrap);
        video.srcObject = stream;
    });
}

/* Perkecil foto di HP sebelum diunggah (maks 1600 px, JPEG) supaya cepat & hemat penyimpanan. */
async function compressImage(file, max = 1600, quality = 0.82) {
    if (!file.type.startsWith('image/')) return file;
    try {
        const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, max / Math.max(bmp.width, bmp.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bmp.width * scale);
        canvas.height = Math.round(bmp.height * scale);
        canvas.getContext('2d').drawImage(bmp, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise(r => canvas.toBlob(r, 'image/jpeg', quality));
        return blob && blob.size < file.size ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
    } catch (e) {
        return file;
    }
}

function karuFormBase(cfg) {
    return {
        cfg: cfg.config,
        errors: {},
        saving: false,
        uploading: 0,
        message: '',
        errSnap: {},
        /* Pesan error hilang sendiri begitu isian kolom itu diubah (tidak perlu menunggu Simpan lagi). */
        err(path) {
            const e = this.errors[path]?.[0];
            if (!e) return '';
            return path in this.errSnap && this.snapOf(path) !== this.errSnap[path] ? '' : e;
        },
        hasErr(prefix) { return Object.keys(this.errors).some(k => (k === prefix || k.startsWith(prefix + '.')) && this.err(k)); },
        /* Nilai isian di balik path error server, mis. "checks.0.compliance_option_ids" → c.compliance_ids (+ Lainnya). */
        snapOf(path) {
            const alias = {
                compliance_option_ids: ['compliance_ids', 'compliance_other_on', 'compliance_other'],
                attachments: ['photos'], pipe_attachments: ['pipe_photos', 'pipe_photo_url'], pipe_photo_url: ['pipe_photos', 'pipe_photo_url'],
                jig_option_ids: ['jig_ids', 'jig_other_on', 'jig_other'], packaging_option_id: ['packaging_option_id', 'packaging_other'],
                department_ids: ['department_ids', 'department_other_on', 'department_other'], visual_option_id: ['visual_option_id', 'visual_other'],
                defect: ['defect', 'defect_other'], tool_ids: ['tool_ids', 'tool_other_on', 'tool_other'],
                ok_qty: ['ok_qty', 'planned_qty', 'second_grade_qty', 'nc_qty'],
            };
            const parts = path.split('.');
            const last = parts.pop();
            let node = this.f;
            for (const p of parts) node = node?.[p];
            const keys = alias[last] || [last];
            try { return JSON.stringify(keys.map(k => node?.[k] ?? null)); } catch (e) { return ''; }
        },
        showErrors(errors, message = 'Ada isian yang perlu diperbaiki (ditandai merah).') {
            this.errors = errors;
            this.errSnap = Object.fromEntries(Object.keys(errors).map(k => [k, this.snapOf(k)]));
            this.message = message;
            // ambil yang terlihat: form evaluasi punya tampilan kartu (HP) dan tabel (layar lebar)
            this.$nextTick(() => [...document.querySelectorAll('[data-error="1"]')].find(el => el.offsetParent !== null)
                ?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        },
        /*
         * Angka ukur: angka & koma (titik dianggap koma), maks. 2 angka di belakang koma; Tinggi IB boleh diawali minus.
         * Lebih dari satu koma (mis. "1.5.6") tidak diubah diam-diam: dibiarkan apa adanya lalu ditandai salah format.
         */
        cleanDecimal(v, allowMinus = false) {
            let s = String(v ?? '').replace(/\./g, ',').replace(allowMinus ? /[^\d,-]/g : /[^\d,]/g, '');
            const neg = allowMinus && s.startsWith('-');
            s = s.replace(/-/g, '');
            const [int, ...rest] = s.split(',');
            if (rest.length === 1) s = int + ',' + rest[0].slice(0, 2);
            return (neg ? '-' : '') + s;
        },
        /* Pesan salah untuk angka ukur (null = benar). positive: harus > 0. */
        decimalError(v, label, { required = true, allowMinus = false, positive = true } = {}) {
            const s = String(v ?? '').trim();
            if (s === '' || s === '-') return required ? `${label} wajib diisi.` : null;
            if (!(allowMinus ? /^-?\d+(,\d{1,2})?$/ : /^\d+(,\d{1,2})?$/).test(s)) return `Format ${label} tidak valid. Contoh: 28,12 (satu koma, maks. 2 angka di belakang koma).`;
            if (positive && Number(s.replace(',', '.')) <= 0) return `${label} harus lebih dari 0.`;
            if (Math.abs(Number(s.replace(',', '.'))) > 100000) return `${label} maksimal 100000.`;
            return null;
        },
        machineCode(id) { return (this.cfg.machines || []).find(m => String(m.id) === String(id))?.code || ''; },
        /* Cari mesin: semua kata yang diketik harus ada di kode mesin (tidak peduli huruf besar / tanda hubung). */
        searchMachines(list, q) {
            const norm = (s) => String(s || '').toLowerCase().replace(/[^a-z0-9]+/g, ' ');
            const words = norm(q).split(' ').filter(Boolean);
            return words.length ? list.filter(m => { const code = norm(m.code); const flat = code.replace(/ /g, ''); return words.every(w => code.includes(w) || flat.includes(w)); }) : list;
        },
        /*
         * Posisi daftar pilihan (mesin / customer / defect): di ruang yang terlihat antara header atas dan bar Simpan bawah.
         * Buka ke atas hanya bila ruang di bawah sempit; tinggi daftar dibatasi supaya kolom cari tidak tertutup header.
         */
        comboPlace(btn, minWidth = 240) {
            const r = btn.getBoundingClientRect();
            const top = (document.querySelector('header.sticky')?.getBoundingClientRect().bottom || 0) + 8;
            const bottom = (document.querySelector('.sticky-bar')?.getBoundingClientRect().top || window.innerHeight) - 8;
            const below = bottom - r.bottom - 4, above = r.top - top - 4;
            const up = below < 240 && above > below;
            const listMax = Math.max(96, Math.min(280, (up ? above : below) - 64));
            const left = Math.max(8, Math.min(r.left, window.innerWidth - Math.max(r.width, minWidth) - 8));
            return {
                pos: `position:fixed;z-index:60;right:auto;left:${left}px;width:${Math.max(r.width, minWidth)}px;`
                    + (up ? `top:auto;bottom:${window.innerHeight - r.top + 4}px` : `top:${r.bottom + 4}px`),
                listMax,
            };
        },
        /* Cari customer: semua kata yang diketik harus ada di nama customer. */
        searchCustomers(q) { return this.searchLabels(this.cfg.customers || [], q); },
        /* Pilihan berupa teks (customer, jenis defect, alat bantu): semua kata harus ada, yang diawali kata pertama tampil dulu. */
        searchLabels(list, q) {
            const norm = (s) => String(s || '').toLowerCase().replace(/[^a-z0-9]+/g, ' ');
            const words = norm(q).split(' ').filter(Boolean);
            if (!words.length) return list;
            // nama yang diawali kata pertama yang diketik tampil lebih dulu (mis. "rin" → RINNAI sebelum AGRINUSA)
            const starts = (n) => n.split(' ').some(part => part.startsWith(words[0]));
            const hits = list.filter(name => { const n = norm(name); return words.every(w => n.includes(w)); });
            return [...hits.filter(name => starts(norm(name))), ...hits.filter(name => !starts(norm(name)))];
        },
        /* Nama yang diketik belum ada di daftar → bisa dipakai sebagai customer baru */
        isNewCustomer(q) { return this.isNewLabel(this.cfg.customers || [], q); },
        isNewLabel(list, q) {
            const name = String(q || '').trim().toUpperCase();
            return name !== '' && !list.some(c => String(c).toUpperCase() === name);
        },
        /* Schedule produksi: cari PRO / customer di schedule sekitar tanggal form (2 hari sebelum s.d. 1 hari sesudah). */
        async scheduleSearch(q, withClosed = false) {
            const url = new URL(cfg.scheduleUrl, window.location.origin);
            url.searchParams.set('q', String(q || '').trim());
            if (withClosed) url.searchParams.set('closed', '1');
            if (this.f?.form_date) url.searchParams.set('date', this.f.form_date);
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!res.ok) throw new Error('schedule');
            return (await res.json()).rows || [];
        },
        scheduleDay(d) { return fmtDate(d); },
        scheduleStatus(s) { return { open: 'Open', proses: 'Proses', selesai: 'Selesai', cancel: 'Cancel' }[s] || s; },
        /* Isian hasil OK terakhir PRO: "terakhir Kurniawan · 1 Des S2 · 2.000 pcs" (import admin atau Form Rekapan karu) */
        scheduleLast(l) { return l ? `terakhir ${l.by} · ${fmtDate(l.date)} S${l.shift} · ${nf.format(l.ok)} pcs` : ''; },
        /* Angka schedule (22.2) ke isian ukur form (22,2) */
        commaNum(v) { return v === null || v === undefined || v === '' ? '' : String(v).replace('.', ','); },
        nfmt(v) { return nf.format(v); },
        /* Jenis mesin form karu (umum / laser / exs) dari daftar mesin */
        machineFormType(id) { return (this.cfg.machines || []).find(m => String(m.id) === String(id))?.type || ''; },
        optLabels(group) { return this.opts(group).map(o => o.label); },
        opts(group) { return this.cfg.options[group] || []; },
        /* Visual OK = centang hijau, NG = silang merah */
        /* Visual: hanya OK yang hijau; NG, Perlu tindak lanjut & Lainnya merah (perlu perhatian) */
        visualTone(label) { return String(label || '').trim().toUpperCase() === 'OK' ? 'tick-ok' : 'tick-ng'; },
        /* Area awal form baru = area tugas karu (tetap bisa diganti; semua karu bisa input di semua area & mesin) */
        defaultArea() { return cfg.karu?.defaultAreaId ? String(cfg.karu.defaultAreaId) : ''; },
        /* Mesin Packing / Repair: dari form yang diedit; form baru langsung terpilih bila mesinnya hanya satu */
        defaultProcessMachine(saved) {
            if (saved) return String(saved);
            const list = cfg.processMachines || [];
            return list.length === 1 ? String(list[0].id) : '';
        },
        /* Form dari kartu area / form lama ber-area: area tetap (tidak bisa diganti, juga dari draf yang dipulihkan) */
        lockFixedArea() { if (cfg.fixedAreaId) this.f.area_id = String(cfg.fixedAreaId); },
        /*
         * Mesin boleh dipilih di area form: mesin area itu, atau mesin yang sudah tersimpan di form lama (data sebelum aturan area).
         * Tanpa area ("Semua area") semua mesin boleh.
         */
        machineInArea(m) {
            if (!this.f.area_id || String(m.area_id) === String(this.f.area_id)) return true;
            const rows = cfg.payload?.items || cfg.payload?.checks || [];
            return rows.some(r => String(r.machine_id) === String(m.id));
        },

        /* key: daftar foto di baris itu (photos = evidence umum, pipe_photos = foto visual pipa) */
        /* Tombol kamera: pakai kamera di dalam halaman; bila tidak tersedia, buka kamera bawaan HP lewat input file. */
        async pickPhoto(row, key, input) {
            const file = await takePhoto();
            if (file === undefined) { input.click(); return; }
            if (file) this.addPhotos(row, [file], key);
        },
        async addPhotos(row, files, key = 'photos') {
            for (const f of Array.from(files || [])) {
                this.uploading++;
                row[key].push({ id: null, url: URL.createObjectURL(f), uploading: true, error: '' });
                const tmp = row[key][row[key].length - 1]; // ambil versi reaktif (proxy) supaya tampilan ikut berubah
                try {
                    // aplikasi kamera HP kadang mengembalikan file kosong saat penyimpanan HP penuh
                    if (!f.size) throw new Error('Foto kosong, memori HP kemungkinan penuh. Kosongkan sebagian memori HP lalu foto ulang.');
                    const file = await compressImage(f);
                    // Normalnya foto sudah diperkecil (±200–500 KB). Bila HP gagal memperkecil, jangan kirim file raksasa.
                    if (file.size > 8 * 1024 * 1024) throw new Error('Foto terlalu besar (maks 8 MB). Ambil ulang dengan resolusi lebih kecil.');
                    const body = new FormData();
                    body.append('file', file);
                    const res = await fetch(cfg.uploadUrl, { method: 'POST', body, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } })
                        .catch(() => { throw new Error('Koneksi terputus. Hapus foto merah lalu foto ulang.'); });
                    const data = await res.json().catch(() => ({}));
                    // halaman form dibiarkan terbuka lama (pengecekan berkala) → sesi login habis
                    if (res.status === 419 || res.status === 401) throw new Error('Sesi login habis. Muat ulang halaman (isian aman tersimpan), lalu foto ulang.');
                    if (!res.ok) throw new Error(data.errors?.file?.[0] || data.message || 'Gagal mengunggah');
                    Object.assign(tmp, { id: data.id, serverUrl: data.url, uploading: false });
                } catch (e) {
                    Object.assign(tmp, { uploading: false, error: e.message });
                    this.message = 'Foto gagal diunggah: ' + e.message; // tampil di bar Simpan, terbaca di HP
                } finally {
                    this.uploading--;
                }
            }
        },
        removePhoto(row, i, key = 'photos') { row[key].splice(i, 1); },

        clean(v) { return v === '' || v === undefined ? null : v; },
        optVal(v) { return v === 'other' || v === '' || v === undefined ? null : Number(v); },

        /*
         * Draf otomatis di perangkat: isian yang sudah diketik tidak hilang walau gagal simpan, sesi login habis,
         * koneksi putus atau halaman termuat ulang. Draf dihapus setelah form berhasil disimpan.
         */
        // per akun: HP / tablet yang dipakai bergantian tidak memulihkan isian (dan foto) karu lain
        draftKey: 'draft:' + (cfg.karu?.userId ?? '') + ':' + location.pathname,
        draftRestored: false,
        withDraft(fresh) {
            try {
                const d = JSON.parse(localStorage.getItem(this.draftKey) || 'null');
                if (d?.f && Date.now() - d.at < 14 * 864e5) { this.draftRestored = true; return d.f; }
            } catch (e) { /* penyimpanan tidak tersedia */ }
            return fresh;
        },
        watchDraft() {
            let timer;
            this.$watch('f', () => { clearTimeout(timer); timer = setTimeout(() => this.saveDraft(), 400); });
        },
        saveDraft() {
            const isPhotos = (v) => Array.isArray(v) && v.some(p => p && typeof p === 'object' && 'url' in p);
            const f = JSON.parse(JSON.stringify(this.f, (k, v) => isPhotos(v)
                ? v.filter(p => p.id).map(p => ({ id: p.id, url: p.serverUrl || p.url }))
                : v));
            try { localStorage.setItem(this.draftKey, JSON.stringify({ at: Date.now(), f })); } catch (e) { /* penuh / diblokir */ }
        },
        clearDraft() { try { localStorage.removeItem(this.draftKey); } catch (e) { /* abaikan */ } },
        /*
         * Draf yang dipulihkan di halaman isi baru: jam yang belum diubah manual (auto_time) diganti jam sekarang (WIB),
         * tanggal & area mengikuti halaman yang dibuka.
         * Halaman ubah (ada payload) tidak disentuh.
         */
        refreshDraftTimes(rows, field) {
            if (!this.draftRestored || cfg.payload) return;
            rows.forEach(r => { if (r.auto_time !== false) { r[field] = wibTime(); } });
            ['form_date', 'area_id', 'packing_area'].forEach(k => { if (cfg.defaults?.[k] && k in this.f) this.f[k] = cfg.defaults[k]; });
        },
        discardDraft() {
            if (!confirm('Buang isian yang belum tersimpan dan mulai dari awal?')) return;
            this.clearDraft();
            location.reload();
        },

        async submit(payload) {
            if (this.uploading) { this.message = 'Tunggu, foto masih diunggah…'; return; }
            this.saving = true;
            this.errors = {};
            this.errSnap = {};
            this.message = '';
            try {
                const res = await fetch(cfg.action, {
                    method: cfg.method,
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify(payload),
                });
                const data = await res.json().catch(() => ({}));
                if (res.status === 422) {
                    this.showErrors(data.errors || {});
                    return;
                }
                if (res.status === 419 || res.status === 401) {
                    this.message = 'Sesi login habis. Isian Anda aman tersimpan di perangkat ini — muat ulang halaman / login lagi, lalu tekan Simpan.';
                    return;
                }
                if (!res.ok) { this.message = data.message || 'Gagal menyimpan. Isian tetap ada, coba lagi.'; return; }
                this.clearDraft();
                window.location = data.redirect;
            } catch (e) {
                this.message = 'Koneksi terputus. Isian tetap ada, data belum tersimpan — coba Simpan lagi.';
            } finally {
                this.saving = false;
            }
        },
    };
}

Alpine.data('productionForm', (cfg) => ({
    ...karuFormBase(cfg),
    f: null,
    init() {
        const p = cfg.payload;
        this.f = this.withDraft({
            form_date: p?.form_date || cfg.defaults?.form_date || guessFormDate(cfg.today),
            shift: p?.shift ? String(p.shift) : '', // string: cocok dengan value <option> dropdown shift
            area_id: p?.area_id || cfg.defaults?.area_id || this.defaultArea(),
            substitute_for_id: p?.substitute_for_id || '',
            operator_name: p?.operator_name || '',
            items: (p?.items || []).map(it => ({ ...this.newItem(), ...it, open: false, auto_time: false })),
        });
        // draft / form lama belum punya isian tindak lanjut downtime: dilengkapi default kosong
        this.f.items = this.f.items.map(it => ({ ...this.newItem(), ...it, problems: (it.problems || []).map(p => ({ ...this.newProblem(p.kind), ...p })) }));
        this.lockFixedArea();
        this.refreshDraftTimes(this.f.items, 'planned_start');
        if (!this.f.items.length) this.addItem();
        this.watchDraft();
    },
    /* Satu baris = satu PRO di satu mesin. PRO baru membawa mesin dari baris sebelumnya (ganti PRO di mesin yang sama). */
    newItem(prev = null) {
        return { machine_type: prev?.machine_type || '', machine_id: prev?.machine_id || '', order_no: '', dimension: '', planned_start: wibTime(), auto_time: true, planned_qty: '',
            working_minutes: '', cutting_minutes: '', std_output: '', act_output: '',
            ok_qty: '', second_grade_qty: '', reject_reason: '', nc_qty: '', nc_reason: '', note: '', problems: [], photos: [], kept_options: [], open: true };
    },
    /* Root cause, tindakan perbaikan, PIC & status hanya dipakai bila downtime >= cfg.followUpMinutes (lihat needsFollowUp) */
    newProblem(kind) { return { kind, option_id: '', other_text: '', minutes: '', root_cause: '', corrective_action: '', pic: '', status: '', photos: [] }; },
    /* Downtime (bukan Set Up / Bongkar) selama cfg.followUpMinutes menit ke atas wajib diisi tindak lanjutnya. Sama dengan KaruFormService::needsFollowUp */
    needsFollowUp(p) { return p.kind === 'dt' && p.minutes !== '' && p.minutes !== null && Number(p.minutes) >= this.cfg.followUpMinutes; },
    dtTypeLabel(t) { return { planned: 'Planned DT', unplanned: 'Unplanned DT' }[t] || ''; },
    addItem() {
        const prev = this.f.items[this.f.items.length - 1];
        this.f.items.forEach(i => i.open = false);
        this.f.items.push(this.newItem(prev));
        this.$nextTick(() => document.getElementById('item-' + (this.f.items.length - 1))?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    },
    removeItem(i) { if (confirm('Hapus PRO #' + (i + 1) + ' dari form?')) this.f.items.splice(i, 1); },
    /*
     * PRO dipilih dari schedule: mesin, No. PRO, dimensi, start jam, qty planning & std output terisi otomatis (masih bisa diubah).
     * Karu tinggal mengisi aktual: waktu kerja, cutting time, hasil OK / reject / NC dan problem.
     */
    applySchedule(it, r) {
        it.order_no = r.order_no || ''; // schedule tanpa No. PRO: isian lain terisi, PRO diketik manual
        // mesin dari schedule hanya dipakai bila mesin itu ada di area form; selain itu karu memilih mesin sendiri
        const scheduled = r.machine_id && this.cfg.machines.find(m => String(m.id) === String(r.machine_id));
        if (scheduled && this.machineInArea(scheduled)) { it.machine_id = r.machine_id; it.machine_type = this.machineFormType(r.machine_id) || it.machine_type; }
        if (r.dimension) it.dimension = r.dimension;
        if (r.start) { it.planned_start = r.start; it.auto_time = false; }
        // qty planning = sisa planning PRO bila shift / hari sebelumnya sudah menghasilkan (mis. 2.000 − 200 = 1.800)
        if (r.fill_qty !== null && r.fill_qty !== undefined) it.planned_qty = r.fill_qty;
        // std output (pcs/jam) dari kolom STD PC/JAM schedule; kosong di schedule = diisi karu sendiri
        if (r.std_per_hour) it.std_output = r.std_per_hour;
        it.schedule = { date: r.date, customer: r.customer, pro_ok: r.pro_ok, pro_used: r.pro_used, pro_plan: r.pro_plan, remaining: r.remaining, last: r.last };
    },
    /* Mesin di area form (lihat machineInArea), disaring per jenis mesin */
    machinesFor(it) {
        return this.cfg.machines.filter(m => (!it.machine_type || m.type === it.machine_type) && this.machineInArea(m));
    },
    hasReject(it) { return Number(it.second_grade_qty) > 0; },
    hasNc(it) { return Number(it.nc_qty) > 0; },
    /* Act output (pcs/jam) = (Hasil OK + Reject + NC) ÷ cutting time × 60; reject / NC kosong = 0. null bila belum bisa dihitung. Sama dengan KaruFormService::actOutput */
    actOutput(it) {
        const cutting = Math.trunc(Number(it.cutting_minutes) || 0);
        if (cutting <= 0 || it.ok_qty === '' || it.ok_qty === null || it.ok_qty === undefined) return null;
        const pieces = ['ok_qty', 'second_grade_qty', 'nc_qty'].reduce((a, k) => a + (Math.trunc(Number(it[k])) || 0), 0);
        return Math.round(pieces / cutting * 60 * 100) / 100;
    },
    actOutputText(it) {
        const v = this.actOutput(it);
        return v === null ? '' : v.toLocaleString('id-ID', { maximumFractionDigits: 2 });
    },
    actOutputHint(it) {
        const n = (k) => Math.trunc(Number(it[k])) || 0;
        return `(${fmt(n('ok_qty'))} + ${fmt(n('second_grade_qty'))} + ${fmt(n('nc_qty'))}) ÷ ${fmt(n('cutting_minutes'))} mnt × 60`;
    },
    /*
     * Selisih waktu kerja − cutting time = jatah menit untuk Set Up + Bongkar + Downtime.
     * null bila waktu kerja / cutting time belum diisi.
     */
    spareMinutes(it) {
        if (it.working_minutes === '' || it.working_minutes === null || it.cutting_minutes === '' || it.cutting_minutes === null) return null;
        return Number(it.working_minutes) - Number(it.cutting_minutes);
    },
    usedMinutes(it) { return it.problems.reduce((a, p) => a + (Number(p.minutes) || 0), 0); },
    overMinutes(it) {
        const spare = this.spareMinutes(it);
        return spare !== null && spare >= 0 && this.usedMinutes(it) > spare ? this.usedMinutes(it) - spare : 0;
    },
    /* Menit yang belum dijelaskan: selisih waktu kerja − cutting time wajib habis diisi Set Up / Bongkar / Downtime */
    shortMinutes(it) {
        const spare = this.spareMinutes(it);
        return spare !== null && spare > 0 && this.usedMinutes(it) < spare ? spare - this.usedMinutes(it) : 0;
    },
    /* Kotak jatah menit merah: kelebihan, atau sudah ditolak saat simpan dan masih belum pas */
    budgetBad(it, serverError) {
        return this.overMinutes(it) > 0 || (!!serverError && (this.spareMinutes(it) === null || this.shortMinutes(it) > 0));
    },
    /* Pesan jatah menit di bawah judul Problem; kosong bila belum bisa dihitung */
    budgetText(it) {
        const spare = this.spareMinutes(it);
        if (spare === null) return 'Isi waktu kerja & cutting time dulu: selisihnya jadi jatah menit Set Up / Bongkar / Downtime.';
        if (spare < 0) return 'Cutting time lebih besar dari waktu kerja.';
        const used = this.usedMinutes(it), over = this.overMinutes(it);
        if (over) return `Kelebihan ${over} mnt: total ${used} dari jatah ${spare} mnt. Kecilkan menit Set Up, Bongkar atau Downtime supaya pas.`;
        if (used < spare) return `Terisi ${used} dari ${spare} mnt (waktu kerja − cutting time) · kurang ${spare - used} mnt. Wajib diisi sampai pas sebelum simpan.`;
        return `Pas: ${used} dari ${spare} mnt (waktu kerja − cutting time) sudah terisi.`;
    },
    pickMachine(it) {
        const m = this.cfg.machines.find(x => String(x.id) === String(it.machine_id));
        if (m && it.machine_type !== m.type) { it.machine_type = m.type; this.fixProblems(it); }
    },
    changeType(it) {
        if (it.machine_id && !this.machinesFor(it).some(m => String(m.id) === String(it.machine_id))) it.machine_id = '';
        this.fixProblems(it);
    },
    /*
     * DT: Mesin Laser & EXS (Swaging) hanya memakai daftarnya sendiri; pilihan tanpa jenis mesin = "Mesin lainnya" saja.
     * Pilihan yang sudah tersimpan di form lama (kept_options: nonaktif / jenis mesin lain) tetap ikut supaya tidak hilang saat edit.
     */
    problemOptions(it, kind) {
        const list = kind === 'dt' ? this.opts('dt').filter(o => (o.type || 'umum') === (it.machine_type || 'umum')) : this.opts(kind);
        const kept = (it.kept_options || []).filter(o => o.group === kind && !list.some(x => x.id === o.id));
        return kept.length ? [...list, ...kept] : list;
    },
    kindLabel(kind) { return { setup: 'SET UP', bongkar: 'BONGKAR', dt: 'DT' }[kind] || 'DT'; },
    problemLabel(it, p) {
        if (p.option_id === 'other') return 'Lainnya (isi manual)';
        return this.problemOptions(it, p.kind).find(o => String(o.id) === String(p.option_id))?.label || '';
    },
    /* Cari keterangan: semua kata yang diketik harus ada (tidak peduli huruf besar / urutan). */
    searchOptions(it, kind, q) {
        const words = String(q || '').toLowerCase().split(/\s+/).filter(Boolean);
        return this.problemOptions(it, kind).filter(o => words.every(w => o.label.toLowerCase().includes(w)));
    },
    fixProblems(it) {
        it.problems.forEach(p => {
            if (p.option_id && p.option_id !== 'other' && !this.problemOptions(it, p.kind).some(o => String(o.id) === String(p.option_id))) p.option_id = '';
        });
    },
    addProblem(it, kind) { it.problems.push(this.newProblem(kind)); },
    /* Placeholder menit: tunjukkan sisa jatah supaya karu tahu maksimal yang bisa diisi */
    minutesHint(it, p) {
        const spare = this.spareMinutes(it);
        if (spare === null || spare < 0) return 'Menit *';
        const left = spare - this.usedMinutes(it) + (Number(p.minutes) || 0);
        return 'maks ' + Math.max(0, left);
    },
    totalMinutes(it, kind) { return it.problems.filter(p => p.kind === kind).reduce((a, p) => a + (+p.minutes || 0), 0); },
    summary(it) {
        const parts = [it.order_no ? 'PRO ' + it.order_no : 'PRO belum diisi'];
        if (it.ok_qty !== '' && it.ok_qty !== null) parts.push(`OK ${fmt(+it.ok_qty)}`);
        const dt = this.totalMinutes(it, 'dt'), su = this.totalMinutes(it, 'setup'), bk = this.totalMinutes(it, 'bongkar');
        if (dt) parts.push(`DT ${dt} mnt`);
        if (su) parts.push(`Set up ${su} mnt`);
        if (bk) parts.push(`Bongkar ${bk} mnt`);
        if (it.photos.length) parts.push(`${it.photos.length} foto`);
        return parts.join(' · ');
    },
    save() {
        // cek jatah menit dulu di perangkat (isian tidak direset); server tetap memeriksa ulang
        const over = this.f.items.findIndex(it => this.overMinutes(it) > 0 || this.shortMinutes(it) > 0);
        if (over >= 0) {
            const it = this.f.items[over];
            it.open = true;
            this.message = this.overMinutes(it)
                ? `PRO #${over + 1}: menit Set Up + Bongkar + Downtime melebihi selisih waktu kerja − cutting time. Kecilkan salah satunya.`
                : `PRO #${over + 1}: menit Set Up + Bongkar + Downtime kurang ${this.shortMinutes(it)} mnt dari selisih waktu kerja − cutting time. Lengkapi dulu.`;
            this.$nextTick(() => document.getElementById('item-' + over)?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
            return;
        }
        this.submit({
            form_date: this.f.form_date, shift: this.f.shift ? Number(this.f.shift) : null, area_id: this.clean(this.f.area_id),
            substitute_for_id: this.clean(this.f.substitute_for_id),
            operator_name: (this.f.operator_name || '').trim(),
            items: this.f.items.map(it => ({
                machine_type: it.machine_type || 'umum', machine_id: this.clean(it.machine_id), order_no: this.clean(it.order_no), dimension: this.clean(it.dimension),
                planned_start: this.clean(it.planned_start), planned_qty: this.clean(it.planned_qty),
                working_minutes: this.clean(it.working_minutes), cutting_minutes: this.clean(it.cutting_minutes),
                std_output: this.clean(it.std_output), ok_qty: this.clean(it.ok_qty),
                second_grade_qty: this.clean(it.second_grade_qty), reject_reason: this.hasReject(it) ? this.clean((it.reject_reason || '').trim()) : null,
                nc_qty: this.clean(it.nc_qty), nc_reason: this.hasNc(it) ? this.clean((it.nc_reason || '').trim()) : null,
                note: this.clean((it.note || '').trim()),
                problems: it.problems.map(p => ({ kind: p.kind, option_id: this.optVal(p.option_id),
                    other_text: p.option_id === 'other' ? this.clean(p.other_text) : null, minutes: this.clean(p.minutes),
                    ...(this.needsFollowUp(p) ? {
                        root_cause: this.clean((p.root_cause || '').trim()), corrective_action: this.clean((p.corrective_action || '').trim()),
                        pic: this.clean((p.pic || '').trim()), status: this.clean(p.status), attachments: (p.photos || []).filter(x => x.id).map(x => x.id),
                    } : {}) })),
                attachments: it.photos.filter(x => x.id).map(x => x.id),
            })),
        }).then(() => this.f.items.forEach((it, i) => { if (this.hasErr('items.' + i)) it.open = true; }));
    },
}));

Alpine.data('evaluationForm', (cfg) => ({
    ...karuFormBase(cfg),
    f: null,
    init() {
        const p = cfg.payload;
        this.f = this.withDraft({
            form_date: p?.form_date || cfg.defaults?.form_date || guessFormDate(cfg.today),
            shift: p?.shift ? String(p.shift) : '', // string: cocok dengan value <option> dropdown shift
            area_id: p?.area_id || cfg.defaults?.area_id || this.defaultArea(),
            substitute_for_id: p?.substitute_for_id || '',
            operator_name: p?.operator_name || '',
            checks: (p?.checks || []).map(c => ({ ...this.newCheck(), ...c, auto_time: false })),
        });
        this.f.checks = this.f.checks.map(c => this.upgradeCheck({ ...this.newCheck(), ...c }));
        this.lockFixedArea();
        this.refreshDraftTimes(this.f.checks, 'check_time');
        if (!this.f.checks.length) this.addCheck();
        this.watchDraft();
    },
    /* Jam cek baris baru terisi jam sekarang (WIB), bisa diubah bila pengecekan dilakukan lebih awal. */
    newCheck(prev = null) {
        return { id: null, check_time: wibTime(), auto_time: true, machine_id: prev?.machine_id || '', customer: prev?.customer || '', dimension: prev?.dimension || '',
            od_mm: '', d1: '', d2: '', d3: '', d4: '', thickness_mm: '', ib_height_mm: '', length_mm: '', p1: '', p2: '', p3: '',
            jig_ids: [], jig_sizes: {}, jig_other_on: false, jig_other: '', visual_option_id: '', visual_other: '',
            compliance_ids: [], compliance_other_on: false, compliance_other: '',
            actual_cutting: '', problem: '', photos: [], pipe_photos: [], pipe_photo_url: '', check_sheet: this.blankSheet() };
    },
    /*
     * Check sheet CS MTM (mesin EXSW): hasil ukur 1–5 + judge OK / NG per titik item 1–10 (wajib),
     * judge appearance 11–15 (opsional). Bentuknya sama dengan yang disimpan server.
     */
    blankSheet() {
        const cs = this.cfg.csMtm || { rows: [], appearance: [], samples: 1 };
        return {
            dimension: Object.fromEntries(cs.rows.map(r => [r.key, { values: Array(cs.samples).fill(''), judge: '' }])),
            appearance: Object.fromEntries(cs.appearance.map(a => [a.no, ''])),
        };
    },
    /* Isian check sheet dari server / draf digabung ke bentuk kosong (angka jadi teks berkoma). */
    mergeSheet(saved) {
        const sheet = this.blankSheet();
        if (!saved || typeof saved !== 'object') return sheet;
        Object.entries(sheet.dimension).forEach(([key, row]) => {
            const s = saved.dimension?.[key];
            if (!s) return;
            row.values = row.values.map((_, n) => { const v = s.values?.[n]; return v === null || v === undefined ? '' : String(v).replace('.', ','); });
        });
        (this.cfg.csMtm?.rows || []).forEach(r => this.autoJudge(r, sheet.dimension[r.key]));
        Object.keys(sheet.appearance).forEach(no => { const j = saved.appearance?.[no]; sheet.appearance[no] = ['OK', 'NG'].includes(j) ? j : ''; });
        return sheet;
    },
    /* Mesin EXSW → baris ini memakai check sheet CS MTM, bukan kolom D1–P3. */
    isCs(c) { return (this.cfg.machines || []).find(m => String(m.id) === String(c.machine_id))?.type === (this.cfg.csMtm?.type || 'exs'); },
    /*
     * Judge otomatis item 1–10: OK bila semua hasil ukur di dalam batas toleransi (min / max inklusif),
     * NG bila melebihi / kurang; kosong selama hasil ukur belum lengkap / bukan angka. Sama dengan CsMtmSheet::judge().
     */
    judgeOf(r, row) {
        const nums = row.values.map(v => String(v).trim().replace(',', '.'));
        if (nums.some(v => v === '' || !/^\d+(\.\d{1,2})?$/.test(v))) return '';
        const out = nums.map(Number).some(v => (r.min !== null && v < r.min - 1e-9) || (r.max !== null && v > r.max + 1e-9));
        return out ? 'NG' : 'OK';
    },
    autoJudge(r, row) { row.judge = this.judgeOf(r, row); },
    /* Batas toleransi untuk ditampilkan, mis. "26 – 27", "min 291", "maks 0,2". */
    limitText(r) {
        const f = v => String(v).replace('.', ',');
        if (r.min !== null && r.max !== null) return `${f(r.min)} – ${f(r.max)}`;
        return r.min !== null ? `min ${f(r.min)}` : `maks ${f(r.max)}`;
    },
    /* Judge diklik lagi → dikosongkan (appearance opsional). */
    setJudge(row, key, value) { row[key] = row[key] === value ? '' : value; },
    sheetProgress(c) {
        const rows = Object.values(c.check_sheet?.dimension || {});
        const total = rows.reduce((t, r) => t + r.values.length + 1, 0);
        const done = rows.reduce((t, r) => t + r.values.filter(v => String(v).trim() !== '').length + (r.judge ? 1 : 0), 0);
        return { done, total, ng: rows.filter(r => r.judge === 'NG').length + Object.values(c.check_sheet?.appearance || {}).filter(j => j === 'NG').length };
    },
    sheetErrCount(i) { return Object.keys(this.errors).filter(k => k.startsWith(`checks.${i}.check_sheet`) && this.err(k)).length; },
    /* Draf lama (jig satu pilihan, angka bertitik) disesuaikan ke bentuk baru */
    upgradeCheck(c) {
        if (c.jig_option_id && !c.jig_ids.length) {
            if (c.jig_option_id === 'other') c.jig_other_on = true; else c.jig_ids = [c.jig_option_id];
        }
        delete c.jig_option_id;
        if (!c.check_time) c.check_time = wibTime();
        if (!c.jig_sizes || Array.isArray(c.jig_sizes)) c.jig_sizes = {};
        c.check_sheet = this.mergeSheet(c.check_sheet);
        ['od_mm', 'd1', 'd2', 'd3', 'd4', 'thickness_mm', 'ib_height_mm', 'length_mm', 'p1', 'p2', 'p3'].forEach(k => {
            if (typeof c[k] === 'number') c[k] = String(c[k]).replace('.', ',');
            if (c[k] === null || c[k] === undefined) c[k] = '';
        });
        return c;
    },
    /* Jig: boleh centang lebih dari satu; JIG In / JIG Out perlu ukuran jig */
    hasJig(c, id) { return c.jig_ids.map(String).includes(String(id)); },
    jigNeedsSize(id) { return (this.cfg.jigSizeIds || []).map(String).includes(String(id)); },
    isNoJig(id) { return !!this.cfg.noJigId && String(id) === String(this.cfg.noJigId); },
    /* "Tanpa JIG" berdiri sendiri: mencentangnya melepas jig lain & Lainnya, mencentang jig lain melepas "Tanpa JIG". */
    toggleJig(c, id, on) {
        let rest = c.jig_ids.filter(x => String(x) !== String(id));
        if (on && this.isNoJig(id)) { rest = []; c.jig_other_on = false; c.jig_other = ''; }
        if (on && !this.isNoJig(id)) rest = rest.filter(x => !this.isNoJig(x));
        c.jig_ids = on ? [...rest, id] : rest;
        if (on && this.jigNeedsSize(id) && c.jig_sizes[id] === undefined) c.jig_sizes[id] = '';
    },
    /* "Pengecekan visual pipa" dicentang → muncul unggah foto / link gambar (wajib salah satu). */
    hasPipe(c) { return !!this.cfg.visualPipeId && c.compliance_ids.map(String).includes(String(this.cfg.visualPipeId)); },
    /* PRO dipilih dari schedule: mesin, customer, dimensi, start jam & qty planning terisi otomatis (masih bisa diubah). */
    applySchedule(c, r) {
        if (r.machine_id) c.machine_id = r.machine_id;
        if (r.customer) c.customer = r.customer;
        if (r.dimension) c.dimension = r.dimension;
        if (r.start) c.planned_start = r.start;
        if (r.fill_qty !== null && r.fill_qty !== undefined) c.planned_qty = r.fill_qty;
        c.schedule = { order_no: r.order_no, date: r.date, last: r.last };
    },
    /* Pengecekan baru otomatis membawa mesin, customer & dimensi dari pengecekan sebelumnya (bisa diganti). */
    addCheck() {
        const prev = this.f.checks[this.f.checks.length - 1];
        this.f.checks.push(this.newCheck(prev));
        const n = this.f.checks.length - 1;
        this.$nextTick(() => [document.getElementById('check-' + n), document.getElementById('check-row-' + n)].find(el => el?.offsetParent)
            ?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
    },
    toggleCompliance(c, id, on) {
        const rest = c.compliance_ids.filter(x => String(x) !== String(id));
        c.compliance_ids = on ? [...rest, id] : rest;
    },
    removeCheck(i) { if (confirm('Hapus baris pengecekan #' + (i + 1) + '?')) this.f.checks.splice(i, 1); },
    /* Area dipilih → hanya mesin di area itu; "Semua area" → semua mesin */
    machinesFor() { return this.cfg.machines.filter(m => this.machineInArea(m)); },
    /* Area terkunci begitu ada baris yang sudah memilih mesin (mesin harus dari area itu) */
    areaLocked() { return !!this.f.area_id && this.f.checks.some(c => c.machine_id); },
    /* Mesin dipilih saat area masih "Semua area" → area otomatis mengikuti area mesin tsb. (dipanggil x-effect) */
    syncArea() {
        if (this.f.area_id) return;
        const m = this.f.checks.map(c => this.cfg.machines.find(x => String(x.id) === String(c.machine_id))).find(x => x?.area_id);
        if (m) this.f.area_id = String(m.area_id);
    },
    /* Ganti area: mesin di semua baris dikosongkan dulu supaya bisa memilih mesin dari area baru */
    unlockArea() {
        if (!confirm('Ganti area? Mesin di semua baris pengecekan akan dikosongkan dan perlu dipilih lagi.')) return;
        this.f.checks.forEach(c => { c.machine_id = ''; });
        this.f.area_id = '';
    },
    optLabel(group, id) { return this.opts(group).find(o => String(o.id) === String(id))?.label || (id === 'other' ? 'Lainnya' : ''); },
    summary(c) {
        const parts = [c.check_time, this.machineCode(c.machine_id) || 'Mesin belum dipilih'];
        const v = this.optLabel('visual', c.visual_option_id);
        if (v) parts.push('Visual ' + v);
        if (c.photos.length) parts.push(`${c.photos.length} foto`);
        if (this.isCs(c)) { const p = this.sheetProgress(c); parts.push(p.ng ? `CS MTM ${p.ng} NG` : `CS MTM ${p.done}/${p.total}`); }
        return parts.filter(Boolean).join(' · ');
    },
    /*
     * Cek isian di HP dulu (sama dengan aturan server) supaya karu langsung tahu yang kurang tanpa menunggu server.
     * Server tetap memeriksa ulang semuanya.
     */
    clientErrors() {
        const e = {}, f = this.f;
        const put = (k, msg) => { if (msg && !e[k]) e[k] = [msg]; };
        const blank = (v) => String(v ?? '').trim() === '';
        if (!f.shift) put('shift', 'Pilih shift.');
        if (!(f.operator_name || '').trim()) put('operator_name', 'Nama operator wajib diisi.');
        f.checks.forEach((c, i) => {
            const k = (field) => `checks.${i}.${field}`;
            if (blank(c.check_time)) put(k('check_time'), 'Jam cek wajib diisi.');
            if (!c.machine_id) put(k('machine_id'), 'Mesin wajib dipilih.');
            if (blank(c.customer)) put(k('customer'), 'Customer wajib diisi.');
            if (blank(c.dimension)) put(k('dimension'), 'Size / dimensi wajib diisi.');
            if (this.isCs(c)) {
                // CS MTM: hasil ukur item 1–10 wajib angka desimal (boleh 0); judge otomatis dari batas toleransi
                (this.cfg.csMtm?.rows || []).forEach(r => {
                    const row = c.check_sheet.dimension[r.key], label = [r.no, r.item, r.point].filter(Boolean).join(' ');
                    row.values.forEach((v, n) => put(k(`check_sheet.dimension.${r.key}.values.${n}`), this.decimalError(v, row.values.length > 1 ? `${label} no. ${n + 1}` : label, { positive: false })));
                });
            } else {
                [['d1', 'D1'], ['d2', 'D2'], ['d3', 'D3'], ['d4', 'D4'], ['thickness_mm', 'Tebal']].forEach(([key, label]) => put(k(key), this.decimalError(c[key], label)));
                put(k('ib_height_mm'), this.decimalError(c.ib_height_mm, 'Tinggi IB', { allowMinus: true, positive: false }));
                // P1 wajib, kecuali data lama yang masih memakai satu kolom panjang; P2 & P3 opsional
                put(k('p1'), this.decimalError(c.p1, 'P1', { required: blank(c.length_mm) }));
                put(k('p2'), this.decimalError(c.p2, 'P2', { required: false }));
                put(k('p3'), this.decimalError(c.p3, 'P3', { required: false }));
            }
            // mesin EXSW: jig, visual, kepatuhan, actual cutting, problem & foto tidak dipakai
            if (this.isCs(c)) return;
            if (!c.jig_ids.length && !(c.jig_other_on && !blank(c.jig_other))) {
                put(k('jig_option_ids'), c.jig_other_on ? 'Tulis jig lainnya.' : 'Jig wajib dicentang minimal satu (atau isi Lainnya).');
            }
            c.jig_ids.filter(id => this.jigNeedsSize(id)).forEach(id => { if (blank(c.jig_sizes[id])) put(k(`jig_sizes.${id}`), 'Ukuran jig wajib diisi.'); });
            if (!c.visual_option_id || (c.visual_option_id === 'other' && blank(c.visual_other))) {
                put(k('visual_option_id'), c.visual_option_id === 'other' ? 'Tulis visual lainnya.' : 'Visual wajib dicentang (atau isi Lainnya).');
            }
            put(k('actual_cutting'), blank(c.actual_cutting) ? 'Actual cutting wajib diisi.' : (/^\d+$/.test(String(c.actual_cutting)) ? null : 'Actual cutting harus angka bulat, tidak boleh negatif.'));
            if (!c.compliance_ids.length && !(c.compliance_other_on && !blank(c.compliance_other))) {
                put(k('compliance_option_ids'), c.compliance_other_on ? 'Tulis kontrol kepatuhan lainnya.' : 'Kontrol kepatuhan wajib dicentang minimal satu.');
            }
            // Pengecekan visual pipa wajib dicentang & wajib foto langsung (link gambar tidak lagi cukup)
            if (this.cfg.visualPipeId && !this.hasPipe(c)) put(k('compliance_option_ids'), 'Pengecekan visual pipa wajib dicentang.');
            else if (this.hasPipe(c) && !c.pipe_photos.some(p => p.id)) put(k('pipe_attachments'), 'Foto visual pipa wajib diambil langsung dengan kamera.');
            if (blank(c.problem)) put(k('problem'), 'Problem / keterangan wajib diisi.');
        });
        return e;
    },
    save() {
        const n = (v) => this.clean(v);
        const dec = (v) => { const s = String(v ?? '').trim().replace(',', '.'); return s === '' || s === '-' ? null : s; };
        if (this.uploading) { this.message = 'Tunggu, foto masih diunggah…'; return; }
        const errors = this.clientErrors();
        if (Object.keys(errors).length) { this.showErrors(errors); return; }
        this.submit({
            form_date: this.f.form_date, shift: this.f.shift ? Number(this.f.shift) : null, area_id: n(this.f.area_id),
            substitute_for_id: n(this.f.substitute_for_id),
            operator_name: (this.f.operator_name || '').trim(),
            checks: this.f.checks.map(c => ({
                id: c.id || null, check_time: n(c.check_time), machine_id: n(c.machine_id), customer: n(c.customer), dimension: n(c.dimension),
                // planning lama (sekarang di Form Rekapan) hanya dikirim ulang bila ada, supaya tidak hilang saat diedit
                planned_start: n(c.planned_start), planned_qty: n(c.planned_qty),
                od_mm: dec(c.od_mm), d1: dec(c.d1), d2: dec(c.d2), d3: dec(c.d3), d4: dec(c.d4), thickness_mm: dec(c.thickness_mm),
                ib_height_mm: dec(c.ib_height_mm), length_mm: dec(c.length_mm), p1: dec(c.p1), p2: dec(c.p2), p3: dec(c.p3),
                check_sheet: this.isCs(c) ? {
                    dimension: Object.fromEntries(Object.entries(c.check_sheet.dimension).map(([key, r]) => [key, { values: r.values.map(dec), judge: r.judge || null }])),
                    appearance: Object.fromEntries(Object.entries(c.check_sheet.appearance).map(([no, j]) => [no, j || null])),
                } : null,
                jig_option_ids: c.jig_ids.map(Number),
                jig_sizes: Object.fromEntries(c.jig_ids.filter(id => this.jigNeedsSize(id)).map(id => [id, (c.jig_sizes[id] || '').trim()])),
                jig_other: c.jig_other_on ? n((c.jig_other || '').trim()) : null,
                visual_option_id: this.optVal(c.visual_option_id), visual_other: c.visual_option_id === 'other' ? n(c.visual_other) : null,
                compliance_option_ids: c.compliance_ids.map(Number), compliance_other: c.compliance_other_on ? n(c.compliance_other) : null,
                actual_cutting: n(c.actual_cutting), problem: n(c.problem),
                attachments: c.photos.filter(x => x.id).map(x => x.id),
                pipe_attachments: this.hasPipe(c) ? c.pipe_photos.filter(x => x.id).map(x => x.id) : [],
                pipe_photo_url: this.hasPipe(c) ? n((c.pipe_photo_url || '').trim()) : null,
                // mesin EXSW: kolom di luar check sheet tidak dipakai
                ...(this.isCs(c) ? { jig_option_ids: [], jig_sizes: {}, jig_other: null, visual_option_id: null, visual_other: null, compliance_option_ids: [], compliance_other: null,
                    actual_cutting: null, problem: null, attachments: [], pipe_attachments: [], pipe_photo_url: null } : {}),
            })),
        });
    },
}));

/* Jam sekarang (WIB) dalam format HH:MM: default jam cek Form Daily Supervisor & Packing / Repair dan start jam planning Form Rekapan */
const wibTime = () => {
    try {
        return new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(new Date());
    } catch (e) {
        const d = new Date();
        return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
    }
};

/* Form Daily Supervisory Control Packing / Repair (PDR/PP/14) */
Alpine.data('packingForm', (cfg) => ({
    ...karuFormBase(cfg),
    f: null,
    init() {
        const p = cfg.payload;
        this.f = this.withDraft({
            form_date: p?.form_date || cfg.defaults?.form_date || guessFormDate(cfg.today),
            shift: p?.shift ? String(p.shift) : '', // string: cocok dengan value <option> dropdown shift
            packing_area: p?.packing_area || cfg.defaults?.packing_area || '',
            substitute_for_id: p?.substitute_for_id || '',
            batch: p?.batch || '',
            checks: (p?.checks || []).map(c => ({ ...this.newCheck(), ...c, auto_time: false })),
        });
        this.f.checks = this.f.checks.map(c => ({ ...this.newCheck(), ...c, manpower: c.manpower?.length ? c.manpower : [''] }));
        this.refreshDraftTimes(this.f.checks, 'check_time');
        if (!this.f.checks.length) this.addCheck();
        this.watchDraft();
    },
    isRepair() { return this.cfg.kind === 'repair'; },
    /* PRO dipilih dari schedule (semua PRO, termasuk yang sudah selesai): No. PRO, customer & size terisi otomatis.
       OD & tebal tidak ikut: itu hasil ukur aktual saat pengecekan, wajib diisi sendiri. */
    applySchedule(c, r) {
        c.order_no = r.order_no || '';
        if (r.customer) c.customer = r.customer;
        if (r.dimension) c.dimension = r.dimension;
        c.schedule = { order_no: r.order_no, date: r.date, status: r.status };
    },
    /* Pengecekan baru: jam = jam sekarang (WIB); MP, PRO, NCR, customer, size, packaging, defect, alat bantu & departemen ikut dari pengecekan sebelumnya. */
    newCheck(prev = null) {
        return { id: null, check_time: wibTime(), auto_time: true, manpower: prev?.manpower?.length ? [...prev.manpower] : [''], order_no: prev?.order_no || '',
            ncr_no: prev?.ncr_no || '', customer: prev?.customer || '', dimension: prev?.dimension || '',
            od_mm: '', thickness_mm: '', ib_height_mm: '', l1: '', l2: '', l3: '', output_qty: '',
            packaging_option_id: prev?.packaging_option_id || '', packaging_other: prev?.packaging_other || '', packaging_ok: null,
            packing_type_ids: prev?.packing_type_ids ? [...prev.packing_type_ids] : [],
            defect: prev?.defect || '', defect_other: prev?.defect_other || '',
            tool_ids: prev?.tool_ids ? [...prev.tool_ids] : [], tool_other_on: !!prev?.tool_other_on, tool_other: prev?.tool_other || '',
            department_ids: prev?.department_ids ? [...prev.department_ids] : [],
            department_other_on: !!prev?.department_other_on, department_other: prev?.department_other || '',
            ik_ok: null, ps_ok: null, compliance_ids: [], compliance_other_on: false, compliance_other: '',
            problem: '', photos: [], pipe_photos: [], pipe_photo_url: '' };
    },
    addCheck() {
        const prev = this.f.checks[this.f.checks.length - 1];
        this.f.checks.push(this.newCheck(prev));
        const n = this.f.checks.length - 1;
        this.$nextTick(() => document.getElementById('check-' + n)?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    },
    removeCheck(i) { if (confirm('Hapus pengecekan #' + (i + 1) + '?')) this.f.checks.splice(i, 1); },
    togglePackingType(c, id, on) {
        const rest = c.packing_type_ids.filter(x => String(x) !== String(id));
        c.packing_type_ids = on ? [...rest, id] : rest;
    },
    toggleTool(c, id, on) {
        const rest = c.tool_ids.filter(x => String(x) !== String(id));
        c.tool_ids = on ? [...rest, id] : rest;
    },
    /* Pilihan jenis problem / defect: daftar + "Lain-lain" (diikuti isian teks). */
    defectLabels() { return [...this.optLabels('repair_type'), this.cfg.otherLabel]; },
    isOtherDefect(c) { return String(c.defect || '').trim().toLowerCase() === String(this.cfg.otherLabel).toLowerCase(); },
    toggleDepartment(c, id, on) {
        const rest = c.department_ids.filter(x => String(x) !== String(id));
        c.department_ids = on ? [...rest, id] : rest;
    },
    toggleCompliance(c, id, on) {
        const rest = c.compliance_ids.filter(x => String(x) !== String(id));
        c.compliance_ids = on ? [...rest, id] : rest;
    },
    hasPipe(c) { return !!this.cfg.visualPipeId && c.compliance_ids.map(String).includes(String(this.cfg.visualPipeId)); },
    summary(c) {
        const mp = c.manpower.map(m => (m || '').trim()).filter(Boolean);
        const ref = this.isRepair() ? (c.ncr_no ? 'NCR ' + c.ncr_no : (c.order_no ? 'PRO ' + c.order_no : 'NCR belum diisi')) : (c.order_no ? 'PRO ' + c.order_no : 'PRO belum diisi');
        return [c.check_time, ref, mp.join(', ')].filter(Boolean).join(' · ');
    },
    /*
     * Cek isian di HP dulu (sama dengan aturan server) supaya karu langsung tahu yang kurang, tanpa menunggu server.
     * Server tetap memeriksa ulang semuanya.
     */
    clientErrors() {
        const e = {}, repair = this.isRepair(), f = this.f;
        const put = (k, msg) => { if (msg && !e[k]) e[k] = [msg]; };
        const blank = (v) => String(v ?? '').trim() === '';
        if (!f.shift) put('shift', 'Pilih shift.');
        if (!(f.batch || '').trim()) put('batch', 'Batch wajib diisi.');
        else if (!/^[A-Za-z0-9\/.\-\s]+$/.test(f.batch.trim())) put('batch', 'Batch hanya boleh berisi huruf, angka, spasi, titik, garis miring (/) dan tanda minus (-).');
        if (!f.packing_area) put('packing_area', `Pilih area ${repair ? 'repair' : 'packing'} (Eksisting / Ekspansi).`);
        f.checks.forEach((c, i) => {
            const k = (field) => `checks.${i}.${field}`;
            if (blank(c.check_time)) put(k('check_time'), 'Jam cek wajib diisi.');
            if (!c.manpower.some(m => !blank(m))) put(k('manpower'), 'Nama MP wajib diisi.');
            put(k('order_no'), blank(c.order_no) ? (repair ? null : 'No. PRO wajib diisi.') : (/^\d+$/.test(String(c.order_no).trim()) ? null : 'No. PRO hanya boleh berisi angka.'));
            if (repair && blank(c.ncr_no)) put(k('ncr_no'), 'No. NCR wajib diisi.');
            if (repair && !blank(c.ncr_no) && !/^[A-Za-z0-9\/.\-]+$/.test(String(c.ncr_no).trim())) put(k('ncr_no'), 'No. NCR hanya boleh berisi huruf, angka, dan tanda - / .');
            if (blank(c.customer)) put(k('customer'), 'Customer wajib diisi.');
            if (blank(c.dimension)) put(k('dimension'), 'Size wajib diisi.');
            [['od_mm', 'OD'], ['thickness_mm', 'Tebal'], ['l1', 'Ln1'], ['l2', 'Ln2'], ['l3', 'Ln3']].forEach(([key, label]) => put(k(key), this.decimalError(c[key], label)));
            if (!repair) put(k('ib_height_mm'), this.decimalError(c.ib_height_mm, 'Tinggi IB', { required: false, allowMinus: true, positive: false }));
            put(k('output_qty'), blank(c.output_qty) ? `${repair ? 'Hasil repair' : 'Hasil pack'} wajib diisi.` : (/^\d+$/.test(String(c.output_qty)) ? null : 'Hasil harus angka bulat, tidak boleh negatif.'));
            if (repair) {
                if (blank(c.defect)) put(k('defect'), 'Pilih jenis problem / defect.');
                else if (this.isOtherDefect(c) && blank(c.defect_other)) put(k('defect'), 'Jenis problem Lain-lain: tulis jenis problemnya.');
                if (!c.tool_ids.length && !(c.tool_other_on && !blank(c.tool_other))) {
                    put(k('tool_ids'), c.tool_other_on ? 'Tulis alat bantu lain-lain.' : 'Alat bantu / bahan repair wajib dicentang minimal satu (atau isi Lain-lain).');
                }
                if (!c.department_ids.length && !(c.department_other_on && !blank(c.department_other))) {
                    put(k('department_ids'), c.department_other_on ? 'Tulis requesting departemen lainnya.' : 'Requesting departemen wajib dicentang minimal satu (atau isi Lainnya).');
                }
            } else {
                if (!c.packaging_option_id || (c.packaging_option_id === 'other' && blank(c.packaging_other))) {
                    put(k('packaging_option_id'), c.packaging_option_id === 'other' ? 'Tulis jenis packaging lain-lain.' : 'Jenis packaging wajib dipilih (atau isi Lain-lain).');
                }
                if (c.packaging_ok !== true && c.packaging_ok !== false) put(k('packaging_ok'), 'Pilih kondisi packaging OK / NG.');
                if (!c.packing_type_ids.length) put(k('packing_type_ids'), 'Jenis packing wajib dicentang minimal satu.');
            }
            if (!repair) ['ik_ok', 'ps_ok'].forEach(key => { if (c[key] !== true && c[key] !== false) put(k(key), 'Pilih Sesuai / Tidak sesuai.'); });
            if (!c.compliance_ids.length && !(c.compliance_other_on && !blank(c.compliance_other))) {
                put(k('compliance_option_ids'), c.compliance_other_on ? 'Tulis kontrol kepatuhan lainnya.' : 'Kontrol kepatuhan wajib dicentang minimal satu.');
            }
            // Pengecekan visual pipa wajib dicentang & wajib foto langsung (link gambar tidak lagi cukup)
            if (this.cfg.visualPipeId && !this.hasPipe(c)) put(k('compliance_option_ids'), 'Pengecekan visual pipa wajib dicentang.');
            else if (this.hasPipe(c) && !c.pipe_photos.some(p => p.id)) put(k('pipe_attachments'), 'Foto visual pipa wajib diambil langsung dengan kamera.');
            if (blank(c.problem)) put(k('problem'), 'Keterangan / problem wajib diisi.');
        });
        return e;
    },
    save() {
        const n = (v) => this.clean(v);
        const dec = (v) => { const s = String(v ?? '').trim().replace(',', '.'); return s === '' || s === '-' ? null : s; };
        const repair = this.isRepair();
        if (this.uploading) { this.message = 'Tunggu, foto masih diunggah…'; return; }
        const errors = this.clientErrors();
        if (Object.keys(errors).length) { this.showErrors(errors); return; }
        this.submit({
            form_date: this.f.form_date, shift: this.f.shift ? Number(this.f.shift) : null, packing_area: n(this.f.packing_area),
            substitute_for_id: n(this.f.substitute_for_id),
            batch: (this.f.batch || '').trim(),
            checks: this.f.checks.map(c => ({
                id: c.id || null, check_time: n(c.check_time),
                manpower: c.manpower.map(m => (m || '').trim()).filter(Boolean),
                order_no: n((c.order_no || '').trim()), ncr_no: repair ? n((c.ncr_no || '').trim()) : null,
                customer: n(c.customer), dimension: n(c.dimension),
                od_mm: dec(c.od_mm), thickness_mm: dec(c.thickness_mm), ib_height_mm: repair ? null : dec(c.ib_height_mm),
                l1: dec(c.l1), l2: dec(c.l2), l3: dec(c.l3), output_qty: n(c.output_qty),
                packaging_option_id: repair ? null : this.optVal(c.packaging_option_id),
                packaging_other: !repair && c.packaging_option_id === 'other' ? n((c.packaging_other || '').trim()) : null,
                packaging_ok: repair ? null : c.packaging_ok,
                packing_type_ids: repair ? [] : c.packing_type_ids.map(Number),
                defect: repair ? n((c.defect || '').trim()) : null,
                defect_other: repair && this.isOtherDefect(c) ? n((c.defect_other || '').trim()) : null,
                tool_ids: repair ? c.tool_ids.map(Number) : [],
                tool_other: repair && c.tool_other_on ? n((c.tool_other || '').trim()) : null,
                department_ids: repair ? c.department_ids.map(Number) : [],
                department_other: repair && c.department_other_on ? n((c.department_other || '').trim()) : null,
                ik_ok: repair ? null : c.ik_ok, ps_ok: repair ? null : c.ps_ok,
                compliance_option_ids: c.compliance_ids.map(Number), compliance_other: c.compliance_other_on ? n(c.compliance_other) : null,
                problem: n(c.problem),
                attachments: c.photos.filter(x => x.id).map(x => x.id),
                pipe_attachments: this.hasPipe(c) ? c.pipe_photos.filter(x => x.id).map(x => x.id) : [],
                pipe_photo_url: this.hasPipe(c) ? n((c.pipe_photo_url || '').trim()) : null,
            })),
        });
    },
}));

/* Laporan Hasil Sortir / Rework / Repair (QCC/QM/29): kepala laporan + baris pipa (customer, ukuran, OK / NG). */
Alpine.data('repairReportForm', (cfg) => ({
    ...karuFormBase(cfg),
    f: null,
    init() {
        const p = cfg.payload;
        this.f = this.withDraft({
            form_date: p?.form_date || cfg.defaults?.form_date || guessFormDate(cfg.today),
            shift: p?.shift ? String(p.shift) : '', // string: cocok dengan value <option> dropdown shift
            substitute_for_id: p?.substitute_for_id || '',
            machine_id: this.defaultProcessMachine(p?.machine_id),
            operator_name: p?.operator_name || '',
            photos: p?.photos || [],
            ncrs: (p?.ncrs || []).map(n => ({ ...this.newNcr(), ...n })),
            job_type: p?.job_type || [], job_type_other: p?.job_type_other || '',
            source: p?.source || '', source_other: p?.source_other || '',
            items: (p?.items || []).map(it => ({ ...this.newItem(), ...it })),
        });
        this.f.items = (this.f.items || []).map(it => ({ ...this.newItem(), ...it }));
        if (!this.f.items.length) this.f.items.push(this.newItem());
        // jenis pekerjaan boleh lebih dari satu (draf lama menyimpan satu kunci saja)
        this.f.job_type = [].concat(this.f.job_type || []).filter(Boolean);
        // draf lama: satu NCR di kepala laporan
        if (!Array.isArray(this.f.ncrs)) this.f.ncrs = [];
        if (!this.f.ncrs.length) this.f.ncrs.push({ ...this.newNcr(), ncr_no: this.f.ncr_no || '', start_time: this.f.start_time || '', end_time: this.f.end_time || '', description: this.f.description || '' });
        ['ncr_no', 'start_time', 'end_time', 'description', 'report_photos'].forEach(k => delete this.f[k]);
        this.f.machine_id ||= this.defaultProcessMachine(p?.machine_id); // draf lama belum punya mesin
        this.watchDraft();
    },
    newNcr() { return { ncr_no: '', start_time: '', end_time: '', description: '' }; },
    /* NCR baru: jam mulai = jam selesai NCR sebelumnya (biasanya berurutan, bisa diganti) */
    addNcr() {
        const prev = this.f.ncrs[this.f.ncrs.length - 1];
        this.f.ncrs.push({ ...this.newNcr(), start_time: prev?.end_time || '' });
        const k = this.f.ncrs.length - 1;
        this.$nextTick(() => document.getElementById('ncr-' + k)?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
    },
    removeNcr(k) { if (confirm('Hapus NCR #' + (k + 1) + '?')) this.f.ncrs.splice(k, 1); },
    /* Baris baru membawa customer, order (dari schedule), kode material & ukuran dari baris sebelumnya (biasanya batch lain dari pipa yang sama). */
    newItem(prev = null) {
        return { customer: prev?.customer || '', order_no: prev?.order_no || '', material_code: prev?.material_code || '',
            batch_no: '', dia: prev?.dia || '', thickness_mm: prev?.thickness_mm || '', length_mm: prev?.length_mm || '',
            ok_qty: '', ng_qty: '', note: '' };
    },
    addItem() {
        this.f.items.push(this.newItem(this.f.items[this.f.items.length - 1]));
        const n = this.f.items.length - 1;
        this.$nextTick(() => document.getElementById('item-' + n)?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    },
    removeItem(i) { if (confirm('Hapus baris #' + (i + 1) + '?')) this.f.items.splice(i, 1); },
    /* PRO dipilih dari schedule (semua PRO, termasuk yang sudah selesai): customer, kode material & panjang terisi otomatis.
       Dia & tebal tidak ikut: itu hasil ukur aktual, wajib diisi sendiri. */
    applySchedule(it, r) {
        it.order_no = r.order_no || ''; // schedule tanpa No. PRO: isian lain terisi, PRO diketik manual
        if (r.customer) it.customer = r.customer;
        if (r.material_code) it.material_code = r.material_code;
        if (r.length_mm !== null) it.length_mm = this.commaNum(r.length_mm);
        it.schedule = { order_no: r.order_no, date: r.date, status: r.status };
    },
    summary(it) { return [it.customer, it.order_no && 'Order ' + it.order_no, it.batch_no && 'Batch ' + it.batch_no].filter(Boolean).join(' · ') || 'Baris baru'; },
    totalOk() { return this.f.items.reduce((s, it) => s + (Number(it.ok_qty) || 0), 0); },
    totalNg() { return this.f.items.reduce((s, it) => s + (Number(it.ng_qty) || 0), 0); },
    /* Cek isian di HP dulu (sama dengan aturan server); server tetap memeriksa ulang. */
    clientErrors() {
        const e = {}, f = this.f;
        const put = (k, msg) => { if (msg && !e[k]) e[k] = [msg]; };
        const blank = (v) => String(v ?? '').trim() === '';
        const whole = (v) => /^\d+$/.test(String(v ?? '').trim());
        if (!f.shift) put('shift', 'Pilih shift.');
        if (!f.machine_id) put('machine_id', 'Pilih mesin.');
        if (blank(f.operator_name)) put('operator_name', 'Nama operator wajib diisi.');
        f.ncrs.forEach((n, k) => {
            if (blank(n.start_time)) put(`ncrs.${k}.start_time`, 'Jam mulai wajib diisi.');
            if (blank(n.end_time)) put(`ncrs.${k}.end_time`, 'Jam selesai wajib diisi.');
            else if (n.end_time === n.start_time) put(`ncrs.${k}.end_time`, 'Jam selesai tidak boleh sama dengan jam mulai.');
            if (!blank(n.ncr_no) && !/^[A-Za-z0-9\/.\-\s]+$/.test(n.ncr_no.trim())) put(`ncrs.${k}.ncr_no`, 'No. NCR hanya boleh berisi huruf, angka, spasi, dan tanda - / .');
        });
        if (!f.job_type.length) put('job_type', 'Pilih jenis pekerjaan.');
        else if (f.job_type.includes('lain') && blank(f.job_type_other)) put('job_type_other', 'Tulis jenis pekerjaan lain-lain.');
        if (!f.source) put('source', 'Pilih asal barang (Dari).');
        else if (f.source === 'lain' && blank(f.source_other)) put('source_other', 'Tulis asal barang lainnya.');
        f.items.forEach((it, i) => {
            const k = (field) => `items.${i}.${field}`;
            if (blank(it.customer)) put(k('customer'), 'Customer wajib diisi.');
            if (blank(it.batch_no)) put(k('batch_no'), 'No. batch wajib diisi.');
            [['dia', 'Dia'], ['thickness_mm', 'Tebal'], ['length_mm', 'Panjang']].forEach(([key, label]) => put(k(key), this.decimalError(it[key], label)));
            put(k('ok_qty'), blank(it.ok_qty) ? 'Jumlah OK wajib diisi.' : (whole(it.ok_qty) ? null : 'Jumlah OK harus angka bulat, tidak boleh negatif.'));
            if (!blank(it.ng_qty) && !whole(it.ng_qty)) put(k('ng_qty'), 'Jumlah NG harus angka bulat, tidak boleh negatif.');
            if (Number(it.ng_qty) > 0 && blank(it.note)) put(k('note'), 'Keterangan wajib diisi karena ada NG.');
        });
        return e;
    },
    save() {
        const n = (v) => { const s = String(v ?? '').trim(); return s === '' ? null : s; };
        const dec = (v) => { const s = String(v ?? '').trim().replace(',', '.'); return s === '' ? null : s; };
        const errors = this.clientErrors();
        if (Object.keys(errors).length) { this.showErrors(errors); return; }
        const f = this.f;
        this.submit({
            form_date: f.form_date, shift: f.shift ? Number(f.shift) : null,
            substitute_for_id: this.clean(f.substitute_for_id), operator_name: n(f.operator_name), machine_id: this.clean(f.machine_id),
            attachments: (f.photos || []).filter(p => p.id).map(p => p.id),
            ncrs: f.ncrs.map(x => ({ ncr_no: n(x.ncr_no), start_time: n(x.start_time), end_time: n(x.end_time), description: n(x.description) })),
            job_type: [...f.job_type], job_type_other: f.job_type.includes('lain') ? n(f.job_type_other) : null,
            source: n(f.source), source_other: f.source === 'lain' ? n(f.source_other) : null,
            items: f.items.map(it => ({
                customer: n(it.customer), order_no: n(it.order_no), material_code: n(it.material_code), batch_no: n(it.batch_no),
                dia: dec(it.dia), thickness_mm: dec(it.thickness_mm), length_mm: dec(it.length_mm),
                ok_qty: n(it.ok_qty), ng_qty: n(it.ng_qty), note: n(it.note),
            })),
        });
    },
}));

/*
 * Gambar SVG susunan pipa 1 shaft (form & detail Verifikasi Packing): row 1 di atas, row ganjil kuning & row genap biru.
 * Column ganjil ≠ genap digambar rapat selang-seling (row yang lebih sedikit bergeser setengah pipa). Pipa diisi berurutan
 * dari row 1 sebanyak filled; sisanya lingkaran kosong.
 */
const PIPE_ODD = '#eab308', PIPE_EVEN = '#2563eb';
function pipeSvg(rows, odd, even, filled, d = 16) {
    const widest = Math.max(odd, even);
    if (!rows || !widest) return '';
    if (rows * widest > 4000) return '<div class="text-[12.5px]" style="color:var(--muted)">Susunan terlalu besar untuk digambar (lebih dari 4.000 pipa per shaft).</div>';
    const r = d * 0.44, tight = odd !== even, dy = tight ? d * 0.87 : d, pad = 2, labelW = 24;
    const width = labelW + widest * d + pad * 2, height = (rows - 1) * dy + d + pad * 2;
    let out = '', n = 0;
    for (let row = 1; row <= rows; row++) {
        const isOdd = row % 2 === 1, count = isOdd ? odd : even;
        const x0 = labelW + pad + (widest - count) * d / 2 + d / 2, y = pad + (row - 1) * dy + d / 2;
        if (row === 1 || row % 5 === 0 || row === rows) out += `<text x="${labelW - 4}" y="${y + 3.5}" text-anchor="end" font-size="10" fill="currentColor" opacity=".55">${row}</text>`;
        for (let c = 0; c < count; c++) {
            const x = x0 + c * d;
            out += ++n <= filled
                ? `<circle cx="${x}" cy="${y}" r="${r}" fill="${isOdd ? PIPE_ODD : PIPE_EVEN}"/>`
                : `<circle cx="${x}" cy="${y}" r="${r - 0.75}" fill="none" stroke="currentColor" stroke-opacity=".35" stroke-width="1.5"/>`;
        }
    }
    return `<svg viewBox="0 0 ${width} ${height}" width="${width}" style="max-width:100%;height:auto;display:block" role="img" aria-label="Susunan pipa ${rows} row, ${filled} pcs">${out}</svg>`;
}
window.pipeSvg = pipeSvg;

/* Form Verifikasi Quantity Hasil Packing (PRD/PP/27): satu baris = satu box. Qty = shaft A–E + unset + pinggir. */
Alpine.data('packingVerificationForm', (cfg) => ({
    ...karuFormBase(cfg),
    f: null,
    shaftKeys: ['shaft_a', 'shaft_b', 'shaft_c', 'shaft_d', 'shaft_e'],
    init() {
        const p = cfg.payload;
        this.f = this.withDraft({
            form_date: p?.form_date || cfg.defaults?.form_date || guessFormDate(cfg.today),
            shift: p?.shift ? String(p.shift) : '',
            machine_id: this.defaultProcessMachine(p?.machine_id),
            substitute_for_id: p?.substitute_for_id || '',
            items: (p?.items || []).map(it => ({ ...this.newItem(), ...it, shaft_count: 0 })),
        });
        this.f.items = (this.f.items || []).map(it => this.syncPattern({ ...this.newItem(), ...it, photos: it.photos || [] }));
        if (!this.f.items.length) this.f.items.push(this.syncPattern(this.newItem()));
        this.f.machine_id ||= this.defaultProcessMachine(p?.machine_id); // draf lama belum punya mesin
        this.watchDraft();
    },
    /* Box baru membawa customer, PRO, ukuran, susunan, operator & checker dari box sebelumnya (biasanya produk yang sama). */
    newItem(prev = null) {
        const keep = (k) => prev?.[k] ?? '';
        return {
            customer: keep('customer'), order_no: keep('order_no'), material_code: keep('material_code'),
            dia: keep('dia'), thickness_mm: keep('thickness_mm'), length_mm: keep('length_mm'),
            rows: keep('rows'), columns: keep('columns'), shaft_count: 0,
            pattern: prev?.pattern || '', col_odd: keep('col_odd'), col_even: keep('col_even'), view_shaft: 0,
            shaft_a: '', shaft_b: '', shaft_c: '', shaft_d: '', shaft_e: '', unset_qty: '', edge_qty: '',
            box_no: '', operator: keep('operator'), checker: keep('checker'), photos: [],
        };
    },
    addItem() {
        if (this.f.items.length >= this.cfg.maxItems) return;
        this.f.items.push(this.syncPattern(this.newItem(this.f.items[this.f.items.length - 1])));
        const n = this.f.items.length - 1;
        this.$nextTick(() => document.getElementById('item-' + n)?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    },
    removeItem(i) { if (confirm('Hapus box #' + (i + 1) + '?')) this.f.items.splice(i, 1); },
    /* PRO dari schedule (termasuk yang sudah selesai): customer, kode material & ukuran terisi otomatis. */
    applySchedule(it, r) {
        it.order_no = r.order_no || '';
        if (r.customer) it.customer = r.customer;
        it.material_code = r.material_code || '';
        if (r.diameter_mm) it.dia = this.commaNum(r.diameter_mm);
        if (r.thickness_mm !== null && r.thickness_mm !== undefined) it.thickness_mm = this.commaNum(r.thickness_mm);
        if (r.length_mm !== null && r.length_mm !== undefined) it.length_mm = this.commaNum(r.length_mm);
    },
    /* Column "16" atau selang-seling "29/28" → [ganjil, genap]; null bila tidak valid. */
    columnParts(v) {
        const m = String(v ?? '').trim().match(/^(\d{1,3})(?:\/(\d{1,3}))?$/);
        if (!m) return null;
        const odd = Number(m[1]), even = m[2] !== undefined ? Number(m[2]) : odd;
        return odd >= 1 && even >= 1 && odd <= this.cfg.maxColumns && even <= this.cfg.maxColumns ? [odd, even] : null;
    },
    /* Isi 1 shaft = row × column; selang-seling: baris ganjil × kolom pertama + baris genap × kolom kedua. */
    perShaft(it) {
        const rows = Number(it.rows), cols = this.columnParts(it.columns);
        if (!cols || !Number.isInteger(rows) || rows < 1 || rows > this.cfg.maxRows) return 0;
        return Math.ceil(rows / 2) * cols[0] + Math.floor(rows / 2) * cols[1];
    },
    fillShafts(it, n) {
        const per = this.perShaft(it);
        if (!per) return;
        it.shaft_count = n;
        this.shaftKeys.forEach((k, idx) => { it[k] = idx < n ? String(per) : ''; });
    },
    /* Row / column diubah setelah memilih jumlah shaft: isi shaft ikut dihitung ulang. */
    refillShafts(it) { if (it.shaft_count) this.fillShafts(it, it.shaft_count); },
    /*
     * Pola susunan: "sama" (semua row isi sama, column "24") atau "selang" ganjil-genap (row ganjil 24, row genap 23 → column "24/23").
     * Yang dikirim ke server tetap kolom columns; pola & column ganjil / genap hanya bantuan isian (diturunkan dari columns saat edit).
     */
    syncPattern(it) {
        if (!it.pattern) {
            const [odd = '', even = ''] = String(it.columns ?? '').split('/');
            it.pattern = even !== '' ? 'selang' : 'sama';
            it.col_odd = odd;
            it.col_even = even;
        }
        return it;
    },
    setPattern(it, pattern) {
        it.pattern = pattern;
        if (pattern === 'selang' && String(it.col_even ?? '') === '' && Number(it.col_odd) > 1) it.col_even = String(Number(it.col_odd) - 1);
        this.syncColumns(it);
    },
    syncColumns(it) {
        const odd = String(it.col_odd ?? '').trim(), even = String(it.col_even ?? '').trim();
        it.columns = it.pattern === 'selang' ? (odd === '' && even === '' ? '' : `${odd}/${even}`) : odd;
        this.refillShafts(it);
    },
    /* Keterangan isi 1 shaft, mis. "(7 row × 24 + 7 row × 23)" */
    patternText(it) {
        const rows = Number(it.rows), cols = this.columnParts(it.columns);
        if (!cols) return '';
        if (it.pattern !== 'selang') return `(${rows} row × ${cols[0]})`;
        return `(${Math.ceil(rows / 2)} row × ${cols[0]} + ${Math.floor(rows / 2)} row × ${cols[1]})`;
    },
    viewShaft(it) { return Number.isInteger(it.view_shaft) ? it.view_shaft : 0; },
    shaftCaption(it) {
        const idx = this.viewShaft(it), label = 'ABCDE'[idx], per = this.perShaft(it), filled = Math.min(this.num(it[this.shaftKeys[idx]]), per);
        if (!filled) return `Shaft ${label} belum diisi · gambar = 1 shaft penuh ${this.nfmt(per)} pcs`;
        return `Shaft ${label}: ${this.nfmt(filled)} dari ${this.nfmt(per)} pcs` + (filled < per ? ` · kosong ${this.nfmt(per - filled)}` : ' · penuh');
    },
    /*
     * Gambar SVG susunan pipa 1 shaft: row 1 di atas, row ganjil kuning & genap hijau. Pola ganjil-genap digambar rapat (row yang
     * lebih sedikit bergeser setengah pipa). Pipa diisi berurutan dari row 1; sisanya lingkaran kosong. Shaft belum diisi = gambar penuh.
     */
    shaftSvg(it) {
        const cols = this.columnParts(it.columns), per = this.perShaft(it);
        if (!per) return '';
        const raw = this.num(it[this.shaftKeys[this.viewShaft(it)]]);
        return pipeSvg(Number(it.rows), cols[0], cols[1], raw ? Math.min(raw, per) : per);
    },
    num(v) { const n = Number(v); return Number.isFinite(n) && n > 0 ? Math.floor(n) : 0; },
    qty(it) { return this.shaftKeys.reduce((s, k) => s + this.num(it[k]), 0) + this.num(it.unset_qty) + this.num(it.edge_qty); },
    totalQty() { return this.f.items.reduce((s, it) => s + this.qty(it), 0); },
    summary(it) { return [it.customer, it.box_no && 'Box ' + it.box_no].filter(Boolean).join(' · ') || 'Box baru'; },
    /* Cek isian di HP dulu (sama dengan aturan server); server tetap memeriksa ulang. */
    clientErrors() {
        const e = {}, f = this.f;
        const put = (k, msg) => { if (msg && !e[k]) e[k] = [msg]; };
        const blank = (v) => String(v ?? '').trim() === '';
        const whole = (v) => /^\d+$/.test(String(v ?? '').trim());
        if (!f.shift) put('shift', 'Pilih shift.');
        if (!f.machine_id) put('machine_id', 'Pilih mesin.');
        if (f.items.length > this.cfg.maxItems) put('items', `Maksimal ${this.cfg.maxItems} box per form.`);
        f.items.forEach((it, i) => {
            const k = (field) => `items.${i}.${field}`;
            if (blank(it.customer)) put(k('customer'), 'Customer wajib diisi.');
            if (blank(it.dia)) put(k('dia'), 'Dia wajib diisi.');
            else if (!/^\d+(?:[.,]\d+)?(?:\s*[\/xX×*]\s*\d+(?:[.,]\d+)?)?$/.test(String(it.dia).trim())) put(k('dia'), 'Dia harus angka (mis. 42,7) atau ukuran pipa kotak (mis. 40/20).');
            put(k('thickness_mm'), this.decimalError(it.thickness_mm, 'Tebal'));
            put(k('length_mm'), this.decimalError(it.length_mm, 'Panjang'));
            if (blank(it.rows)) put(k('rows'), 'Row wajib diisi.');
            else if (!whole(it.rows) || Number(it.rows) < 1 || Number(it.rows) > this.cfg.maxRows) put(k('rows'), `Row harus angka bulat 1–${this.cfg.maxRows}.`);
            if (blank(it.columns)) put(k('columns'), 'Column wajib diisi.');
            else if (!this.columnParts(it.columns)) put(k('columns'), it.pattern === 'selang'
                ? `Column ganjil & column genap wajib diisi angka 1–${this.cfg.maxColumns}.`
                : `Column harus angka 1–${this.cfg.maxColumns}.`);
            const per = this.perShaft(it);
            let gap = false;
            this.shaftKeys.forEach((key, idx) => {
                const v = it[key], label = 'ABCDE'[idx];
                if (!blank(v) && !whole(v)) { put(k(key), `Shaft ${label} harus angka bulat.`); return; }
                if (blank(v) || Number(v) === 0) { gap = true; return; }
                if (gap) put(k(key), 'Shaft diisi berurutan mulai dari A (shaft sebelumnya masih kosong).');
                else if (per && Number(v) > per) put(k(key), `Shaft ${label} maksimal ${per} pcs (row × column).`);
            });
            if (blank(it.shaft_a) || Number(it.shaft_a) === 0) put(k('shaft_a'), 'Shaft A wajib diisi (jumlah pipa di shaft pertama).');
            ['unset_qty', 'edge_qty'].forEach(key => { if (!blank(it[key]) && !whole(it[key])) put(k(key), (key === 'unset_qty' ? 'Unset' : 'Pinggir') + ' harus angka bulat, tidak boleh negatif.'); });
            if (per && this.num(it.unset_qty) >= per) put(k('unset_qty'), `Unset harus kurang dari isi 1 shaft (${per} pcs). Bila sudah penuh, isi sebagai shaft berikutnya.`);
            if (blank(it.box_no)) put(k('box_no'), 'No. box wajib diisi.');
            else if (!/^[A-Za-z0-9\/.\-\s]+$/.test(it.box_no.trim())) put(k('box_no'), 'No. box hanya boleh berisi huruf, angka, spasi, dan tanda - / .');
            if (blank(it.operator)) put(k('operator'), 'Operator wajib diisi.');
            if (blank(it.checker)) put(k('checker'), 'Checker wajib diisi.');
            const photos = (it.photos || []).filter(p => p.id);
            if ((it.photos || []).some(p => p.error)) put(k('attachments'), 'Ada foto yang gagal diunggah. Hapus foto merah lalu foto ulang.');
            else if (!photos.length) put(k('attachments'), 'Foto box wajib (kondisi packaging, label & susunan packing).');
            else if (photos.length > 5) put(k('attachments'), 'Foto box maksimal 5 per baris.');
        });
        return e;
    },
    save() {
        const n = (v) => { const s = String(v ?? '').trim(); return s === '' ? null : s; };
        const dec = (v) => { const s = String(v ?? '').trim().replace(',', '.'); return s === '' ? null : s; };
        const errors = this.clientErrors();
        if (Object.keys(errors).length) { this.showErrors(errors); return; }
        const f = this.f;
        this.submit({
            form_date: f.form_date, shift: f.shift ? Number(f.shift) : null, substitute_for_id: this.clean(f.substitute_for_id),
            machine_id: this.clean(f.machine_id),
            items: f.items.map(it => ({
                customer: n(it.customer), order_no: n(it.order_no), material_code: n(it.material_code),
                dia: n(it.dia), thickness_mm: dec(it.thickness_mm), length_mm: dec(it.length_mm),
                rows: n(it.rows), columns: n(it.columns),
                ...Object.fromEntries(this.shaftKeys.map(k => [k, n(it[k])])),
                unset_qty: n(it.unset_qty), edge_qty: n(it.edge_qty),
                box_no: n(it.box_no), operator: n(it.operator), checker: n(it.checker),
                attachments: (it.photos || []).filter(p => p.id).map(p => p.id),
            })),
        });
    },
}));

/* Galeri foto sederhana (halaman detail form) */
Alpine.data('gallery', () => ({
    src: null,
    open(url) { this.src = url; },
}));

/* Running jam: jam sekarang (WIB) HH:MM:SS yang berjalan tiap detik, di kartu area & detail form karu */
Alpine.data('liveClock', () => ({
    now: '',
    timer: null,
    init() {
        const fmt = (() => {
            try {
                return new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' });
            } catch (e) {
                return null;
            }
        })();
        const tick = () => {
            const d = new Date();
            this.now = fmt ? fmt.format(d) : [d.getHours(), d.getMinutes(), d.getSeconds()].map(n => String(n).padStart(2, '0')).join(':');
        };
        tick();
        this.timer = setInterval(tick, 1000);
    },
    destroy() { clearInterval(this.timer); },
}));

Alpine.start();
