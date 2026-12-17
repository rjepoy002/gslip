(() => {
    const modal = document.getElementById('filterModal');
    if (!modal || modal.dataset.initialized) return;
    modal.dataset.initialized = 'true';
    const form = modal.querySelector('form');
    const {search, date_from: from, date_to: to, print_status: status} = form.elements;
    const clear = modal.querySelector('#clearApprovedSlipsSearch');
    const presets = [...modal.querySelectorAll('[data-range]')];

    function ranges() {
        // Use the server's calendar day, even for browsers outside the configured zone.
        const today = new Intl.DateTimeFormat('sv-SE', {timeZone: form.dataset.timezone}).format(new Date());
        const [year, month, day] = today.split('-').map(Number);
        const date = (d, m = month) => new Date(Date.UTC(year, m - 1, d)).toISOString().slice(0, 10);
        const monday = day - (new Date(date(day)).getUTCDay() + 6) % 7;
        return {any: ['', ''], today: [today, today], week: [date(monday), date(monday + 6)],
            month: [date(1), date(0, month + 1)]};
    }

    function sync(range) {
        clear.hidden = !search.value;
        presets.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.range === range)));
        to.setCustomValidity(to.value && from.value > to.value ? 'To must be on or after From.' : '');
    }

    function restore() {
        form.reset();
        const options = ranges();
        sync(Object.keys(options).find(key => {
            const [start, end] = options[key];
            return from.value === start && to.value === end;
        }));
    }

    function fitViewport() {
        const viewport = window.visualViewport;
        if (!viewport) return;
        modal.style.setProperty('--sheet-height', viewport.height + 'px');
        modal.style.setProperty('--sheet-top', viewport.offsetTop + 'px');
    }

    modal.addEventListener('show.bs.modal', () => {
        restore();
        fitViewport();
        window.visualViewport?.addEventListener('resize', fitViewport);
        window.visualViewport?.addEventListener('scroll', fitViewport);
    });
    modal.addEventListener('hidden.bs.modal', () => {
        window.visualViewport?.removeEventListener('resize', fitViewport);
        window.visualViewport?.removeEventListener('scroll', fitViewport);
        restore();
    });
    search.oninput = () => { clear.hidden = !search.value; };
    clear.onclick = () => { search.value = ''; clear.hidden = true; search.focus(); };
    for (const field of [from, to]) {
        field.oninput = () => sync();
        field.onclick = () => {
            try { field.showPicker?.(); } catch { /* Native calendar indicator remains available. */ }
        };
    }
    presets.forEach(button => button.onclick = () => {
        const key = button.dataset.range;
        [from.value, to.value] = ranges()[key];
        sync(key);
    });
    modal.querySelector('#resetApprovedFilters').onclick = () => {
        search.value = from.value = to.value = '';
        status.value = 'all';
        sync('any');
    };
    document.querySelectorAll('[data-remove-filter]').forEach(button => button.onclick = () => {
        restore();
        switch (button.dataset.removeFilter) {
            case 'search': search.value = ''; break;
            case 'status': status.value = 'all'; break;
            case 'dates': from.value = to.value = ''; break;
        }
        form.requestSubmit();
    });
})();
