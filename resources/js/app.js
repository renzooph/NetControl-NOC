import './bootstrap';
import Chart from 'chart.js/auto';
import { createIcons, icons } from 'lucide';

window.Chart = Chart;

window.renderLucideIcons = () => {
    try {
        createIcons({ icons });
    } catch (e) {
        // Ignore icon hydration race
    }
};

window.nocCharts = window.nocCharts || {};

window.renderNocChart = (canvasId, config) => {
    const el = document.getElementById(canvasId);
    if (!el) return;

    if (window.nocCharts[canvasId]) {
        window.nocCharts[canvasId].destroy();
    }

    const isDark = document.documentElement.classList.contains('dark');
    const gridColor = isDark ? 'rgba(148, 163, 184, 0.12)' : 'rgba(15, 23, 42, 0.08)';
    const textColor = isDark ? '#94a3b8' : '#64748b';

    const mergedConfig = {
        ...config,
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: {
                    labels: {
                        color: textColor,
                        boxWidth: 10,
                        boxHeight: 10,
                        font: { size: 11, family: 'Inter, system-ui, sans-serif' },
                    },
                    ...(config.options?.plugins?.legend || {}),
                },
                ...(config.options?.plugins || {}),
            },
            scales: config.options?.scales
                ? Object.fromEntries(
                      Object.entries(config.options.scales).map(([k, v]) => [
                          k,
                          {
                              grid: { color: gridColor },
                              ticks: { color: textColor, font: { size: 10 } },
                              ...v,
                          },
                      ])
                  )
                : {
                      x: { grid: { display: false }, ticks: { color: textColor, font: { size: 10 } } },
                      y: { grid: { color: gridColor }, ticks: { color: textColor, font: { size: 10 } }, beginAtZero: true },
                  },
            ...(config.options || {}),
        },
    };

    window.nocCharts[canvasId] = new Chart(el.getContext('2d'), mergedConfig);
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
