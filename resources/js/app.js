/*
 * Apna Finance front-end. Alpine.js is provided by Livewire (do not import it twice).
 * No external analytics, trackers or CDNs.
 */
import Chart from 'chart.js/auto';
import SignaturePad from 'signature_pad';

window.Chart = Chart;
window.SignaturePad = SignaturePad;

const inr = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 });
window.formatINR = (v) => inr.format(Number(v || 0));

Chart.defaults.font.family = "'Hind', system-ui, sans-serif";
Chart.defaults.color = getComputedStyle(document.documentElement).classList?.contains?.('dark') ? '#cbd5e1' : '#475569';
Chart.defaults.plugins.tooltip.callbacks.label = (ctx) => {
    const v = ctx.parsed?.y ?? ctx.parsed;
    return `${ctx.dataset.label || ctx.label}: ${window.formatINR(v)}`;
};

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    // Dark mode (optional), remembered per device.
    Alpine.store('theme', {
        dark: localStorage.getItem('theme') === 'dark',
        toggle() {
            this.dark = !this.dark;
            localStorage.setItem('theme', this.dark ? 'dark' : 'light');
            document.documentElement.classList.toggle('dark', this.dark);
        },
    });

    // Generic chart: <canvas x-data="chart(config)">
    Alpine.data('chart', (config) => ({
        instance: null,
        init() {
            this.instance = new Chart(this.$el, config);
        },
        destroy() {
            this.instance?.destroy();
        },
    }));

    // Signature pad with clear / undo / confirm. Writes a PNG data URL into a hidden input.
    Alpine.data('signaturePad', (inputName) => ({
        pad: null,
        confirmed: false,
        empty: true,
        init() {
            const canvas = this.$refs.canvas;
            const resize = () => {
                const ratio = Math.max(window.devicePixelRatio || 1, 1);
                const data = this.pad && !this.pad.isEmpty() ? this.pad.toData() : null;
                canvas.width = canvas.offsetWidth * ratio;
                canvas.height = canvas.offsetHeight * ratio;
                canvas.getContext('2d').scale(ratio, ratio);
                if (this.pad) { this.pad.clear(); if (data) this.pad.fromData(data); }
            };
            this.pad = new SignaturePad(canvas, { minWidth: 0.8, maxWidth: 2.6, penColor: '#0f1a35', backgroundColor: 'rgb(255,255,255)' });
            this.pad.addEventListener('endStroke', () => { this.empty = this.pad.isEmpty(); this.confirmed = false; this.write(''); });
            resize();
            window.addEventListener('resize', resize);
        },
        clear() { this.pad.clear(); this.empty = true; this.confirmed = false; this.write(''); },
        undo() {
            const d = this.pad.toData();
            if (d.length) { d.pop(); this.pad.fromData(d); }
            this.empty = this.pad.isEmpty(); this.confirmed = false; this.write('');
        },
        confirm() {
            if (this.pad.isEmpty()) return;
            this.write(this.pad.toDataURL('image/png'));
            this.confirmed = true;
        },
        write(v) { const el = document.querySelector(`input[name="${inputName}"]`); if (el) el.value = v; },
    }));

    // Confirmation dialog before every financial entry.
    // Usage: <form x-data="confirmForm('Title')" @submit.prevent="ask($event)"> with fields having data-preview="Label"
    Alpine.data('confirmForm', (title) => ({
        open: false,
        title,
        rows: [],
        submitting: false,
        ask() {
            if (this.submitting) return;
            if (!this.$root.reportValidity()) return;
            this.rows = [...this.$root.querySelectorAll('[data-preview]')]
                .filter((el) => el.type === 'hidden' || (el.offsetParent !== null && !(['radio', 'checkbox'].includes(el.type) && !el.checked)))
                .map((el) => {
                    let value = el.value;
                    if (el.tagName === 'SELECT') value = el.options[el.selectedIndex]?.text || '';
                    if (el.dataset.money !== undefined && value !== '') value = window.formatINR(value.replace(/,/g, ''));
                    if (el.type === 'date' && value) value = value.split('-').reverse().join('-');
                    return { label: el.dataset.preview, value: value || '—' };
                });
            this.open = true;
        },
        proceed() {
            this.submitting = true;
            this.open = false;
            this.$root.submit();
        },
    }));

    Alpine.data('copyText', (text) => ({
        copied: false,
        copy() {
            navigator.clipboard?.writeText(text).then(() => { this.copied = true; setTimeout(() => (this.copied = false), 1500); });
        },
    }));
});

// Apply saved theme before paint
if (localStorage.getItem('theme') === 'dark') document.documentElement.classList.add('dark');
