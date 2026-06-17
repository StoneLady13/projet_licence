/* Dashboard charts — Chart.js setup pour les visualisations intelligentes */
(function() {
    'use strict';
    if (!window.Chart || !window.__dashData) return;

    const d = window.__dashData;
    const fmt = (v) => new Intl.NumberFormat('fr-FR').format(v);

    // Style commun
    const brand = getComputedStyle(document.documentElement).getPropertyValue('--brand-600').trim() || '#e02424';
    const brand2 = getComputedStyle(document.documentElement).getPropertyValue('--brand-300').trim() || '#ffa8a8';
    const success = getComputedStyle(document.documentElement).getPropertyValue('--success').trim() || '#16a34a';
    const danger = getComputedStyle(document.documentElement).getPropertyValue('--danger').trim() || '#e02424';
    const slate400 = getComputedStyle(document.documentElement).getPropertyValue('--slate-400').trim() || '#a1a1aa';

    Chart.defaults.font.family = 'Inter, sans-serif';
    Chart.defaults.font.size = 11.5;
    Chart.defaults.color = slate400;
    Chart.defaults.plugins.legend.display = false;
    Chart.defaults.plugins.tooltip.backgroundColor = '#18181b';
    Chart.defaults.plugins.tooltip.padding = 10;
    Chart.defaults.plugins.tooltip.cornerRadius = 8;
    Chart.defaults.plugins.tooltip.titleFont = { weight: '600' };
    Chart.defaults.plugins.tooltip.boxPadding = 4;

    /* ---------- 1. Évolution CA (line) avec tabs week/month ---------- */
    let chartCA = null;
    function gradientFill(ctx, c1, c2) {
        const g = ctx.createLinearGradient(0, 0, 0, 280);
        g.addColorStop(0, c1);
        g.addColorStop(1, c2);
        return g;
    }
    function renderCA(range) {
        const src = range === 'month' ? d.caMonthly : d.caWeekly;
        const canvas = document.getElementById('chartCA');
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        if (chartCA) chartCA.destroy();
        chartCA = new Chart(ctx, {
            type: 'line',
            data: {
                labels: src.labels,
                datasets: [{
                    label: 'CA (' + d.devise + ')',
                    data: src.data,
                    borderColor: brand,
                    backgroundColor: gradientFill(ctx, 'rgba(224,36,36,0.25)', 'rgba(224,36,36,0)'),
                    borderWidth: 2.5,
                    fill: true,
                    tension: 0.35,
                    pointRadius: 0,
                    pointHoverRadius: 6,
                    pointHoverBackgroundColor: brand,
                    pointHoverBorderColor: '#fff',
                    pointHoverBorderWidth: 2,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    x: { grid: { display: false }, ticks: { color: slate400 } },
                    y: {
                        grid: { color: 'rgba(228,228,231,0.5)', drawBorder: false },
                        ticks: { color: slate400, callback: v => fmt(v) },
                        beginAtZero: true,
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: c => fmt(c.parsed.y) + ' ' + d.devise
                        }
                    }
                }
            }
        });
    }
    renderCA('week');

    document.querySelectorAll('#caTabs .chart-tab').forEach(tab => {
        tab.addEventListener('click', () => {
            document.querySelectorAll('#caTabs .chart-tab').forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            renderCA(tab.dataset.range);
        });
    });

    /* ---------- 2. Top produits (donut) ---------- */
    if (d.topProds && d.topProds.length > 0) {
        const canvas = document.getElementById('chartTop');
        if (canvas) {
            const ctx = canvas.getContext('2d');
            const colors = ['#e02424', '#ef4949', '#ff7a7a', '#ffa8a8', '#ffc9c9'];
            new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: d.topProds.map(p => p.label),
                    datasets: [{
                        data: d.topProds.map(p => parseFloat(p.value)),
                        backgroundColor: colors,
                        borderWidth: 2,
                        borderColor: '#fff',
                        hoverOffset: 8,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '68%',
                    plugins: {
                        legend: {
                            display: true,
                            position: 'bottom',
                            labels: {
                                boxWidth: 10,
                                boxHeight: 10,
                                padding: 10,
                                font: { size: 11 },
                                color: slate400,
                                usePointStyle: true,
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: c => c.label + ' : ' + fmt(c.parsed) + ' ' + d.devise
                            }
                        }
                    }
                }
            });
        }
    }

    /* ---------- 3. Cash flow (bar grouped) ---------- */
    const canvasFlow = document.getElementById('chartFlow');
    if (canvasFlow && d.cashFlow) {
        const ctx = canvasFlow.getContext('2d');
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: d.cashFlow.labels,
                datasets: [
                    {
                        label: 'Entrées',
                        data: d.cashFlow.revenus,
                        backgroundColor: 'rgba(22,163,74,0.8)',
                        borderRadius: 6,
                        borderSkipped: false,
                    },
                    {
                        label: 'Dépenses',
                        data: d.cashFlow.depenses,
                        backgroundColor: 'rgba(224,36,36,0.8)',
                        borderRadius: 6,
                        borderSkipped: false,
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: { grid: { display: false }, ticks: { color: slate400 } },
                    y: {
                        grid: { color: 'rgba(228,228,231,0.5)' },
                        ticks: { color: slate400, callback: v => fmt(v) },
                        beginAtZero: true,
                    }
                },
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                        align: 'end',
                        labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true, font: { size: 11.5 }, color: slate400 }
                    },
                    tooltip: {
                        callbacks: {
                            label: c => c.dataset.label + ' : ' + fmt(c.parsed.y) + ' ' + d.devise
                        }
                    }
                }
            }
        });
    }
})();
