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
    const period = root.querySelector('#dash-period');
    const configs = {
        departmentPieChart: ['horizontalBar', data.deptLabels, [
            {label: 'Approved & Printed', data: data.deptTotals, backgroundColor: green, maxBarThickness: 16}
        ]]
    };
    let rangeLabel = '';
    function updateSeries() {
        const length = Number(period?.value || 0);
        const current = data.year === data.currentYear;
        const end = length && current ? data.currentMonth : 12;
        const start = length ? Math.max(0, end - length) : 0;
        const labels = months.slice(start, end);
        const future = i => data.year > data.currentYear || (current && start + i >= data.currentMonth);
        const partial = i => current && start + i + 1 === data.currentMonth;
        rangeLabel = data.year ? labels[0] + (labels.length > 1 ? ' – ' + labels.at(-1) : '') + ' ' + data.year : '';
        const range = root.querySelector('#dash-range');
        if (range) range.textContent = rangeLabel +
            (current ? ' · ' + months[data.currentMonth - 1] + ' in progress' : '') +
            (labels.some((_, i) => future(i)) ? ' · Future months unreported' : '');
        const series = (values = []) => values.slice(start, end).map((v,i) => future(i) ? null : v);
        const colors = color => labels.map((_, i) => partial(i) ? color + '99' : color);
        const slips = series(data.monthlyData);
        configs.approvedLineChart = ['bar', labels, [
            {label:'Gas slips', data:slips, backgroundColor:colors(green), maxBarThickness:36}
        ]];
        configs.fuelBarChart = ['bar', labels, [
            {label:'Diesel', data:series(data.dieselData), backgroundColor:colors(green)},
            {label:'Unleaded', data:series(data.unleadedData), backgroundColor:colors(blue)}
        ]];
        const sum = values => values.reduce((a,b) => a + (b || 0), 0);
        const total = sum(slips);
        const advance = sum(series(data.advanceData));
        const normal = total - advance;
        const mix = root.querySelector('.mix-track');
        if (mix) {
            const fmt = n => n.toLocaleString() + ' (' + (total ? (100 * n / total).toFixed(1) : '0') + '%)';
            root.querySelector('#mix-normal').textContent = fmt(normal);
            root.querySelector('#mix-advance').textContent = fmt(advance);
            root.querySelector('#mix-total').textContent = total.toLocaleString();
            mix.classList.toggle('active', total > 0);
            mix.firstElementChild.style.width = (total ? 100 * normal / total : 0) + '%';
        }
    }

    // The bundled Chart.js 2.x uses xAxes/yAxes and top-level legend and tooltips.
    function draw(canvas) {
        const [type, labels, datasets] = configs[canvas.id];
        const fuel = canvas.id === 'fuelBarChart', departments = type === 'horizontalBar';
        canvas.setAttribute('aria-label', labels.map((label,i) => label + ': ' + datasets.map(set =>
            set.label + ' ' + (set.data[i] == null ? 'future' : set.data[i] + (fuel ? ' L' : ''))).join(', ')).join('. '));
        const color = getComputedStyle(root).getPropertyValue('--dash-muted').trim();
        const category = {
            gridLines: {display: false},
            ticks: {fontColor: color, fontSize: 11, maxRotation: 0, autoSkip: !departments, maxTicksLimit: departments ? labels.length : canvas.parentElement.clientWidth < 360 ? 6 : 12,
                callback: (label, i) => {
                    if (departments) return label.length > 15 ? label.slice(0, 14) + '…' : label;
                    return canvas.parentElement.clientWidth < 360 && labels.length > 6 && i % 2 ? '' : label;
                }}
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
                    intersect: false, mode: 'index', position: 'nearest',
                    xPadding: 10, yPadding: 9, bodySpacing: 5, displayColors: fuel, axis: departments ? 'y' : 'x',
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
            if (canvas.closest('.dash-body[inert]') || !canvas.parentElement.clientWidth) return;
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
    // Only section visibility is persisted. A missing or unrecognized value means open.
    const preferenceScope = root.dataset.preferenceScope;
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    find('.dash-section-head').forEach(header => {
        const body = header.nextElementSibling;
        const key = 'gslip.dashboard.v1.' + preferenceScope + '.' + body.id;
        const title = header.querySelector('h2').firstChild.textContent.trim();
        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'dash-toggle';
        toggle.setAttribute('aria-controls', body.id);
        const icon = document.createElement('i');
        icon.setAttribute('aria-hidden', 'true');
        toggle.append(icon);
        header.append(toggle);
        let animation;
        let open = true;
        try { if (preferenceScope) open = localStorage.getItem(key) !== 'collapsed'; } catch {}

        function syncHeader() {
            toggle.setAttribute('aria-expanded', String(open));
            toggle.title = (open ? 'Collapse ' : 'Expand ') + title;
            toggle.setAttribute('aria-label', toggle.title);
            icon.className = 'bi bi-chevron-' + (open ? 'up' : 'down');
            body.inert = !open;
        }
        syncHeader();
        body.hidden = !open;

        header.addEventListener('click', event => {
            if (!toggle.contains(event.target) &&
                event.target.closest('form,button,a,label,input,select,textarea,[role="button"]')) return;
            const start = body.getBoundingClientRect().height;
            animation?.cancel();
            open = !open;
            syncHeader();
            try {
                if (preferenceScope) {
                    if (open) localStorage.removeItem(key);
                    else localStorage.setItem(key, 'collapsed');
                }
            } catch {} // Private browsing and quota errors leave the current page usable.

            body.hidden = false;
            const containsChart = body.querySelector('canvas');
            if (open && containsChart) render();
            function finish() {
                body.hidden = !open;
                animation = null;
                if (open && containsChart) render();
            }
            if (reducedMotion.matches || !body.animate) {
                finish();
                return;
            }
            const margin = getComputedStyle(body).marginTop;
            animation = body.animate([
                {height:start + 'px', marginTop:start ? margin : '0px', overflow:'hidden'},
                {height:(open ? body.scrollHeight : 0) + 'px', marginTop:open ? margin : '0px', overflow:'hidden'}
            ], {duration:180, easing:'ease-out'});
            animation.onfinish = finish;
        });
    });

    find('[data-chart]').forEach(btn => btn.onclick = () => {
        selected = btn.dataset.chart;
        try { sessionStorage.setItem('dashboard.chart', selected); } catch {}
        render();
    });
    function selectRank(key) {
        const button = [...find('[data-rank]')].find(btn => btn.dataset.rank === key);
        if (!button) return;
        history.replaceState({...history.state, dashboardRank:key}, '');
        find('[data-rank]').forEach(tab => tab.setAttribute('aria-pressed', tab === button));
        find('[data-ranking]').forEach(panel => {
            if (panel.classList.contains('expanded')) panel.querySelector('.dash-more').click();
            panel.hidden = panel.dataset.ranking !== key;
        });
    }
    root.addEventListener('click', event => {
        const button = event.target.closest('.dash-more');
        if (button) {
            button.dataset.initial ||= button.textContent;
            const expanded = button.closest('[data-ranking], .dash-recent').classList.toggle('expanded');
            button.setAttribute('aria-expanded', expanded);
            button.textContent = expanded ? 'Show Less' : button.dataset.initial;
        }
        const tab = event.target.closest('[data-rank]');
        if (tab && tab.getAttribute('aria-pressed') !== 'true') selectRank(tab.dataset.rank);
    });
    function labelRank() {
        const label = root.querySelector('#rank-label');
        if (label) label.textContent = root.querySelector('#rank-period').value === 'all' ? 'All Time' : rangeLabel;
    }
    let pending;
    async function refreshRank() {
        const panel = root.querySelector('.dash-insights');
        if (!panel) return;
        pending?.abort();
        const controller = pending = new AbortController();
        const url = new URL(location.href);
        url.searchParams.set('panel','insights');
        panel.setAttribute('aria-busy','true');
        panel.querySelector('#rank-label').textContent = 'Loading rankings…';
        try {
            const response = await fetch(url, {cache:'no-store', signal:controller.signal});
            if ([401, 403, 409].includes(response.status) || response.redirected) {
                location.reload();
                return;
            }
            if (!response.ok) throw new Error();
            const fragment = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('.dash-insights');
            if (!fragment) throw new Error();
            if (controller.signal.aborted) return;
            // Keep the live header, selected control, and disclosure state during ranking refresh.
            panel.querySelector('#insights-body').replaceChildren(...fragment.querySelector('#insights-body').childNodes);
            panel.removeAttribute('aria-busy');
            selectRank(history.state?.dashboardRank || 'vehicles');
            labelRank();
        } catch (error) {
            if (controller.signal.aborted) return;
            panel.removeAttribute('aria-busy');
            panel.querySelectorAll('[data-ranking]').forEach(el => el.replaceChildren());
            panel.querySelector('#rank-label').textContent = 'Could not load rankings. Change the period to retry.';
        }
    }
    function saveFilter(key, value) {
        const url = new URL(location.href);
        if (value) url.searchParams.set(key, value);
        else url.searchParams.delete(key);
        if (data.year) url.searchParams.set('year', data.year);
        history.replaceState(history.state, '', url);
    }
    root.addEventListener('change', event => {
        if (event.target.id === 'rank-period') {
            saveFilter('ranking', event.target.value === 'all' ? 'all' : '');
            refreshRank();
        } else if (event.target === period) {
            saveFilter('period', period.value === '0' ? '' : period.value);
            updateSeries();
            charts.forEach((chart,canvas) => {
                if (canvas.id !== 'departmentPieChart') {
                    chart.destroy();
                    charts.delete(canvas);
                }
            });
            render();
            if (root.querySelector('#rank-period')?.value === 'period') refreshRank();
        }
    });
    if (period) period.value = String(data.period);
    updateSeries();
    selectRank(history.state?.dashboardRank || 'vehicles');
    labelRank();
    const form = root.querySelector('.dash-controls form');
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
