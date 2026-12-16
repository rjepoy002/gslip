/* =========================================================
   GRID MODULE
   - Default dates
   - Excel-like date picker
   - Enter-key navigation
========================================================= */

document.addEventListener('DOMContentLoaded', function () {
  /* ===== Default Validity Until = Tomorrow ===== */
  const dateInputs = document.querySelectorAll(
    'input[type="date"][name="validity_until[]"]'
  );

  const tomorrow = new Date();
  tomorrow.setDate(tomorrow.getDate() + 1);

  const yyyy = tomorrow.getFullYear();
  const mm   = String(tomorrow.getMonth() + 1).padStart(2, '0');
  const dd   = String(tomorrow.getDate()).padStart(2, '0');
  const formatted = `${yyyy}-${mm}-${dd}`;

  dateInputs.forEach(input => {
    if (!input.value && input.closest('tr')?.querySelector('.transaction-type')?.value !== 'advance') {
      input.value = formatted;
    }
  });
});

const gasSlipDateSelector = '#gasSlipGrid input[name="validity_until[]"]';
const manilaDate = new Intl.DateTimeFormat('en-CA', {
  timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit'
});

function isAdvanceDateInput(input) {
  return input.closest('tr')?.querySelector('.transaction-type')?.value === 'advance';
}

function updateGasSlipDateRules(input) {
  const advance = isAdvanceDateInput(input);
  input.required = advance;
  if (advance) {
    const parts = Object.fromEntries(manilaDate.formatToParts().map(part => [part.type, part.value]));
    input.max = `${parts.year}-${parts.month}-${parts.day}`;
  } else {
    input.removeAttribute('max');
  }
  input.setCustomValidity(advance && input.validity.rangeOverflow
    ? 'Fuel claimed date cannot be later than today.' : '');
}

document.addEventListener('gas-slip-transaction-change', event => {
  const input = event.target.querySelector(gasSlipDateSelector);
  if (!input) return;
  // A validity date is not confirmation of when the fuel was claimed.
  if (isAdvanceDateInput(input)) input.value = '';
  updateGasSlipDateRules(input);
});

for (const name of ['focusin', 'input']) {
  document.addEventListener(name, event => {
    if (event.target.matches(gasSlipDateSelector)) updateGasSlipDateRules(event.target);
  });
}

/* =========================================================
   EXCEL-LIKE DATE PICKER
========================================================= */
document.addEventListener('mousedown', function (e) {
  const input = e.target.closest('input[type="date"]');
  if (!input) return;
  if (input.closest('#gasSlipGrid') && matchMedia('(max-width: 991.98px)').matches) return;

  e.preventDefault();
  input.focus({ preventScroll: true });

  if (typeof input.showPicker === 'function') {
    input.showPicker();
  }
});

