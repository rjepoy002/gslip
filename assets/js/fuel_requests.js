let activeFuelRow = null;
const fuelOptions = window.APP_FUEL_ITEMS || [];
const advanceWithdrawal = document.getElementById('advanceWithdrawal');

function fuelItem(id) {
  return fuelOptions.find(item => String(item.id) === String(id));
}

function isHistoricalContainerEntry(entry) {
  return String(entry.container).toLowerCase() === 'yes';
}

function isComputedFuel(item) {
  return ['diesel', 'unleaded'].includes(item?.name.toLowerCase());
}

function fuelVehicleCategory(row) {
  return (row.querySelector('.vehicle-category')?.value || row.dataset.vehicleCategory || '').trim().toLowerCase();
}

function compatibleFuel(row, item) {
  return item && !(fuelVehicleCategory(row) === '2-wheels' && item.name.toLowerCase() === 'diesel');
}

function normalFuelQuantity(row) {
  // Use the applied destinations, including routes restored from drafts and templates.
  const destinations = JSON.parse(row.querySelector('.destinations-data')?.value || '[]');
  const longest = destinations.reduce((best, route) => Number(route.km) > Number(best?.km || 0) ? route : best, null);
  const km = Number(longest?.km || 0);
  const allocation = Number(longest?.fuel_allocation || 0);
  const efficiency = Number(row.dataset.vehicleEfficiency || 0);
  const idling = Number(row.dataset.idlingRate || 0);
  if (Number(longest?.is_fixed_fuel) === 1) return allocation.toFixed(2);
  switch (fuelVehicleCategory(row)) {
    case '2-wheels':
      return allocation > 0 ? (allocation + (destinations.length - 1) * 0.6).toFixed(2) : '';
    case '4-wheels':
      return km > 0 && efficiency > 0 ? Math.ceil(km / efficiency).toFixed(2) : '';
    case 'trucks':
      return km > 0 && efficiency > 0 ? Math.ceil(idling * 6 + km / efficiency).toFixed(2) : '';
    default:
      return '';
  }
}

function recomputeFuelRequestsForRow(row) {
  if (!row || row.querySelector('.transaction-type')?.value === 'advance') return;
  const input = row.querySelector('.fuel-data');
  if (!input) return;
  const items = JSON.parse(input.value || '[]').filter(entry => {
    const item = fuelItem(entry.id);
    return isHistoricalContainerEntry(entry) || !item || compatibleFuel(row, item);
  });
  const quantity = normalFuelQuantity(row);
  for (const entry of items) {
    if (quantity && isComputedFuel(fuelItem(entry.id)) && !isHistoricalContainerEntry(entry)) {
      entry.qty = quantity;
    }
  }
  input.value = JSON.stringify(items);
  row.querySelector('.fuel-count').textContent = items.length;
}

function advanceFuelError(row, entries) {
  if (!entries.length) return 'Enter at least one fuel request.';
  const used = new Set();
  for (const entry of entries) {
    if (used.has(entry.id)) return 'Select each fuel item only once.';
    used.add(entry.id);
    if (isHistoricalContainerEntry(entry)) continue;
    if (!compatibleFuel(row, fuelItem(entry.id))) return 'Replace or remove the fuel item that is unavailable for this vehicle.';
    const qty = String(entry.qty).replace(/^\./, '0.');
    if (!/^[0-9]+(?:\.[0-9]{1,2})?$/.test(qty) || qty.length > 10 || Number(qty) <= 0) {
      return 'Enter a positive actual quantity with up to two decimal places and at most 10 characters.';
    }
  }
  return '';
}

function updateFuelSummary(row, count) {
  row.querySelector('.fuel-count').textContent = count;
  row.querySelector('.advance-fuel-badge')?.classList.toggle('d-none', row.querySelector('.transaction-type')?.value !== 'advance');
}

function showFuelError(message) {
  const alert = document.getElementById('fuelRequestError');
  alert.textContent = message;
  alert.classList.toggle('d-none', !message);
}

