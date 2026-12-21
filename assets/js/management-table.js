function setupManagementTable(table, addButton, sortSelect, searchLabel) {
    // Keep DataTables as the sole source of search, ordering and paging state.
    const toolbar = $(table.table().container()).find('.management-tools');
    toolbar.find('input[type="search"]').attr('aria-label', searchLabel)
        .before('<i class="fas fa-search" aria-hidden="true"></i>');
    toolbar.find('.dataTables_filter').after($(addButton));
    const sort = $(sortSelect).appendTo(toolbar);
    table.columns().every(function () {
        const label = this.header().textContent.trim();
        for (const direction of ['asc', 'desc']) {
            sort.append(new Option(label + (direction === 'asc' ? ' \u2191' : ' \u2193'), this.index() + ':' + direction));
        }
    });
    function syncSort() {
        sort.val(table.order()[0].slice(0, 2).join(':'));
    }
    syncSort();
    table.on('order.dt', syncSort);
    sort.on('change', function () {
        const [column, direction] = this.value.split(':');
        table.order([Number(column), direction]).draw();
    });
}
