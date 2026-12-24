import Chart from 'chart.js/auto';

function cssColor(name, fallback) {
    const value = getComputedStyle(document.documentElement).getPropertyValue(name).trim();

    return value || fallback;
}

function formatSeconds(total) {
    const seconds = Math.max(0, Math.round(Number(total) || 0));
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = seconds % 60;

    if (h > 0) {
        return `${h}h ${m}m ${s}s`;
    }
    if (m > 0) {
        return `${m}m ${s}s`;
    }

    return `${s}s`;
}

function themeColors() {
    return {
        text: cssColor('--color-base-content', '#e5e7eb'),
        grid: cssColor('--color-base-300', '#334155'),
        session: cssColor('--color-success', '#22c55e'),
        platform: cssColor('--color-primary', '#3b82f6'),
    };
}

function applyTheme(chart) {
    const colors = themeColors();
    chart.options.plugins.legend.labels.color = colors.text;
    chart.options.scales.x.ticks.color = colors.text;
    chart.options.scales.y.ticks.color = colors.text;
    chart.options.scales.y.title.color = colors.text;
    chart.options.scales.x.grid.color = colors.grid;
    chart.options.scales.y.grid.color = colors.grid;
    chart.data.datasets[0].backgroundColor = colors.session;
    chart.data.datasets[1].backgroundColor = colors.platform;
    chart.update('none');
}

export function initLearnerTimeChart() {
    const canvas = document.getElementById('learner-time-chart');
    const dataEl = document.getElementById('learner-time-chart-data');
    if (! canvas || ! dataEl) {
        return;
    }

    const payload = JSON.parse(dataEl.textContent || '{}');
    const labels = payload.labels || [];
    const sessionSeconds = payload.session_seconds_by_day || [];
    const platformSeconds = payload.platform_seconds_by_day || [];
    const colors = themeColors();

    const chart = new Chart(canvas, {
        type: 'bar',
        data: {
            labels,
            datasets: [
                {
                    label: 'Sessioni',
                    data: sessionSeconds.map((value) => value / 3600),
                    backgroundColor: colors.session,
                    borderRadius: 4,
                    maxBarThickness: 28,
                },
                {
                    label: 'Piattaforma',
                    data: platformSeconds.map((value) => value / 3600),
                    backgroundColor: colors.platform,
                    borderRadius: 4,
                    maxBarThickness: 28,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                legend: {
                    position: 'top',
                    align: 'end',
                    labels: {
                        color: colors.text,
                        boxWidth: 12,
                        boxHeight: 12,
                    },
                },
                tooltip: {
                    callbacks: {
                        label(context) {
                            const source = context.datasetIndex === 0 ? sessionSeconds : platformSeconds;
                            const seconds = source[context.dataIndex] || 0;

                            return `${context.dataset.label}: ${formatSeconds(seconds)}`;
                        },
                    },
                },
            },
            scales: {
                x: {
                    ticks: { color: colors.text },
                    grid: { color: colors.grid },
                },
                y: {
                    beginAtZero: true,
                    title: {
                        display: true,
                        text: 'Ore',
                        color: colors.text,
                    },
                    ticks: {
                        color: colors.text,
                        callback(value) {
                            return `${value} h`;
                        },
                    },
                    grid: { color: colors.grid },
                },
            },
        },
    });

    const observer = new MutationObserver(() => applyTheme(chart));
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
}
