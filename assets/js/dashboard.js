(() => {
    const root = document.getElementById('dashboard');
    if (!root || root.dataset.ready) return;
    root.dataset.ready = 'true';
    const data = window.dashboardData;
    const mobile = matchMedia('(max-width: 991.98px)');
    const charts = new Map();
    const find = selector => root.querySelectorAll(selector);
    const months = 'Jan Feb Mar Apr May Jun Jul Aug Sep Oct Nov Dec'.split(' ');
    const green = '#198754', blue = '#2975df';
    const configs = {
        approvedLineChart: ['line', months, [{
            label: 'Approved Gas Slips', data: data.monthlyData, borderColor: green,
            backgroundColor: 'rgba(25,135,84,.10)', borderWidth: 2, pointRadius: 3,
            pointBackgroundColor: green, pointHitRadius: 12, lineTension: .25
        }]],
        fuelBarChart: ['bar', months, [
            {label: 'Diesel', data: data.dieselData, backgroundColor: green},
            {label: 'Unleaded', data: data.unleadedData, backgroundColor: blue}
        ]],
        departmentPieChart: ['horizontalBar', data.deptLabels, [
            {label: 'Approved Gas Slips', data: data.deptTotals, backgroundColor: green, maxBarThickness: 16}
        ]]
    };

    // The bundled Chart.js 2.x uses xAxes/yAxes and top-level legend and tooltips.
    function draw(canvas) {
        const [type, labels, datasets] = configs[canvas.id];
        const fuel = type === 'bar', departments = type === 'horizontalBar';
        const color = getComputedStyle(root).getPropertyValue('--dash-muted').trim();
        const category = {
            gridLines: {display: false},
            ticks: {fontColor: color, fontSize: 11, maxRotation: 0, autoSkip: !departments,
                callback: label => departments && label.length > 15 ? label.slice(0, 14) + '…' : label}
        };
        const amount = {
            gridLines: {color: 'rgba(130,150,170,.18)', zeroLineColor: 'rgba(130,150,170,.3)'},
            ticks: {fontColor: color, fontSize: 11, beginAtZero: true, maxTicksLimit: 6, precision: fuel ? 3 : 0}
        };
        if (departments) canvas.parentElement.style.height = Math.max(230, labels.length * 23 + 38) + 'px';
        return new Chart(canvas, {
            type, data: {labels, datasets},
            options: {
                responsive: true, maintainAspectRatio: false, animation: {duration: 0},
                legend: {display: fuel, labels: {boxWidth: 10, fontSize: 12, fontColor: color}},
                tooltips: {
                    intersect: false, mode: 'index', axis: departments ? 'y' : 'x',
                    callbacks: {
                        title: items => labels[items[0].index],
                        label: item => {
                            const set = datasets[item.datasetIndex];
                            return set.label + ': ' + set.data[item.index] + (fuel ? ' L' : '');
                        }
                    }
                },
                scales: {xAxes: [departments ? amount : category], yAxes: [departments ? category : amount]}
            }
        });
    }

    let selected = 'approvedLineChart';
    try { selected = sessionStorage.getItem('dashboard.chart') || selected; } catch {}
    if (selected !== 'fuelBarChart' || !root.querySelector('[data-chart]')) selected = 'approvedLineChart';
    function render() {
        find('[data-chart]').forEach(btn => btn.setAttribute('aria-pressed', btn.dataset.chart === selected));
        find('.dash-analytics [data-plot]').forEach(panel => {
            panel.hidden = mobile.matches && panel.dataset.plot !== selected;
        });
        find('canvas').forEach(canvas => {
            if (!canvas.parentElement.clientWidth) return;
            if (charts.has(canvas)) {
                charts.get(canvas).resize();
                return;
            }
            try {
                charts.set(canvas, draw(canvas));
                canvas.parentElement.classList.add('drawn');
            } catch (error) {
                console.error(error);
                canvas.parentElement.className = 'dash-empty';
                canvas.parentElement.textContent = 'Chart unavailable.';
            }
        });
    }
    find('[data-chart]').forEach(btn => btn.onclick = () => {
        selected = btn.dataset.chart;
        try { sessionStorage.setItem('dashboard.chart', selected); } catch {}
        render();
    });
    find('.dash-more').forEach(button => {
        const initial = button.textContent;
        button.onclick = () => {
            const expanded = button.parentElement.classList.toggle('expanded');
            button.setAttribute('aria-expanded', expanded);
            button.textContent = expanded ? 'Show Less' : initial;
        };
    });
    find('[data-rank]').forEach(btn => btn.onclick = () => {
        if (btn.getAttribute('aria-pressed') === 'true') return;
        history.replaceState({...history.state, dashboardRank: btn.dataset.rank}, '');
        find('[data-rank]').forEach(tab => tab.setAttribute('aria-pressed', tab === btn));
        find('[data-ranking]').forEach(panel => {
            if (panel.classList.contains('expanded')) panel.querySelector('.dash-more').click();
            panel.hidden = panel.dataset.ranking !== btn.dataset.rank;
        });
    });
    // The idle timer reloads this history entry. A new visit starts on Vehicles.
    find('[data-rank]').forEach(btn => {
        if (history.state?.dashboardRank === btn.dataset.rank) btn.click();
    });
    const form = root.querySelector('.dash-header form');
    if (form) {
        form.querySelector('select').addEventListener('change', () => form.requestSubmit());
        form.addEventListener('submit', () => root.classList.add('loading'));
    }
    mobile.addEventListener('change', render);
    window.addEventListener('pageshow', () => {
        root.classList.remove('loading');
        render();
    });
    let dark = document.body.classList.contains('dark-mode');
    new MutationObserver(() => {
        if (dark === document.body.classList.contains('dark-mode')) return;
        dark = !dark;
        charts.forEach(chart => chart.destroy());
        charts.clear();
        render();
    }).observe(document.body, {attributes: true, attributeFilter: ['class']});
    render();
})();
