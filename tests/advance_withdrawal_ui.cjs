const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const { pathToFileURL } = require('node:url');

const root = path.join(__dirname, '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const create = read('create_gas_slip.php');
const form = create.slice(create.indexOf('<main '), create.indexOf('<script src="assets/js/bootstrap.bundle'))
  .replace(/<\?[\s\S]*?\?>/g, '');
const rowHandlers = create.slice(create.indexOf("  document.getElementById('btnAddRow')"), create.lastIndexOf('</script>'));
const submitHandlers = create.slice(create.indexOf('  const form ='), create.indexOf("  document.getElementById('btnAddRow')"))
  .replace(/<\?=[\s\S]*?\?>/g, expression => expression.includes('$assignedRecommenderIsValid') ? 'true' : '[]');
const chrome = process.env.GSLIP_CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const work = fs.mkdtempSync(path.join(os.tmpdir(), 'gslip-advance-ui-'));

const scenarios = [
  { vehicle: ['4-wheels', 10, 0], routes: [[49, 3.5, 0]], quantity: '5.00' },
  { vehicle: ['2-wheels', 10, 0], routes: [[49, 3.5, 0], [10, 2, 0]], quantity: '4.10' },
  { vehicle: ['trucks', 10, 1.25], routes: [[49, 3.5, 0]], quantity: '13.00' },
  { vehicle: ['4-wheels', 10, 0], routes: [[49, 3.5, 1], [10, 2, 0]], quantity: '3.50' },
  { vehicle: ['4-wheels', 10, 0], routes: [[49, 3.5, 1], [49, 2, 1]], quantity: '3.50' },
];

const php = spawnSync('php', ['-r', `
    require 'includes/gas_slip_fuel_validation.php';
    $scenarios = json_decode(stream_get_contents(STDIN), true);
    foreach ($scenarios as $scenario) {
        $vehicle = array_combine(['category', 'km_per_liter', 'idling_rate'], $scenario['vehicle']);
        $routes = array_map(fn($route) => array_combine(['distance_km', 'fuel_allocation', 'is_fixed_fuel'], $route), $scenario['routes']);
        echo gasSlipNormalQuantity($vehicle, $routes), PHP_EOL;
    }
`], { cwd: root, input: JSON.stringify(scenarios), encoding: 'utf8' });
assert.equal(php.status, 0, php.stderr);
assert.deepEqual(php.stdout.trim().split(/\r?\n/), scenarios.map(scenario => scenario.quantity));

try {
  const fixture = `<!doctype html><meta charset="utf-8">${form}
<script>
window.APP_FUEL_ITEMS = [{id: 1, name: 'Diesel', unit: 'L', container: true},
  {id: 2, name: 'Unleaded', unit: 'L', container: true}, {id: 3, name: 'Coolant', unit: 'L', container: false}];
window.bootstrap = {Modal: {
  getOrCreateInstance: () => ({show() {}}),
  getInstance: modal => ({hide() { modal.dispatchEvent(new Event('hidden.bs.modal')); }})
}};
window.Swal = {fire: async () => ({isConfirmed: true})};
</script>
<script>${read('assets/js/grid.js')}</script>
<script>${read('assets/js/fuel_requests.js')}</script>
<script>${read('assets/js/vehicles.js')}</script>
<script>${submitHandlers}
${rowHandlers}</script>
<script>
const assert = (ok, name) => { if (!ok) throw new Error(name); };
const rows = () => document.querySelectorAll('#gasSlipGrid tbody tr');
const type = row => row.querySelector('.transaction-type').value;
const fuel = row => JSON.parse(row.querySelector('.fuel-data').value || '[]');
const dateField = row => row.querySelector('[name="validity_until[]"]');
const enterDate = (row, value) => {
  dateField(row).value = value;
  dateField(row).dispatchEvent(new Event('input', {bubbles: true}));
};
const qty = () => document.querySelector('.fuel-qty');
const noContainerControls = () =>
  !document.querySelector('#fuelContainerHeading, #fuelRequestBody input[type="checkbox"]') &&
  [...document.querySelectorAll('#fuelRequestBody tr')].every(row => row.cells.length === 4);
const check = document.querySelector('#advanceWithdrawal');
const apply = () => document.querySelector('#saveFuelBtn').click();
const open = row => row.querySelector('.fuel-btn').click();
const close = () => bootstrap.Modal.getInstance(document.querySelector('#fuelModal')).hide();
const toggle = value => { check.checked = value; check.dispatchEvent(new Event('change')); };
const setVehicle = (row, category, efficiency, idling) => {
  row.querySelector('.vehicle-category').value = category;
  row.dataset.vehicleCategory = category;
  row.dataset.vehicleEfficiency = String(efficiency);
  row.dataset.idlingRate = String(idling);
};
const setRoutes = (row, routes) => {
  row.querySelector('.destinations-data').value = JSON.stringify(routes.map(([km, fuel_allocation, is_fixed_fuel]) =>
    ({km, fuel_allocation, is_fixed_fuel})));
};
document.querySelector('.transaction-type').value = 'normal';
(async () => {
  const first = rows()[0];
  enterDate(first, '2099-06-01');
  for (const scenario of ${JSON.stringify(scenarios)}) {
    setVehicle(first, ...scenario.vehicle);
    setRoutes(first, scenario.routes);
    assert(normalFuelQuantity(first) === scenario.quantity, 'JS formula parity');
  }
  setVehicle(first, '4-wheels', 10, 0);
  setRoutes(first, [[49, 3.5, 0]]);
  open(first);
  assert(!check.checked && noContainerControls(), 'Normal mode has no container column');
  const select = document.querySelector('.fuel-select');
  select.value = '1'; select.dispatchEvent(new Event('change'));
  assert(qty().readOnly && qty().value === '5.00', 'Normal computes and locks quantity');
  toggle(true);
  assert(noContainerControls() &&
    !qty().readOnly && qty().value === '', 'Advance hides container, releases quantity width and enables actual quantity');
  qty().value = '12.75';
  addFuelRow({id: 3, qty: '1.25'});
  addFuelRow();
  document.querySelector('#fuelRequestBody tr:last-child .fuel-remove').click();
  assert(noContainerControls() && document.querySelectorAll('#fuelRequestBody tr').length === 2,
    'Adding and removing fuel rows retains four columns');
  apply();
  assert(type(first) === 'advance' && fuel(first).length === 2 && fuel(first).every(entry => entry.container === 'no'),
    'Advance Apply stores container no for all new entries');
  assert(!first.querySelector('.advance-fuel-badge').classList.contains('d-none'), 'Advance indicator is visible');
  assert(dateField(first).value === '' && !dateField(first).checkValidity(), 'Switching clears the unconfirmed future default');
  enterDate(first, '2099-06-01');
  assert(dateField(first).validationMessage === 'Fuel claimed date cannot be later than today.', 'Future claimed date is invalid');
  enterDate(first, '2020-02-29');
  assert(dateField(first).checkValidity(), 'Past calendar date is accepted');

  document.querySelector('#btnAddRow').click();
  document.querySelector('#btnAddRow').click();
  const second = rows()[1];
  const normalDate = dateField(second).value;
  assert(rows().length === 3 && type(second) === 'normal' && fuel(second).length === 0, 'New rows do not inherit advance data');
  assert(normalDate && !dateField(second).max && !dateField(second).required, 'New normal row retains its default and normal constraints');

  activeVehicleRow = first;
  selectVehicleFromModal({dataset: {idlingRate: '0'}}, 3, 'TEST', 'Brand', 'Model', '12', '2-wheels');
  assert(fuel(first)[0].qty === '12.75' && advanceFuelError(first, fuel(first)), 'Vehicle change preserves and flags incompatible actual quantity');
  setVehicle(first, '4-wheels', 10, 0);
  setRoutes(first, [[91, 8, 1]]);
  recomputeFuelRequestsForRow(first);
  assert(fuel(first)[0].qty === '12.75', 'Route recalculation preserves actual quantity');

  open(first);
  assert(check.checked && noContainerControls() && qty().value === '12.75', 'Advance modal restores quantity');
  qty().value = '40';
  close();
  assert(fuel(first)[0].qty === '12.75' && dateField(first).value === '2020-02-29' && dateField(first).max,
    'Cancel discards unapplied amount and preserves the date rules');
  open(first);
  toggle(false);
  await Promise.resolve();
  assert(noContainerControls() && qty().readOnly && qty().value === '8.00', 'Normal restores computed readonly without a container column');
  apply();
  assert(type(first) === 'normal' && fuel(first)[1].qty === '1.25', 'Manual exception stays intact');
  assert(!dateField(first).max && !dateField(first).required, 'Switching back restores normal date constraints');

  setVehicle(second, '4-wheels', 10, 0);
  setRoutes(second, [[49, 3.5, 0]]);
  open(second);
  toggle(true);
  const nextSelect = document.querySelector('.fuel-select');
  nextSelect.value = '2'; nextSelect.dispatchEvent(new Event('change'));
  qty().value = '2.50';
  apply();
  assert(dateField(second).value === '' && dateField(first).value === '2020-02-29', 'Applying Advance only clears the affected date');
  enterDate(second, dateField(second).max);
  assert(dateField(second).checkValidity(), 'Today is an accepted claimed date');
  rows()[2].querySelector('.remove-row').click();
  assert(rows().length === 2 && type(first) === 'normal' && type(second) === 'advance' &&
    fuel(second)[0].qty === '2.50' && second.querySelector('.row-number').textContent === '2',
    'Rows retain independent amounts through removal and renumbering');
  const oldFuel = [{id: '2', qty: '2.50', container: 'Yes'}];
  second.querySelector('.fuel-data').value = JSON.stringify(oldFuel);
  open(second);
  assert(noContainerControls() && qty().value === '2.50' && qty().readOnly &&
    document.querySelector('.fuel-remove').disabled, 'Historical Advance item stays read-only with no container controls');
  close();
  assert(fuel(second)[0].container === 'Yes', 'Cancel preserves the historical draft');
  open(second);
  toggle(false);
  assert(qty().value === '2.50' && qty().readOnly && noContainerControls(), 'Normal mode preserves historical quantity');
  toggle(true);
  apply();
  assert(fuel(second)[0].container === 'yes' && fuel(second)[0].qty === '2.50',
    'Apply preserves the historical designation and actual amount');

  for (const row of rows()) {
    row.querySelector('[name="vehicle_id[]"]').value = '1';
    row.querySelector('[name="purpose[]"]').value = 'Fixture';
    row.querySelector('[name="requested_by[]"]').value = 'Tester';
  }
  let approvals = 0, lookups = 0, submissions = 0;
  Swal.fire = async () => { approvals++; return {isConfirmed: true}; };
  const fixtureForm = document.querySelector('#gasSlipForm');
  window.fetch = async url => {
    if (url === fixtureForm.action) {
      submissions++;
      return new Promise(() => {}); // Keep the save in flight for the next submit.
    }
    lookups++;
    return {json: async () => ({success: true, duplicate: false})};
  };
  fixtureForm.dispatchEvent(new Event('submit', {cancelable: true}));
  fixtureForm.dispatchEvent(new Event('submit', {cancelable: true}));
  await new Promise(resolve => setTimeout(resolve, 0));
  fixtureForm.dispatchEvent(new Event('submit', {cancelable: true}));
  assert(approvals === 1 && lookups === 1 && submissions === 1, 'Duplicate submit prevented while confirmation and request are active');
  document.body.dataset.testResult = 'passed';
})().catch(error => { document.body.dataset.testResult = error.message; });
</script>`;

  const url = file => pathToFileURL(path.join(root, file)).href;
  const modalFixture = `<!doctype html><meta charset="utf-8">
<link rel="stylesheet" href="${url('assets/css/bootstrap.min.css')}">
<link rel="stylesheet" href="${url('assets/css/style.css')}">
<link rel="stylesheet" href="${url('assets/fontawesome/css/all.min.css')}">
<style>#fuelModal .modal-dialog { max-width: 360px; }</style>
${form}
<script src="${url('assets/js/bootstrap.bundle.min.js')}"></script>
<script>
window.APP_FUEL_ITEMS = [{id: 1, name: 'Diesel', unit: 'L'}];
window.Swal = {fire: async () => ({isConfirmed: true})};
</script>
<script src="${url('assets/js/fuel_requests.js')}"></script>
<script>
const assert = (ok, name) => { if (!ok) throw new Error(name); };
const modal = document.querySelector('#fuelModal');
const card = modal.querySelector('.advance-withdrawal-card');
const toggle = card.querySelector('#advanceWithdrawal');
const row = document.querySelector('#gasSlipGrid tbody tr');
const finish = event => new Promise(resolve => modal.addEventListener(event, resolve, {once: true}));
const sleep = () => new Promise(resolve => setTimeout(resolve, 200));
const clickAndWait = async (selector, event) => {
  const done = finish(event);
  document.querySelector(selector).click();
  await done;
};
const visible = selector => getComputedStyle(card.querySelector(selector)).display !== 'none';
const persistedType = () => row.querySelector('.transaction-type').value;
let changes = 0;
toggle.addEventListener('change', () => changes++);

(async () => {
  const themeColors = [];
  for (const dark of [false, true]) {
    document.body.classList.toggle('dark-mode', dark);
    row.querySelector('.transaction-type').value = 'normal';
    row.querySelector('.fuel-data').value = '[]';
    await clickAndWait('.fuel-btn', 'shown.bs.modal');
    await sleep();
    const offBackground = getComputedStyle(card).backgroundColor;
    const offBorder = getComputedStyle(card).borderColor;
    const offTrack = getComputedStyle(toggle).backgroundColor;
    themeColors.push(offBackground);
    assert(modal.classList.contains('show') && !toggle.checked, 'Bootstrap shows modal with switch off');
    assert(toggle.getAttribute('role') === 'switch' && toggle.tabIndex === 0, 'Switch is in keyboard tab order');
    toggle.focus();
    assert(document.activeElement === toggle && getComputedStyle(toggle).outlineStyle === 'solid',
      'Keyboard focus has a visible outline');
    const helper = card.querySelector('#advanceWithdrawalHelp');
    assert(card.scrollWidth <= card.clientWidth && helper.getBoundingClientRect().right < toggle.getBoundingClientRect().left,
      'Switch stays to the right of wrapped text in a narrow modal');
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
      assert(getComputedStyle(card).transitionDuration === '0s' && getComputedStyle(toggle).transitionDuration === '0s',
        'Reduced motion removes card and switch transitions');
    }
    assert(visible('.advance-withdrawal-off') && !visible('.advance-withdrawal-on'), 'Off helper is visible');
    assert(getComputedStyle(card.querySelector('.advance-withdrawal-icon'), '::before').content !== 'none', 'Fuel icon renders');

    const before = changes;
    card.querySelector('.advance-withdrawal-icon').click();
    assert(toggle.checked && changes === before + 1, 'Card icon click activates the native switch once');
    await sleep();
    assert(visible('.advance-withdrawal-on') && !visible('.advance-withdrawal-off'), 'On helper is visible');
    assert(getComputedStyle(card).backgroundColor !== offBackground && getComputedStyle(card).borderColor !== offBorder &&
      getComputedStyle(toggle).backgroundColor !== offTrack, 'On state changes surface, border and track');
    toggle.click();
    assert(!toggle.checked && changes === before + 2, 'Switch click changes state once');
    card.querySelector('#advanceWithdrawalHelp').click();
    assert(toggle.checked && changes === before + 3, 'Helper click changes state once');

    const dismissed = finish('hidden.bs.modal');
    toggle.dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape', bubbles: true}));
    await dismissed;
    assert(persistedType() === 'normal', 'Bootstrap Escape discards unapplied switch state');

    await clickAndWait('.fuel-btn', 'shown.bs.modal');
    assert(!toggle.checked, 'Reopen restores applied state after Escape');
    card.querySelector('#advanceWithdrawalLabel').click();
    const item = modal.querySelector('.fuel-select');
    item.value = '1';
    item.dispatchEvent(new Event('change'));
    const quantity = modal.querySelector('.fuel-qty');
    assert(!quantity.readOnly, 'Advance quantity remains editable');
    quantity.value = '2.75';
    await clickAndWait('#saveFuelBtn', 'hidden.bs.modal');
    assert(persistedType() === 'advance', 'Apply commits Advance mode');
    await clickAndWait('.fuel-btn', 'shown.bs.modal');
    assert(toggle.checked && modal.querySelector('.fuel-qty').value === '2.75', 'Reopen restores saved switch and quantity');
    await clickAndWait('#fuelModal .modal-footer [data-bs-dismiss="modal"]', 'hidden.bs.modal');
  }
  assert(themeColors[0] !== themeColors[1], 'Dark mode applies its own card colors');
  document.body.dataset.testResult = 'passed';
})().catch(error => { document.body.dataset.testResult = error.message; });
</script>`;

  for (const [name, content, flags = []] of [
    ['fuel-regression', fixture], ['toggle-modal', modalFixture],
    ['toggle-reduced-motion', modalFixture, ['--force-prefers-reduced-motion']]
  ]) {
    const html = path.join(work, name + '.html');
    fs.writeFileSync(html, content);
    const run = spawnSync(chrome, ['--headless=new', '--disable-background-networking', '--no-first-run',
      ...flags, '--virtual-time-budget=12000', '--user-data-dir=' + path.join(work, 'profile'), '--dump-dom', html],
    { encoding: 'utf8', timeout: 25000, maxBuffer: 8 * 1024 * 1024, windowsHide: true });
    assert.equal(run.status, 0, run.error?.message || run.stderr);
    assert.equal(run.stdout.match(/<body[^>]+data-test-result="([^"]+)"/)?.[1], 'passed', name);
  }
  console.log('Advance Withdrawal regression, PHP/JS parity and light/dark Bootstrap modal fixtures passed.');
} finally {
  const tempRoot = path.resolve(os.tmpdir()) + path.sep;
  const absoluteWork = path.resolve(work);
  if (absoluteWork.startsWith(tempRoot) && path.basename(absoluteWork).startsWith('gslip-advance-ui-')) {
    fs.rmSync(absoluteWork, { recursive: true, force: true, maxRetries: 4, retryDelay: 200 });
  }
}