// iOS WebKit may expose showPicker() without implementing it for date inputs.
const useNativeTouchDatePicker = /iPad|iPhone|iPod/.test(navigator.userAgent) ||
  (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

document.addEventListener('click', event => {
  const input = event.target;
  if (useNativeTouchDatePicker || !event.isTrusted || event.defaultPrevented ||
      !input.matches(gasSlipDateSelector) || input.type !== 'date' ||
      !matchMedia('(max-width: 991.98px)').matches || typeof input.showPicker !== 'function') return;

  try {
    input.showPicker();
    // A successful programmatic open replaces the native click action.
    event.preventDefault();
  } catch {
    // If the browser refuses the request, preserve its native click action.
  }
});

/* =========================================================
   ENTER KEY GRID NAVIGATION
========================================================= */
document.addEventListener('keydown', function (e) {
  const active = document.activeElement;

  /* 🚫 DO NOT INTERCEPT KEYS INSIDE MODALS */
  if (active && active.closest('.modal')) return;
  if (!active?.matches('input, select, textarea') || !active.closest('td')) return;

  if (e.key === 'Enter') {
    e.preventDefault();
    const td = active.closest('td');
    const tr = td.parentElement;
    const card = tr.closest('#gasSlipGrid') && matchMedia('(max-width: 991.98px)').matches;
    const selector = card ? 'td:not(.row-index) :is(input, select, textarea, button):not(.validity-date-help)'
      : 'td input, td select, td textarea';
    const cells = Array.from(tr.querySelectorAll(selector));
    if (card) {
      cells.slice(cells.indexOf(active) + 1).find(field => field.getClientRects().length)?.focus();
      return;
    }
    const index = cells.indexOf(active);
    if (cells[index + 1]) cells[index + 1].focus();
  }
});

/* Global Create Gas Slip propagation. Field/row identity is kept outside the
 * DOM so cloned rows cannot inherit another row's edit or confirmation state.
 */
(() => {
  const selector = '#gasSlipGrid tbody input[name="validity_until[]"], #gasSlipGrid tbody input[name="purpose[]"]';
  const fields = new WeakMap();
  const rowIds = new WeakMap();
  let pending = false;
  const stateFor = input => {
    if (!fields.has(input)) fields.set(input, {committed: input.value, edited: false, armed: false, version: 0});
    return fields.get(input);
  };
  const rowId = row => {
    if (!rowIds.has(row)) rowIds.set(row, Symbol('gas-slip-row'));
    return rowIds.get(row);
  };
  const rowsIn = body => Array.from(body.children).filter(row => row.tagName === 'TR');
  function initialize() {
    const grid = document.getElementById('gasSlipGrid');
    if (!grid) return;
    const seed = () => grid.querySelectorAll(selector).forEach(input => {
      if (!fields.has(input) && input.matches(gasSlipDateSelector)) updateGasSlipDateRules(input);
      stateFor(input); rowId(input.closest('tr'));
    });
    seed();
    // Add Row, template replacement and any supported insert path share this.
    new MutationObserver(seed).observe(grid, {childList: true, subtree: true});
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once: true});
  else initialize();

  function prepare(event) {
    const input = event.target;
    if (!input.matches(selector)) return;
    const state = stateFor(input);
    // A native date picker may return focus after its input event, before
    // change. Never replace the old committed value during that edit.
    if (!state.armed && !state.edited) state.committed = input.value;
    state.armed = true;
  }
  document.addEventListener('pointerdown', prepare, true);
  document.addEventListener('focusin', prepare);
  document.addEventListener('beforeinput', prepare);
  document.addEventListener('input', event => {
    const input = event.target;
    if (!input.matches(selector)) return;
    const state = stateFor(input);
    ++state.version;
    if (event.isTrusted || state.armed) state.edited = true;
    else if (!state.edited) state.committed = input.value;
  });

  async function commit(event) {
    const input = event.target;
    if (!input.matches(selector)) return;
    if (event.type === 'focusout' && input.name !== 'purpose[]') {
      const state = stateFor(input);
      if (!state.edited) state.armed = false;
      return;
    }
    const state = stateFor(input);
    const oldValue = event.type === 'gas-slip-editor-commit' ? event.detail.previous : state.committed;
    const newValue = input.value;
    const edited = state.edited || event.isTrusted || event.type === 'gas-slip-editor-commit';
    state.committed = newValue;
    state.edited = false;
    state.armed = false;
    if (!edited || oldValue === newValue || !newValue.trim() || !input.checkValidity()) return;
    ++state.version;
    const version = state.version;
    const row = input.closest('tr');
    const isDate = input.matches(gasSlipDateSelector);
    if (isDate && isAdvanceDateInput(input)) return;
    const body = row.parentElement;
    const rows = rowsIn(body);
    const index = rows.indexOf(row);
    if (index < 0 || index === rows.length - 1 || pending || typeof Swal === 'undefined') return;
    const sourceId = rowId(row);
    const targets = rows.slice(index + 1).map(next => {
      const field = Array.from(next.querySelectorAll('input')).find(candidate => candidate.name === input.name);
      return field && !(isDate && isAdvanceDateInput(field))
        ? {row: next, id: rowId(next), field, value: field.value, version: stateFor(field).version} : null;
    }).filter(Boolean);
    if (!targets.length) return;
    pending = true;
    try {
      const result = await Swal.fire({
        icon: 'question',
        title: 'Apply to All Below?',
        text: isDate
          ? 'Apply this Validity Until date to all normal rows below this row?'
          : 'Apply this Purpose to all rows below this row?',
        showCancelButton: true,
        cancelButtonText: 'No, Keep Individual',
        confirmButtonText: 'Apply to All Below',
        focusCancel: true
      });
      const currentRows = rowsIn(body);
      if (!result.isConfirmed || !row.isConnected || row.parentElement !== body || rowId(row) !== sourceId ||
          state.version !== version || input.value !== newValue || currentRows.length !== rows.length ||
          rows.some((original, position) => currentRows[position] !== original) ||
          (isDate && isAdvanceDateInput(input)) ||
          targets.some(target => !target.field.isConnected || rowId(target.row) !== target.id ||
            (isDate && isAdvanceDateInput(target.field)) ||
            target.field.value !== target.value || stateFor(target.field).version !== target.version)) return;
      for (const target of targets) {
        target.field.value = newValue;
        const targetState = stateFor(target.field);
        targetState.committed = newValue;
        targetState.edited = false;
        targetState.armed = false;
        // Notify existing dirty-state listeners without recursive change prompts.
        target.field.dispatchEvent(new Event('input', {bubbles: true}));
      }
    } finally {
      pending = false;
    }
  }
  document.addEventListener('change', commit);
  document.addEventListener('focusout', commit);
  document.addEventListener('gas-slip-editor-commit', commit);
})();