document.addEventListener('click', event => {
  const button = event.target.closest('.fuel-btn');
  if (!button) return;
  event.preventDefault();
  activeFuelRow = button.closest('tr');
  advanceWithdrawal.checked = activeFuelRow.querySelector('.transaction-type').value === 'advance';
  updateFuelModeHeadings();
  const tbody = document.getElementById('fuelRequestBody');
  tbody.replaceChildren();
  const saved = JSON.parse(activeFuelRow.querySelector('.fuel-data').value || '[]');
  showFuelError('');
  (saved.length ? saved : [{}]).forEach(addFuelRow);
  bootstrap.Modal.getOrCreateInstance(document.getElementById('fuelModal')).show();
});

document.getElementById('fuelModal')?.addEventListener('hidden.bs.modal', () => {
  activeFuelRow = null;
});

// Escape on a native picker option should close the menu before Bootstrap handles Escape.
document.getElementById('fuelRequestBody')?.addEventListener('keydown', event => {
  if (event.key === 'Escape' && event.target.matches('.fuel-select option')) {
    event.stopPropagation();
  }
});

function updateFuelModeHeadings() {
  document.getElementById('fuelQuantityHeading').textContent = advanceWithdrawal.checked ? 'Actual quantity' : 'Qty';
}

function setFuelQuantityState(tr, recalculate = false) {
  const item = fuelItem(tr.querySelector('.fuel-select').value);
  const qty = tr.querySelector('.fuel-qty');
  if (tr.dataset.historical === 'true') return;
  const manual = item && (advanceWithdrawal.checked || !isComputedFuel(item));
  qty.readOnly = !manual;
  qty.step = advanceWithdrawal.checked ? '0.01' : '1.00';
  qty.placeholder = advanceWithdrawal.checked ? 'Actual quantity' : '0.00';
  if (recalculate && item && !manual) qty.value = normalFuelQuantity(activeFuelRow);
}

function addFuelRow(data = {}) {
  const tr = document.createElement('tr');
  tr.innerHTML = `
    <td class="row-num text-center"></td>
    <td>
      <div class="fuel-choice">
        <select class="form-select form-select-sm fuel-select" aria-label="Fuel item"></select>
        <span class="fuel-choice-label" aria-hidden="true"></span>
      </div>
    </td>
    <td><input type="number" class="form-control form-control-sm fuel-qty" aria-label="Quantity"
               min="0" inputmode="decimal" readonly></td>
    <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger fuel-remove"
        title="Remove Fuel Row" aria-label="Remove Fuel Row"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></td>`;
  const select = tr.querySelector('.fuel-select');
  const qty = tr.querySelector('.fuel-qty');
  const historical = isHistoricalContainerEntry(data);
  select.add(new Option('— Select Fuel —', ''));
  for (const item of fuelOptions) {
    const compatible = compatibleFuel(activeFuelRow, item);
    if (compatible || String(item.id) === String(data.id)) {
      const option = new Option(`${item.name} (${item.unit})${compatible ? '' : ' — incompatible'}`, item.id);
      option.disabled = !compatible;
      select.add(option);
    }
  }
  if (data.id && !fuelItem(data.id)) {
    const option = new Option('Unavailable fuel item', data.id);
    option.disabled = true;
    select.add(option);
  }
  select.value = data.id || '';
  // The native select remains the only control. Its display label can wrap.
  const label = tr.querySelector('.fuel-choice-label');
  const describeSelection = () => { label.textContent = select.selectedOptions[0]?.textContent || ''; };
  describeSelection();
  if (historical) {
    tr.dataset.historical = 'true';
    select.disabled = true;
    qty.type = 'text';
    qty.readOnly = true;
    const note = document.createElement('small');
    note.textContent = 'Historical container entry preserved';
    qty.after(note);
  }
  qty.value = data.qty || '';
  setFuelQuantityState(tr);
  if (!historical && !advanceWithdrawal.checked && qty.readOnly && isComputedFuel(fuelItem(select.value))) {
    const computed = normalFuelQuantity(activeFuelRow);
    if (computed) qty.value = computed;
  }

  select.addEventListener('change', () => {
    describeSelection();
    qty.value = '';
    setFuelQuantityState(tr, true);
  });
  const remove = tr.querySelector('.fuel-remove');
  remove.disabled = historical;
  remove.addEventListener('click', () => {
    tr.remove();
    renumberFuelRows();
  });
  document.getElementById('fuelRequestBody').append(tr);
  renumberFuelRows();
}

