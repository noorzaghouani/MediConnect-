const charte = getComputedStyle(document.documentElement);
const couleur = (nom) => charte.getPropertyValue(`--${nom}`).trim();

const configurations = {
    consultations(contexte) {
        const teal = couleur('primary-teal');
        const degrade = contexte.createLinearGradient(0, 0, 0, 400);
        degrade.addColorStop(0, 'rgba(13, 148, 136, 0.2)');
        degrade.addColorStop(1, 'rgba(13, 148, 136, 0)');

        return {
            type: 'line',
            serie: {
                label: 'Consultations',
                fill: true,
                backgroundColor: degrade,
                borderColor: teal,
                borderWidth: 3,
                tension: 0.4,
                pointBackgroundColor: 'white',
                pointBorderColor: teal,
                pointBorderWidth: 2,
                pointRadius: 5,
                pointHoverRadius: 7,
            },
            options: {
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: ({ parsed }) => `${parsed.y} consultation(s)` } },
                },
                scales: {
                    x: { grid: { display: false } },
                    y: {
                        beginAtZero: true,
                        border: { dash: [5, 5] },
                        grid: { color: couleur('gray-100') },
                        ticks: { stepSize: 1 },
                    },
                },
            },
        };
    },

    specialites() {
        return {
            type: 'doughnut',
            serie: {
                backgroundColor: [
                    couleur('info-blue'), couleur('success-green'), couleur('warning-orange'), couleur('danger-red'),
                    '#8b5cf6', '#ec4899', '#6366f1',
                ],
                borderWidth: 2,
                hoverOffset: 4,
            },
            options: {
                cutout: '65%',
                plugins: { legend: { position: 'right', labels: { usePointStyle: true, padding: 15, boxWidth: 10 } } },
            },
        };
    },
};

Chart.defaults.font.family = charte.getPropertyValue('--bs-font-sans-serif');

for (const canvas of document.querySelectorAll('[data-graphique]')) {
    const { type, serie, options } = configurations[canvas.dataset.graphique](canvas.getContext('2d'));
    new Chart(canvas, {
        type,
        data: {
            labels: JSON.parse(canvas.dataset.libelles),
            datasets: [{ ...serie, data: Object.values(JSON.parse(canvas.dataset.valeurs)) }],
        },
        options: { maintainAspectRatio: false, ...options },
    });
}
