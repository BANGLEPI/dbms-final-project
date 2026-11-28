// Draws the three bar charts on admin/reports.php from REPORT_DATA (set by PHP).
(function () {
    if (typeof Chart === 'undefined' || typeof REPORT_DATA === 'undefined') return;

    Chart.defaults.font.family = 'Inter, system-ui, sans-serif';
    Chart.defaults.color = '#4b5563';

    function barChart(canvasId, data, horizontal) {
        const el = document.getElementById(canvasId);
        if (!el) return;
        new Chart(el, {
            type: 'bar',
            data: {
                labels: data.labels,
                datasets: [
                    { label: 'All bookings', data: data.total, backgroundColor: '#2f6fb3', borderRadius: 4 },
                    { label: 'Confirmed (Booked/Completed)', data: data.confirmed, backgroundColor: '#20c997', borderRadius: 4 }
                ]
            },
            options: {
                indexAxis: horizontal ? 'y' : 'x',
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { boxWidth: 12 } } },
                scales: {
                    x: { beginAtZero: true, ticks: { precision: 0 }, grid: { display: horizontal } },
                    y: { beginAtZero: true, ticks: { precision: 0 }, grid: { display: !horizontal } }
                }
            }
        });
    }

    barChart('chartRoom', REPORT_DATA.room, false);
    barChart('chartDept', REPORT_DATA.dept, true);
    barChart('chartWeekday', REPORT_DATA.weekday, false);
})();