function renumberFuelRows() {
  const cells = document.querySelectorAll('#fuelRequestBody .row-num');
  cells.forEach((cell, i) => { cell.textContent = i + 1; });
  const count = document.getElementById('fuelRowCount');
  if (count) count.textContent = cells.length + (cells.length === 1 ? ' fuel item' : ' fuel items');
}

advanceWithdrawal?.addEventListener('change', async () => {
  const owner = activeFuelRow;
  const rows = Array.from(document.querySelectorAll('#fuelRequestBody tr'));
  const computedRows = rows.filter(row => row.dataset.historical !== 'true' &&
    isComputedFuel(fuelItem(row.querySelector('.fuel-select').value)));
  if (!advanceWithdrawal.checked && computedRows.some(row => row.querySelector('.fuel-qty').value)) {
    advanceWithdrawal.checked = true;
    advanceWithdrawal.disabled = true;
    const apply = document.getElementById('saveFuelBtn');
    apply.disabled = true;
    try {
      const result = await Swal.fire({
        icon: 'warning',
        text: 'Switching to normal replaces the actual amounts for calculated fuel items.',
        showCancelButton: true,
        confirmButtonText: 'Switch to normal'
      });
      if (!result.isConfirmed || owner !== activeFuelRow) return;
      advanceWithdrawal.checked = false;
    } finally {
      advanceWithdrawal.disabled = false;
      apply.disabled = false;
    }
  }
  updateFuelModeHeadings();
  for (const row of computedRows) row.querySelector('.fuel-qty').value = '';
  rows.forEach(row => setFuelQuantityState(row, true));
  showFuelError('');
});

document.getElementById('saveFuelBtn')?.addEventListener('click', () => {
  if (!activeFuelRow?.isConnected) return;
  const rows = Array.from(document.querySelectorAll('#fuelRequestBody tr'), tr => ({
    id: tr.querySelector('.fuel-select').value,
    qty: tr.dataset.historical === 'true' ? tr.querySelector('.fuel-qty').value : tr.querySelector('.fuel-qty').value.trim(),
    container: tr.dataset.historical === 'true' ? 'yes' : 'no'
  })).filter(row => row.id || row.qty);

  const invalid = advanceWithdrawal.checked
    ? advanceFuelError(activeFuelRow, rows)
    : rows.some(row => !isHistoricalContainerEntry(row) && (!compatibleFuel(activeFuelRow, fuelItem(row.id)) || !Number.isFinite(Number(row.qty)) || Number(row.qty) <= 0)) ||
      new Set(rows.map(row => row.id)).size !== rows.length
      ? 'Select distinct compatible fuel items and enter a positive quantity for each.'
      : '';
  if (invalid) {
    showFuelError(invalid);
    return;
  }
  const type = activeFuelRow.querySelector('.transaction-type');
  const nextType = advanceWithdrawal.checked ? 'advance' : 'normal';
  if (type.value !== nextType) {
    type.value = nextType;
    activeFuelRow.dispatchEvent(new Event('gas-slip-transaction-change', {bubbles: true}));
  }
  activeFuelRow.querySelector('.fuel-data').value = JSON.stringify(rows);
  updateFuelSummary(activeFuelRow, rows.length);
  window.isDirty = true;
  bootstrap.Modal.getInstance(document.getElementById('fuelModal')).hide();
});

document.querySelectorAll('.fuel-cell').forEach(cell => {
  const row = cell.closest('tr');
  updateFuelSummary(row, JSON.parse(cell.querySelector('.fuel-data').value || '[]').length);
});
