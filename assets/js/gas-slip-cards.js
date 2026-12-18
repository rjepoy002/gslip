(() => {
  const grid = document.getElementById('gasSlipGrid');
  const body = grid?.tBodies[0];
  if (!body) return;

  const mobile = matchMedia('(max-width: 991.98px)');
  const collapsed = new WeakSet();
  const fuelSummaries = new WeakMap();
  const vehicleIcons = {'2-wheels': 'fa-motorcycle', trucks: 'fa-truck'};
  const vehicleOptions = new Map([...document.querySelectorAll('#vehicleTable tbody tr[data-id]')]
    .map(row => [row.dataset.id, row]));

  function list(row, selector) {
    try {
      const values = JSON.parse(row.querySelector(selector)?.value || '[]');
      return Array.isArray(values) ? values : [];
    } catch {
      return [];
    }
  }

  function write(row, selector, value) {
    const element = row.querySelector(selector);
    if (element && element.textContent !== value) element.textContent = value;
  }

  function renderFuel(row, fuel) {
    const summary = row.querySelector('[data-card-fuel]');
    const entries = fuel.map(entry => {
      const item = (window.APP_FUEL_ITEMS || []).find(option => String(option.id) === String(entry.id));
      return [item?.name || 'Unavailable fuel item', [String(entry.qty ?? ''), item?.unit].filter(Boolean).join(' ')];
    });
    const key = JSON.stringify(entries);
    if (fuelSummaries.get(summary) === key) return;
    fuelSummaries.set(summary, key);
    if (!entries.length) {
      summary.textContent = 'Configure fuel request';
      return;
    }
    summary.replaceChildren(...entries.map(([name, quantity]) => {
      const line = document.createElement('span');
      const amount = document.createElement('strong');
      line.className = 'gas-slip-fuel-line';
      amount.textContent = quantity;
      line.append(name, quantity ? ' — ' : '', amount);
      return line;
    }));
  }

  function renderSelection(row, selector, count, item, emptyLabel) {
    const button = row.querySelector(selector);
    const label = count ? `${count} ${item}${count === 1 ? '' : 's'}` : 'Add';
    write(button, '[data-selection-label]', label.replace('fuel request', 'request'));
    const icon = button.querySelector('.gas-slip-desktop-only i');
    icon.classList.toggle('fa-plus', !count);
    icon.classList.toggle(item === 'destination' ? 'fa-location-dot' : 'fa-gas-pump', Boolean(count));
    button.toggleAttribute('data-populated', count > 0);
    if (mobile.matches) button.removeAttribute('aria-label');
    else button.setAttribute('aria-label', count ? `Edit ${label}` : emptyLabel);
  }

  function render(row, index) {
    const toggle = row.querySelector('.gas-slip-card-toggle');
    if (!toggle) return;
    const requesterCell = row.querySelector('.gas-slip-requester-cell');
    const purposeCell = row.querySelector('.request-purpose-cell');
    // Match the DOM (and tab) order to the visible layout without copying controls.
    const [first, second] = mobile.matches ? [requesterCell, purposeCell] : [purposeCell, requesterCell];
    if (first.nextElementSibling !== second) row.insertBefore(first, second);

    const expanded = !mobile.matches || !collapsed.has(row);
    toggle.setAttribute('aria-expanded', String(expanded));
    row.toggleAttribute('data-card-collapsed', !expanded);
    const remove = row.querySelector('.remove-row');
    remove.setAttribute('aria-label', `Remove gas slip ${index + 1}`);
    write(row, '.gas-slip-card-number', String(index + 1).padStart(2, '0'));

    const requesterInput = row.querySelector('[name="requested_by[]"]');
    if (mobile.matches) requesterInput.placeholder = 'Enter full name';
    else requesterInput.placeholder = 'Enter name';
    const requester = requesterInput.value.trim();
    const purpose = row.querySelector('[name="purpose[]"]').value.trim();
    const vehicle = row.querySelector('.vehicle-display').value.trim();
    const option = vehicleOptions.get(row.querySelector('[name="vehicle_id[]"]').value);
    const category = option?.dataset.category || row.dataset.vehicleCategory;
    const icon = row.querySelector('[data-card-vehicle-icon]');
    icon.className = `fa-solid ${vehicleIcons[category] || 'fa-car'}`;
    const routes = list(row, '.destinations-data');
    const fuel = list(row, '.fuel-data');
    row.querySelector('.vehicle-display').title = vehicle;
    renderSelection(row, '.destination-cell button', routes.length, 'destination', 'Add destinations');
    renderSelection(row, '.fuel-btn', fuel.length, 'fuel request', 'Add fuel request');
    const routeNames = routes.map(route => route.name).filter(Boolean);
    const routeCount = routes.length ? `${routes.length} ${routes.length === 1 ? 'destination' : 'destinations'}` : '';
    // The destination picker displays the longest selected route, including for restored rows.
    const distance = routes.reduce((longest, route) => Math.max(longest, Number(route.km) || 0), 0);
    write(row, '[data-card-purpose]', purpose || 'Enter purpose...');
    row.querySelector('.gas-slip-purpose-preview').toggleAttribute('data-card-empty', !purpose);
    const [fallbackPlate, fallbackModel] = vehicle.split(' - ');
    const plate = option?.cells[1]?.textContent.trim() || fallbackPlate;
    const model = option ? [option.cells[2].textContent.trim(), option.cells[3].textContent.trim()].filter(Boolean).join(' ') : fallbackModel;
    write(row, '[data-card-vehicle]', plate || 'Select vehicle');
    write(row, '[data-card-vehicle-model]', model || '');
    write(row, '[data-card-route]', routeNames.join(' → ') || routeCount || 'Select destination');
    write(row, '[data-card-distance]', distance > 0 ? `${distance.toFixed(2)} km` : '');
    renderFuel(row, fuel);
    // Keep date-only values in the calendar day entered by the user.
    const date = row.querySelector('[name="validity_until[]"]').value;
    write(row, '[data-card-date]', date ? date.replace(/^\d{2}(\d{2})-(\d{2})-(\d{2})$/, '$2/$3/$1') : '—');
    write(row, '[data-card-plate]', plate || 'Vehicle');
    write(row, '[data-card-model]', model || '—');
    write(row, '[data-card-requester]', requester || 'Requester');
    write(row, '[data-card-note]', purpose || 'Purpose');
    const advance = row.querySelector('.transaction-type').value === 'advance';
    row.querySelector('[data-card-advance]').hidden = !advance;
    row.querySelector('.advance-fuel-badge').classList.toggle('d-none', !advance);
  }

  function refresh() {
    const count = body.rows.length;
    grid.closest('form')?.querySelectorAll('[data-slip-count]').forEach(label => {
      label.textContent = `${count} gas slip${count === 1 ? '' : 's'}`;
    });
    [...body.rows].forEach(render);
  }

  function expand(row) {
    if (!mobile.matches || !body.contains(row)) return;
    collapsed.delete(row);
    render(row, row.sectionRowIndex);
  }

  grid.addEventListener('click', event => {
    const toggle = event.target.closest('.gas-slip-card-toggle');
    if (!toggle) return;
    const row = toggle.closest('tr');
    if (collapsed.has(row)) expand(row);
    else {
      collapsed.add(row);
      render(row, row.sectionRowIndex);
    }
  });
  for (const eventName of ['input', 'change', 'gas-slip-editor-commit', 'gas-slip-transaction-change']) {
    body.addEventListener(eventName, event => {
      const row = event.target.closest('tr');
      if (!row) return;
      if (event.type === 'gas-slip-editor-commit') row.querySelector('.gas-slip-purpose-preview').removeAttribute('data-card-invalid');
      else event.target.removeAttribute('data-card-invalid');
      render(row, row.sectionRowIndex);
    });
  }
  // Hidden field value attributes and the existing count nodes change when
  // the selection modals and template loader commit a row.
  new MutationObserver(records => {
    for (const record of records) {
      if (record.type !== 'attributes' ||
          !record.target.matches('[name="vehicle_id[]"], .destinations-data, .fuel-data')) continue;
      const cell = record.target.closest('.vehicle-cell, .destination-cell, .fuel-cell');
      cell?.querySelector('button[data-card-invalid]')?.removeAttribute('data-card-invalid');
    }
    refresh();
  }).observe(body, {subtree: true, childList: true, attributes: true, attributeFilter: ['value']});
  mobile.addEventListener('change', refresh);
  refresh();

  window.gasSlipCards = {
    expand,
    loaded(rows) {
      rows.forEach(row => collapsed.add(row));
      refresh();
    },
    showErrors(row, fields) {
      row.querySelectorAll('[data-card-invalid]').forEach(field => field.removeAttribute('data-card-invalid'));
      if (!mobile.matches || !fields.length) return;
      fields.forEach(field => field.setAttribute('data-card-invalid', ''));
      expand(row);
    },
    added(row) {
      expand(row);
      if (mobile.matches) row.scrollIntoView({block: 'start'});
    },
    focus(field) {
      if (!mobile.matches || !field?.isConnected) return;
      expand(field.closest('tr'));
      field.focus();
      field.scrollIntoView({block: 'center'});
    }
  };
  grid.addEventListener('invalid', event => {
    if (!mobile.matches) return;
    event.target.setAttribute('data-card-invalid', '');
    expand(event.target.closest('tr'));
  }, true);
})();
