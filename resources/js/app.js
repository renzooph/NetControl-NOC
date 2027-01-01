import './bootstrap';
import Chart from 'chart.js/auto';
import { createIcons, icons } from 'lucide';
import QRCode from 'qrcode';

window.Chart = Chart;

// Strict TRINET Mbps standardization helper for all JS charts & telemetry widgets
window.formatMbps = (bps, decimals = 2) => {
    const num = Number(bps);
    if (!Number.isFinite(num) || num < 0) return '0.00 Mbps';
    return `${(num / 1_000_000).toFixed(decimals)} Mbps`;
};

window.renderQrCanvas = (canvas, text, width = 156) => {
    if (!canvas || !text) return;
    QRCode.toCanvas(canvas, text, {
        width,
        margin: width >= 200 ? 2 : 1,
        errorCorrectionLevel: 'M',
        color: { dark: '#0F172A', light: '#FFFFFF' },
    }).catch(() => {});
};

window.renderLucideIcons = () => {
    try {
        createIcons({ icons });
    } catch (e) {
        // Ignore icon hydration race
    }
};

window.nocCharts = window.nocCharts || {};

const hexToRgba = (hex, alpha) => {
    if (!hex || typeof hex !== 'string' || !hex.startsWith('#')) return `rgba(99, 102, 241, ${alpha})`;
    const clean = hex.replace('#', '');
    const full = clean.length === 3 ? clean.split('').map((c) => c + c).join('') : clean;
    const int = parseInt(full, 16);
    const r = (int >> 16) & 255;
    const g = (int >> 8) & 255;
    const b = int & 255;
    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
};

window.renderNocChart = (canvasId, config) => {
    const el = document.getElementById(canvasId);
    if (!el) return;

    if (window.nocCharts[canvasId]) {
        window.nocCharts[canvasId].destroy();
    }

    const ctx = el.getContext('2d');
    const isDark = document.documentElement.classList.contains('dark');
    const gridColor = isDark ? 'rgba(255, 255, 255, 0.06)' : 'rgba(15, 23, 42, 0.06)';
    const textColor = isDark ? '#94A3B8' : '#64748B';
    const chartType = config.type || 'line';
    const height = el.parentElement?.clientHeight || 240;

    // Enhance datasets with modern SaaS curves, vertical fade gradients, and hover-only points
    const datasets = (config.data?.datasets || []).map((ds) => {
        const next = { ...ds };
        if (chartType === 'line') {
            next.tension = ds.tension ?? 0.4;
            next.borderWidth = ds.borderWidth ?? 2.25;
            next.pointRadius = ds.pointRadius ?? 0;
            next.pointHoverRadius = ds.pointHoverRadius ?? 5;
            next.pointHoverBackgroundColor = isDark ? '#0B101B' : '#FFFFFF';
            next.pointHoverBorderColor = ds.borderColor || '#4F46E5';
            next.pointHoverBorderWidth = 2.5;
            next.pointHitRadius = 18;

            if (ds.fill !== false && ds.borderColor) {
                const grad = ctx.createLinearGradient(0, 0, 0, height);
                grad.addColorStop(0, hexToRgba(ds.borderColor, isDark ? 0.28 : 0.20));
                grad.addColorStop(1, hexToRgba(ds.borderColor, 0.0));
                next.backgroundColor = grad;
                next.fill = true;
            }
        } else if (chartType === 'bar') {
            next.borderRadius = ds.borderRadius ?? 8;
            next.borderSkipped = false;
            next.maxBarThickness = 26;
        }
        return next;
    });

    const unitSuffix = config.unit ? ` ${config.unit}` : '';

    const defaultScales = {
        x: {
            border: { display: false },
            grid: { display: false },
            ticks: {
                color: textColor,
                font: { size: 11, family: 'JetBrains Mono, monospace' },
                maxRotation: 0,
                autoSkipPadding: 14,
            },
        },
        y: {
            border: { display: false, dash: [4, 4] },
            grid: {
                color: gridColor,
                tickLength: 0,
            },
            ticks: {
                color: textColor,
                padding: 8,
                font: { size: 11, family: 'JetBrains Mono, monospace' },
            },
            beginAtZero: true,
        },
    };

    const customScales = config.options?.scales || {};
    const mergedScales = {
        x: { ...defaultScales.x, ...(customScales.x || {}) },
        y: { ...defaultScales.y, ...(customScales.y || {}) },
    };

    const mergedConfig = {
        ...config,
        data: {
            ...config.data,
            datasets,
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 380 },
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: {
                    position: 'top',
                    align: 'end',
                    labels: {
                        color: textColor,
                        usePointStyle: true,
                        pointStyle: 'circle',
                        boxWidth: 7,
                        boxHeight: 7,
                        padding: 16,
                        font: { size: 11, weight: '600', family: 'Plus Jakarta Sans, system-ui, sans-serif' },
                    },
                    ...(config.options?.plugins?.legend || {}),
                },
                tooltip: {
                    backgroundColor: 'rgba(15, 23, 42, 0.94)',
                    titleColor: '#F8FAFC',
                    bodyColor: '#CBD5E1',
                    borderColor: 'rgba(255, 255, 255, 0.1)',
                    borderWidth: 1,
                    padding: 11,
                    cornerRadius: 10,
                    boxPadding: 5,
                    usePointStyle: true,
                    titleFont: { size: 11, weight: '700', family: 'Plus Jakarta Sans, system-ui, sans-serif' },
                    bodyFont: { size: 11, family: 'JetBrains Mono, monospace' },
                    callbacks: {
                        label: (item) => {
                            const val = item.parsed?.y ?? item.raw;
                            return ` ${item.dataset.label}: ${val}${unitSuffix}`;
                        },
                    },
                    ...(config.options?.plugins?.tooltip || {}),
                },
                ...(config.options?.plugins || {}),
            },
            scales: mergedScales,
        },
    };

    window.nocCharts[canvasId] = new Chart(ctx, mergedConfig);
};

document.addEventListener('DOMContentLoaded', () => {
    window.renderLucideIcons();
});

document.addEventListener('livewire:navigated', () => {
    window.renderLucideIcons();
});

document.addEventListener('livewire:init', () => {
    if (window.Livewire?.hook) {
        window.Livewire.hook('morph.updated', () => {
            requestAnimationFrame(() => window.renderLucideIcons());
        });
    }
});
