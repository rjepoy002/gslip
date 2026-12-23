// Render the production form with synthetic rows. Browser tests do not submit records.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require(process.env.GSLIP_UI_PLAYWRIGHT || 'playwright');
const root = path.resolve(__dirname, '..');
const php = fs.readFileSync(path.join(root, 'create_gas_slip.php'), 'utf8');
const fragment = php.slice(php.indexOf('<div class="app-content">'), php.indexOf('<script src="assets/js/bootstrap.bundle'));
const markup = execFileSync('php', [], {cwd: root, encoding: 'utf8', input: `<?php
  function authCsrf() { return 'fixture'; }
  $editMode = true; $templateId = 0; $templates = [['id'=>4,'template_name'=>'Test template']];
  $gasSlip = ['id'=>1, 'purpose'=>'Draft purpose',
    'requested_by'=>'Mixed Case ?ame', 'vehicle_id'=>1, 'plate_no'=>'ABC', 'brand'=>'Fixture', 'model'=>'Vehicle',
    'category'=>'4-wheels'];
  $vehicle_options = [['id'=>1,'plate_no'=>'ABC','brand'=>'Fixture','model'=>'Vehicle',
    'category'=>'4-wheels','ownership'=>'coop-owned','idling_rate'=>0,'km_per_liter'=>10]];
  $vehicle_options[] = ['id'=>2,'plate_no'=>'040304','brand'=>'Suzuki','model'=>'Crossover',
    'category'=>'2-wheels','ownership'=>'private','idling_rate'=>0,'km_per_liter'=>'30.00'];
  for ($i = 3; $i <= 17; $i++) {
    $vehicle_options[] = ['id'=>$i,'plate_no'=>'TEST'.$i,'brand'=>'Isuzu','model'=>'Utility Truck',
      'category'=>'trucks','ownership'=>'coop-owned','idling_rate'=>1,'km_per_liter'=>7];
  }
  ?>${fragment}`});
const rowHandlers = php.slice(php.indexOf("  document.getElementById('btnAddRow')"), php.lastIndexOf('</script>'));
const submitHandlers = php.slice(php.indexOf('  const form ='), php.indexOf("  document.getElementById('btnAddRow')"))
  .replace(/<\?=[\s\S]*?\?>/g, expression => expression.includes('$assignedRecommenderIsValid') ? 'true' : '[]');

async function open(browser, width, options = {}) {
  const mobile = width < 992;
  const page = await browser.newPage({viewport: {width, height: 800}, isMobile: mobile, hasTouch: mobile, ...options});
  await page.setContent('<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">' +
    '<body class="gas-slip-create"><aside class="app-sidebar"></aside>' + markup);
  for (const name of ['bootstrap.min.css', 'style.css', 'mobile.css']) {
    await page.addStyleTag({path: path.join(root, 'assets/css', name)});
  }
  const fontAwesome = fs.readFileSync(path.join(root, 'assets/fontawesome/css/all.min.css'), 'utf8');
  await page.addStyleTag({content: fontAwesome.replace(/\.\.\/webfonts\/([^)'"]+\.woff2)/g, (_, file) =>
    'data:font/woff2;base64,' + fs.readFileSync(path.join(root, 'assets/fontawesome/webfonts', file)).toString('base64'))});
  await page.evaluate(() => document.fonts.ready);
  await page.evaluate(() => {
    window.prompts = [];
    document.addEventListener('shown.bs.modal', event => { event.target.dataset.fixtureShown = 'true'; });
    document.addEventListener('hide.bs.modal', event => { delete event.target.dataset.fixtureShown; });
    window.APP = {USER_ORIGIN: 'Fixture', USER_ORIGIN_NAME: 'Fixture Main Office'};
    window.APP_FUEL_ITEMS = [{id: 1, name: 'Diesel', unit: 'L'}, {id: 3, name: 'Coolant', unit: 'bottle'}];
    window.fetch = async (url, options) => {
      if (url.includes('check_duplicate')) return {json: async () => ({success: true, duplicate: false})};
      if (url.includes('save_template')) {
        window.savedTemplate = JSON.parse(options.body);
        return {text: async () => '{"success":true}'};
      }
      return {ok: true, json: async () => ({destinations: [
        {route_id: 7, route_code: 'R-007', name: 'Supply depot', km: 27, fuel_allocation: 4, is_fixed_fuel: 0},
        {route_id: 8, route_code: 'R-008', name: 'North distribution and equipment storage facility', km: 42.5, fuel_allocation: 5, is_fixed_fuel: 0},
        {route_id: 9, route_code: null, name: 'Full Tank', km: 0, fuel_allocation: 30, is_fixed_fuel: 1}
      ]})};
    };
    window.Swal = {fire: options => {
      prompts.push(options);
      if (options.customClass?.popup === 'slip-validation') options.preConfirm();
      if (options.didClose) queueMicrotask(options.didClose);
      return Promise.resolve({isConfirmed: window.copyBelow === true});
    }};
  });
  for (const name of ['bootstrap.bundle.min.js', 'app-ui.js', 'mobile-layout.js', 'grid.js', 'gas-slip-cards.js', 'gas-slip-picker-layout.js', 'request-details.js', 'destinations.js', 'fuel_requests.js', 'vehicles.js', 'templates.js']) {
    await page.addScriptTag({path: path.join(root, 'assets/js', name)});
  }
  await page.addScriptTag({content: rowHandlers});
  await page.addScriptTag({content: submitHandlers});
  await page.addScriptTag({path: path.join(root, 'assets/js/template_loader.js')});
  await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));
  await page.waitForTimeout(400);
  return page;
}

const purposes = page => page.locator('[name="purpose[]"]').evaluateAll(fields => fields.map(field => field.value));
const promptCount = page => page.evaluate(() => prompts.length);
const screenshotDir = process.env.GSLIP_REQUEST_DETAILS_SCREENSHOTS;

async function checkDesktopGrid(page) {
  const grid = page.locator('#gasSlipGrid');
  const rows = grid.locator('tbody tr');
  const counts = page.locator('[data-slip-count]');
  assert.deepEqual(await counts.allTextContents(), ['1 gas slip']);
  assert.equal(await grid.locator('thead tr').count(), 1);
  assert.equal(await grid.locator('thead th').count(), 7);
  assert.ok(await counts.isVisible());
  assert.equal(await grid.locator('tbody td').evaluateAll(cells => cells.every(cell =>
    getComputedStyle(cell).borderLeftWidth === '0px' && getComputedStyle(cell).borderRightWidth === '0px')), true);
  assert.equal(await rows.first().locator('.fuel-btn').getAttribute('aria-label'), 'Add fuel request');
  assert.equal(await rows.first().locator('.destination-cell button').getAttribute('aria-label'), 'Add destinations');
  const labels = rows.first().locator('[data-selection-label]');
  assert.deepEqual(await labels.allTextContents(), ['Add', 'Add']);
  await rows.first().evaluate(row => {
    row.querySelector('.destinations-data').value = '[{"km":27}]';
    row.querySelector('.fuel-data').value = '[{"id":1,"qty":3},{"id":3,"qty":1}]';
    row.querySelector('.transaction-type').value = 'advance';
    row.querySelector('.vehicle-display').value = 'Long vehicle '.repeat(30);
    row.querySelector('[name="requested_by[]"]').value = 'Long name '.repeat(30);
  });
  assert.deepEqual(await labels.allTextContents(), ['1 destination', '2 requests']);
  assert.equal(await rows.first().locator('.fuel-btn').getAttribute('aria-label'), 'Edit 2 fuel requests');
  assert.ok(await rows.first().locator('.advance-fuel-badge').isVisible());
  await page.click('#btnAddRow');
  assert.deepEqual(await rows.last().locator('[data-selection-label]').allTextContents(), ['Add', 'Add']);
  assert.ok(!await rows.last().locator('.advance-fuel-badge').isVisible());
  await rows.first().evaluate(row => {
    row.querySelector('.destinations-data').value = '[]';
    row.querySelector('.fuel-data').value = '[]';
    row.querySelector('.transaction-type').value = 'normal';
  });
  assert.deepEqual(await labels.allTextContents(), ['Add', 'Add']);
  assert.ok(!await rows.first().locator('.advance-fuel-badge').isVisible());
  await page.evaluate(() => {
    for (let i = 0; i < 20; ++i) document.querySelector('#btnAddRow').click();
    document.body.classList.add('dark-mode');
  });
  for (const index of [10, 1, 19]) await rows.nth(index).locator('.remove-row').click();
  assert.deepEqual(await counts.allTextContents(), ['19 gas slips']);
  assert.deepEqual(await rows.locator('.row-number').allTextContents(),
    Array.from({length: 19}, (_, i) => String(i + 1)));
  await page.evaluate(() => window.scrollTo(0, 260));
  assert.ok(Math.abs((await grid.locator('thead').boundingBox()).y) < 1);
  const footer = await grid.locator('tfoot').boundingBox();
  assert.ok(Math.abs(footer.y + footer.height - page.viewportSize().height) < 1);
  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  const last = await rows.last().boundingBox();
  assert.ok(last.y + last.height <= (await grid.locator('tfoot').boundingBox()).y + 1);
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
}

async function checkCompactCards(browser) {
  const page = await open(browser, 390, {timezoneId: 'America/Los_Angeles'});
  const rows = page.locator('#gasSlipGrid tbody > tr');
  const first = rows.first();
  const second = rows.nth(1);
  await page.evaluate(() => {
    const body = document.querySelector('#gasSlipGrid tbody');
    const prepared = [false, true, false].map((advance, index) => createTemplateRow({
      plate_no: '306 VUA', brand: 'Honda', model: 'XRM 125 FI'.repeat(10),
      purpose: '<b>test_template_1</b>'.repeat(6), requested_by: 'R. Socrates',
      transaction_type: advance ? 'advance' : 'normal', validity_until: '2020-12-17'
    }, index, body.rows[0]));
    body.replaceChildren(...prepared);
    renumberRows();
    gasSlipCards.loaded(prepared);
  });
  assert.equal(await page.locator('[data-card-collapsed]').count(), 3);
  assert.equal(await page.locator('[data-slip-count]').innerText(), '3 gas slips');
  assert.ok(!await first.locator('.remove-row').isVisible());
  assert.ok(!await first.locator('[data-card-advance]').isVisible());
  assert.ok(await second.locator('[data-card-advance]').isVisible());
  assert.equal(await second.locator('[data-card-date]').textContent(), '12/17/20');
  assert.equal(await second.locator('[data-card-plate]').textContent(), '306 VUA');
  assert.equal(await second.locator('[data-card-note] b').count(), 0);
  const values = () => page.evaluate(() => [...new FormData(document.querySelector('#gasSlipForm'))]);
  const original = await values();
  for (const width of [320, 375, 390, 430, 820, 991]) {
    await page.setViewportSize({width,height:800});
    await page.evaluate(dark => document.body.classList.toggle('dark-mode',dark), width === 430);
    const height = (await second.boundingBox()).height;
    assert.ok(height >= 55 && height <= 65, String(height));
    assert.ok(await second.evaluate(row => {
      const date = row.querySelector('[data-card-date]').getBoundingClientRect();
      const chevron = row.querySelector('.gas-slip-card-toggle i').getBoundingClientRect();
      const trash = row.querySelector('.remove-row').getBoundingClientRect();
      return date.right <= chevron.left && chevron.right < trash.left && trash.width >= 44 &&
        row.scrollWidth <= row.clientWidth + 1 && document.documentElement.scrollWidth <= innerWidth;
    }));
  }
  const toggle = second.locator('.gas-slip-card-toggle');
  await second.locator('[data-card-plate]').tap();
  assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
  await toggle.locator('i').tap();
  assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
  await toggle.press('Enter');
  assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
  await toggle.press('Space');
  assert.deepEqual(await values(), original);
  await second.locator('.remove-row i').tap();
  assert.equal(await rows.count(), 2);
  assert.equal(await page.locator('[data-card-collapsed]').count(), 2);
  assert.equal(await second.locator('.gas-slip-card-number').textContent(), '02');
  await page.close();
  console.log('Compact card summary, touch, keyboard, deletion and value retention passed.');
}

async function checkDatePicker(browser) {
  const page = await open(browser, 390);
  await page.locator('#btnAddRow').tap();
  const dates = page.locator('[name="validity_until[]"]');
  const normal = dates.nth(0);
  const advance = dates.nth(1);
  const tapCalendar = async index => {
    const icon = page.locator('.gas-slip-calendar-icon').nth(index);
    await icon.scrollIntoViewIfNeeded();
    const box = await icon.boundingBox();
    await page.touchscreen.tap(box.x + box.width / 2, box.y + box.height / 2);
  };
  await page.evaluate(() => {
    window.originalPicker = HTMLInputElement.prototype.showPicker;
    window.pickerRows = [];
    HTMLInputElement.prototype.showPicker = function () {
      window.originalPicker.call(this);
      window.pickerRows.push(this.closest('tr').sectionRowIndex);
    };
  });

  await normal.fill('2020-01-14');
  await normal.tap({position: {x: 20, y: 18}});
  await page.keyboard.press('ArrowRight');
  await page.keyboard.press('Enter');
  assert.equal(await normal.inputValue(), '2020-01-15', 'Whole-field tap opens the real Chromium calendar');
  await tapCalendar(0);
  await page.keyboard.press('ArrowRight');
  await page.keyboard.press('Escape');
  assert.equal(await normal.inputValue(), '2020-01-15', 'Calendar cancellation keeps the previous value');

  await advance.evaluate(field => {
    const row = field.closest('tr');
    row.querySelector('.transaction-type').value = 'advance';
    row.dispatchEvent(new Event('gas-slip-transaction-change', {bubbles: true}));
  });
  assert.equal(await advance.inputValue(), '');
  assert.ok(await advance.evaluate(field => field.required && Boolean(field.max)));
  await advance.fill('2020-02-14');
  await tapCalendar(1);
  await page.keyboard.press('ArrowRight');
  await page.keyboard.press('Enter');
  assert.equal(await advance.inputValue(), '2020-02-15');
  assert.deepEqual(await page.evaluate(() => pickerRows), [0, 0, 1], 'One open per tap on the correct row');

  await page.evaluate(() => { HTMLInputElement.prototype.showPicker = undefined; });
  await tapCalendar(0);
  await page.keyboard.press('ArrowRight');
  await page.keyboard.press('Enter');
  assert.equal(await normal.inputValue(), '2020-01-16', 'The native indicator works without showPicker');
  const posted = await page.locator('#gasSlipForm').evaluate(form => new FormData(form).getAll('validity_until[]'));
  assert.deepEqual(posted, ['2020-01-16', '2020-02-15']);
  await page.close();

  const ios = await open(browser, 390, {
    userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1'
  });
  await ios.evaluate(() => {
    window.scriptCalls = 0;
    HTMLInputElement.prototype.showPicker = () => { window.scriptCalls++; };
    document.addEventListener('click', event => {
      if (event.target.matches('[name="validity_until[]"]')) window.nativeTapAllowed = !event.defaultPrevented;
    });
  });
  await ios.locator('[name="validity_until[]"]').first().tap({position: {x: 20, y: 18}});
  assert.deepEqual(await ios.evaluate(() => [scriptCalls, nativeTapAllowed]), [0, true], 'iOS user agent keeps native tap handling');
  await ios.close();

  const desktop = await open(browser, 1280);
  await desktop.evaluate(() => {
    window.pickerCalls = 0;
    HTMLInputElement.prototype.showPicker = () => { window.pickerCalls++; };
  });
  const date = desktop.locator('[name="validity_until[]"]').first();
  assert.ok(!await desktop.locator('.gas-slip-calendar-icon').first().isVisible());
  await date.click();
  assert.equal(await desktop.evaluate(() => pickerCalls), 1, 'Desktop keeps the existing mousedown path');
  await desktop.close();
  console.log('Date picker checks passed: native Chromium selection and cancel, multiple rows, native fallback, iOS routing, desktop.');
}

(async () => {
  const browser = await chromium.launch({channel: 'chrome'});
  try {
    for (const width of [320, 1280]) {
      const page = await open(browser, width);
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      await page.addScriptTag({path: path.join(root, 'assets/js/sweetalert2.all.min.js')});
      if (width === 320) await page.evaluate(() => document.body.classList.add('dark-mode'));
      const rows = page.locator('#gasSlipGrid tbody tr');
      await page.click('#btnAddRow');
      if (width === 320) {
        for (const toggle of await page.locator('.gas-slip-card-toggle').all()) {
          if (await toggle.getAttribute('aria-expanded') === 'true') await toggle.click();
        }
      }
      const submit = () => page.locator('#gasSlipForm').dispatchEvent('submit');
      await submit();
      const entries = page.locator('.slip-issue-list button');
      await entries.first().waitFor();
      assert.deepEqual(await entries.locator('strong').allTextContents(), ['Gas Slip 1', 'Gas Slip 2']);
      assert.deepEqual(await entries.first().locator('span').allTextContents(), ['Destinations', 'Fuel Request']);
      assert(await page.locator('.slip-validation').evaluate(el => el.scrollWidth <= el.clientWidth));
      await entries.last().press('Enter');
      await page.waitForFunction(() => document.querySelector('#gasSlipGrid tbody tr:last-child').contains(document.activeElement));
      if (width === 320) assert.equal(await rows.first().locator('.gas-slip-card-toggle').getAttribute('aria-expanded'), 'false');
      await submit();
      await page.click('.slip-validation .swal2-confirm');
      await page.waitForFunction(() => document.activeElement.matches('#gasSlipGrid tbody tr:first-child .destination-cell button'));
      assert.deepEqual(errors, []);
      await page.close();
    }

    await checkCompactCards(browser);
    await checkDatePicker(browser);
    for (const width of [992, 1024, 1280, 1366, 1440, 1920]) {
      const page = await open(browser, width);
      const row = page.locator('#gasSlipGrid tbody tr');
      const preview = page.locator('[name="purpose[]"]');
      assert.ok(await page.locator('[name="requested_by[]"]').isVisible());
      await page.locator('[name="requested_by[]"]').fill('Edited Case Ñame');
      assert.equal(await preview.evaluate(field => field.readOnly), true);
      await preview.focus();
      await preview.press('ArrowRight');
      await preview.press('Tab');
      assert.ok(!await page.locator('#requestPurposeModal').isVisible());
      const height = (await row.boundingBox()).height;
      await preview.click({position: {x: 7, y: 12}});
      const dialog = page.getByRole('dialog', {name: 'Edit Purpose'});
      assert.ok(await dialog.isVisible());
      assert.equal(await page.locator('.advance-withdrawal-tooltip').count(), 0);
      assert.equal(await dialog.locator('textarea').inputValue(), 'Draft purpose');
      assert.doesNotMatch(await dialog.textContent(), /Row 1|Requested By/);
      assert.equal(await dialog.locator('label').count(), 0);
      assert.equal(await dialog.getByRole('textbox', {name: 'Purpose'}).getAttribute('placeholder'), 'Enter purpose...');
      assert.equal(await dialog.locator('textarea').evaluate(field => document.activeElement === field), true);
      if (screenshotDir && width === 1440) {
        await dialog.locator('textarea').fill('Inspect the distribution line and record repairs.\nCoordinate access with the site crew.');
        await dialog.locator('.modal-content').screenshot({path: path.join(screenshotDir, 'request-details-desktop.png')});
      }
      await dialog.locator('textarea').fill('é'.repeat(254));
      assert.equal(await dialog.locator('[data-editor-count]').textContent(), '254 / 255');
      await dialog.locator('textarea').fill('é'.repeat(254) + '😀');
      assert.equal(await dialog.locator('[data-editor-count]').textContent(), '255 / 255');
      assert.ok(await dialog.getByRole('button', {name: 'Apply Purpose'}).isEnabled());
      await dialog.locator('textarea').fill('é'.repeat(254) + '😀x');
      assert.equal(await dialog.locator('[data-editor-count]').textContent(), '256 / 255');
      assert.ok(await dialog.getByRole('button', {name: 'Apply Purpose'}).isDisabled());
      await dialog.locator('textarea').press('Escape');
      assert.ok(await dialog.isVisible());
      await dialog.getByRole('button', {name: 'Cancel', exact: true}).click();
      assert.deepEqual(await purposes(page), ['Draft purpose']);
      assert.equal(await preview.evaluate(field => document.activeElement === field), true);
      assert.ok(!await dialog.isVisible());
      await preview.press(width === 1024 ? 'Enter' : 'Space');
      await dialog.locator('textarea').fill(' First line ');
      await dialog.locator('textarea').press('End');
      await dialog.locator('textarea').press('Enter');
      await dialog.locator('textarea').press('X');
      assert.equal(await dialog.locator('textarea').inputValue(), ' First line \nX');
      await dialog.getByRole('button', {name: 'Apply Purpose'}).click();
      assert.deepEqual(await purposes(page), ['First line  X']);
      assert.ok(!await dialog.isVisible());
      assert.ok(!await page.locator('.gas-slip-card-toggle').first().isVisible());
      assert.ok(await page.locator('#gasSlipGrid thead').isVisible());
      assert.ok(await page.locator('.page-subtitle').isVisible());
      assert.match(await page.locator('#btnTemplate').innerText(), /Save Template/);
      for (const [trigger, modalId] of [['.vehicle-display','#vehicleModal'], ['.destination-cell button','#destinationsModal'], ['.fuel-btn','#fuelModal']]) {
        await row.locator(trigger).click();
        const modal = page.locator(modalId);
        await page.locator(`${modalId}[data-fixture-shown]`).waitFor({state: 'visible'});
        assert.ok(await modal.locator('thead').isVisible());
        if (modalId === '#vehicleModal') {
          assert.ok(await modal.locator('#filterCategory').isVisible());
          assert.ok(await modal.locator('#filterOwnership').isVisible());
        }
        await modal.locator('.btn-close').click();
        await modal.waitFor({state: 'hidden'});
      }
      if (width === 1024) {
        await preview.evaluate(field => { field.value = 'x'.repeat(256); });
        assert.equal(await page.evaluate(() => requestDetails.validateInline()), false);
        assert.ok(await dialog.isVisible());
        assert.match(await dialog.locator('[data-editor-message]').textContent(), /255 characters/);
        await dialog.getByRole('button', {name: 'Cancel', exact: true}).click();
      }
      assert.equal((await row.boundingBox()).height, height);
      await checkDesktopGrid(page);
      await page.close();
    }

    for (const width of [320, 360, 375, 390, 414, 430, 768, 820, 991]) {
      const page = await open(browser, width);
      const assertFits = async selector => {
        const sizes = await page.locator(selector).evaluate(el => [el.clientWidth, el.scrollWidth]);
        assert.ok(sizes[1] <= sizes[0] + 1, `${width}px ${selector} overflows: ${sizes}`);
      };
      await assertFits('html');
      await assertFits('.create-slip-panel');
      const menu = page.getByRole('button', {name: 'Open navigation menu'});
      const title = page.getByRole('heading', {name: 'Create Gas Slip'});
      const menuBox = await menu.boundingBox();
      const titleBox = await title.boundingBox();
      assert.ok(menuBox.x + menuBox.width < titleBox.x);
      assert.ok(menuBox.y < titleBox.y + titleBox.height && titleBox.y < menuBox.y + menuBox.height);
      assert.ok(await page.locator('.page-subtitle').isVisible());
      assert.equal((await page.locator('#btnTemplate').innerText()).trim(), 'Save');
      assert.ok(await page.locator('.gas-slip-issued').isVisible());
      if (width === 320) {
        await menu.tap();
        await page.locator('.app-sidebar.mobile-open').waitFor({state: 'visible'});
        await page.keyboard.press('Escape');
        assert.equal(await menu.getAttribute('aria-expanded'), 'false');
      }
      assert.ok(!await page.locator('#gasSlipGrid thead').isVisible());
      assert.ok(await page.getByRole('heading', {name: 'Gas Slip Details'}).isVisible());
      const count = page.locator('[data-slip-count]');
      assert.ok(await count.isVisible());
      assert.equal(await count.innerText(), '1 gas slip');
      assert.match(await page.locator('#btnAddRow').innerText(), /Add Gas Slip/);
      const first = page.locator('#gasSlipGrid tbody > tr').first();
      const toggle = first.locator('.gas-slip-card-toggle');
      assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
      assert.equal(await first.locator('.gas-slip-card-number').textContent(), '01');
      const requester = first.locator('[name="requested_by[]"]');
      assert.ok(await requester.isEditable());
      assert.equal(await requester.getAttribute('placeholder'), 'Enter full name');
      assert.equal(await first.locator('[data-card-invalid]').count(), 0);
      if (width === 320) {
        await requester.fill('x'.repeat(95));
        assert.equal((await first.locator('[data-card-requester]').textContent()).length, 95);
        await assertFits('html');
      }
      await requester.fill('Mobile requester');
      assert.equal(await first.locator('[data-card-requester]').textContent(), 'Mobile requester');
      await first.locator('.validity-date-help').tap();
      assert.match(await page.locator('.advance-withdrawal-tooltip').textContent(), /date the fuel was claimed/);
      await page.keyboard.press('Escape');
      await toggle.tap();
      assert.ok(!await requester.isVisible());
      assert.match(await first.locator('.gas-slip-card-heading').textContent(), /Mobile requester/);
      assert.match(await first.locator('.gas-slip-card-summary').textContent(), /Draft purpose/);
      await page.locator('#btnAddRow').tap();
      const second = page.locator('#gasSlipGrid tbody > tr').nth(1);
      assert.equal(await second.locator('.gas-slip-card-toggle').getAttribute('aria-expanded'), 'true');
      assert.equal(await count.innerText(), '2 gas slips');
      await second.locator('.gas-slip-purpose-preview').tap();
      const dialog = page.locator('#requestPurposeModal');
      const textarea = dialog.locator('textarea');
      assert.ok(await dialog.isVisible());
      assert.equal(await textarea.evaluate(field => document.activeElement === field && getComputedStyle(field).fontSize === '16px'), true);
      await textarea.fill('Inspect\nsubstation');
      await textarea.press('Escape');
      assert.ok(await dialog.isVisible());
      if (width === 390) {
        await page.setViewportSize({width, height: 360});
        await dialog.getByRole('button', {name: 'Apply Purpose'}).scrollIntoViewIfNeeded();
        await assertFits('#requestPurposeModal .modal-content');
        assert.ok((await dialog.locator('.modal-footer').boundingBox()).y < 360);
        await page.setViewportSize({width, height: 800});
      }
      await dialog.getByRole('button', {name: 'Apply Purpose'}).tap();
      assert.match(await second.locator('[data-card-purpose]').textContent(), /Inspect substation/);
      assert.deepEqual(await purposes(page), ['Draft purpose', 'Inspect substation']);
      if (width === 320) {
        await second.locator('.gas-slip-purpose-preview').tap();
        await textarea.fill('x'.repeat(255));
        await dialog.getByRole('button', {name: 'Apply Purpose'}).tap();
        await assertFits('html');
        assert.ok((await second.locator('.gas-slip-purpose-preview').boundingBox()).height < 66);
        await second.locator('.gas-slip-purpose-preview').tap();
        await textarea.fill('Inspect substation');
        await dialog.getByRole('button', {name: 'Apply Purpose'}).tap();
      }

      await second.locator('.gas-slip-vehicle-preview').tap();
      const vehicleModal = page.locator('#vehicleModal');
      await vehicleModal.waitFor({state: 'visible'});
      await assertFits('#vehicleModal .modal-body');
      assert.ok(await vehicleModal.getByRole('radiogroup', {name: 'Vehicle category'}).isVisible());
      assert.ok(await vehicleModal.getByRole('radiogroup', {name: 'Vehicle ownership'}).isVisible());
      if (width === 320 || width === 390) {
        await vehicleModal.locator('label[for="vehicleCategory-2-wheels"]').tap();
        await vehicleModal.locator('label[for="vehicleOwnership-private"]').tap();
        assert.equal(await vehicleModal.locator('.vehicle-segments :checked').count(), 2);
        assert.deepEqual(await vehicleModal.locator('#vehicleTable tbody tr:visible').evaluateAll(rows => rows.map(row => row.dataset.id)), ['2']);
        await vehicleModal.locator('label[for="vehicleCategory-all"]').tap();
        await vehicleModal.locator('label[for="vehicleOwnership-all"]').tap();
        await vehicleModal.locator('#vehicleSearch').fill('suzuki crossover');
        assert.equal(await vehicleModal.locator('#vehicleTable tbody tr:visible').count(), 1);
        await vehicleModal.locator('#vehicleSearch').fill('040304');
        assert.equal(await vehicleModal.locator('#vehicleTable tbody tr:visible').count(), 1);
        await vehicleModal.locator('#vehicleSearch').fill('');
        const body = vehicleModal.locator('.vehicle-results');
        const searchTop = (await vehicleModal.locator('#vehicleSearch').boundingBox()).y;
        await body.evaluate(el => { el.scrollTop = 420; });
        assert.equal((await vehicleModal.locator('#vehicleSearch').boundingBox()).y, searchTop);
        await body.evaluate(el => { el.scrollTop = 0; });
      }
      if (screenshotDir && width === 390) {
        await vehicleModal.locator('.modal-content').screenshot({path: path.join(screenshotDir, 'mobile-modal-after-vehicle.png')});
      }
      await vehicleModal.locator('tr[data-id="1"] .vehicle-list-card').tap();
      await vehicleModal.waitFor({state: 'hidden'});
      assert.match(await second.locator('[data-card-vehicle]').textContent(), /ABC/);
      assert.equal(await second.locator('[data-card-vehicle-model]').textContent(), 'Fixture Vehicle');
      if (width === 320) {
        await second.locator('.gas-slip-vehicle-preview').tap();
        assert.equal(await vehicleModal.locator('tr[data-id="1"] .vehicle-list-card').getAttribute('aria-pressed'), 'true');
        await vehicleModal.locator('.btn-close').tap();
        await vehicleModal.waitFor({state: 'hidden'});
      }
      await second.locator('.destination-cell button').tap();
      const routes = page.locator('#destinationsModal');
      assert.match(await routes.locator('#destOriginDisplay').textContent(), /Fixture Main Office/);
      await routes.locator('.destination-selection .destination-empty').waitFor({state: 'visible'});
      assert.equal(await routes.locator('#selectedDestinationCount').textContent(), '0');
      await routes.locator('#destinationSearch').fill('no-such-destination');
      assert.ok(await routes.locator('#destinationNoResults').isVisible());
      await routes.locator('#destinationSearch').fill('');
      assert.ok(await routes.locator('#destinationNoResults').isHidden());
      if (width === 430) {
        await routes.locator('#destinationList input[data-route-id="9"]').check();
        assert.equal(await second.locator('[data-card-route]').textContent(), 'Full Tank');
        await routes.getByRole('button', {name: /Remove.*Full Tank/}).tap();
      }
      await routes.locator('#destinationList input[data-route-id="7"]').check();
      await assertFits('#destinationsModal .modal-body');
      if (width === 320 || width === 390) {
        await routes.locator('label[for="useRoutes"]').tap();
        await routes.locator('#destinationList input[data-route-id="8"]').check();
        assert.match(await routes.locator('.selected-destination-distance').textContent(), /42\.50\s*km/);
        assert.equal(await routes.locator('.selected-destination-row').count(), 2);
        assert.equal(await routes.locator('#selectedDestinationCount').textContent(), '2');
        if (screenshotDir && width === 390) {
          await routes.locator('.modal-content').screenshot({path: path.join(screenshotDir, 'mobile-modal-after-destinations.png')});
        }
        await routes.getByRole('button', {name: /Remove.*North distribution/}).tap();
        assert.match(await routes.locator('.selected-destination-distance').textContent(), /27\.00\s*km/);
        assert.equal(await routes.locator('#selectedDestinationCount').textContent(), '1');
        assert.equal(await routes.locator('#selectedDestinationsTable tbody tr').count(), 1);
      }
      await routes.locator('#saveDestinationsBtn').tap();
      await routes.waitFor({state: 'hidden'});
      assert.match(await second.locator('[data-card-route]').textContent(), /Supply depot/);
      assert.equal(await second.locator('[data-card-distance]').textContent(), '27.00 km');
      if (width === 390) {
        // Destination Cancel historically keeps live selections on dismissal.
        await second.locator('.destination-cell button').tap();
        await routes.locator('#destinationList input[data-route-id="8"]').check();
        await routes.getByRole('button', {name: 'Cancel', exact: true}).tap();
        await routes.waitFor({state: 'hidden'});
        assert.match(await second.locator('[data-card-route]').textContent(), /North distribution/);
        await second.locator('.destination-cell button').tap();
        await routes.getByRole('button', {name: /Remove.*North distribution/}).tap();
        await routes.locator('#saveDestinationsBtn').tap();
        await routes.waitFor({state: 'hidden'});
      }
      await second.locator('.fuel-btn').tap();
      const fuel = page.locator('#fuelModal');
      await fuel.locator('.fuel-select').selectOption('1');
      assert.equal(await fuel.locator('.fuel-qty').inputValue(), '3.00');
      await assertFits('#fuelModal .modal-body');
      if (width === 320 || width === 390) {
        assert.equal(await fuel.locator('#fuelRowCount').innerText(), '1 fuel item');
        await fuel.getByRole('button', {name: 'Add Fuel', exact: true}).tap();
        assert.equal(await fuel.locator('#fuelRowCount').innerText(), '2 fuel items');
        await fuel.locator('.fuel-select').nth(1).selectOption('3');
        await fuel.locator('.fuel-qty').nth(1).fill('2');
        assert.ok(await fuel.locator('.fuel-select').nth(1).locator('option:checked').textContent().then(text => text.includes('bottle')));
        if (screenshotDir && width === 390) {
          await fuel.locator('.modal-content').screenshot({path: path.join(screenshotDir, 'mobile-modal-after-fuel.png')});
        }
        await fuel.locator('.fuel-remove').nth(1).tap();
        assert.equal(await fuel.locator('#fuelRowCount').innerText(), '1 fuel item');
        assert.equal(await fuel.locator('.fuel-select').count(), 1);
      }
      if (width === 414) {
        assert.ok(await fuel.locator('.fuel-claim-notice').isHidden());
        await fuel.locator('#advanceWithdrawal').check();
        assert.ok(await fuel.locator('.fuel-claim-notice').isVisible());
        await fuel.locator('.fuel-qty').fill('7.25');
      }
      if (width === 390) {
        await page.setViewportSize({width, height: 360});
        await fuel.locator('.fuel-qty').focus();
        await page.waitForFunction(() => document.querySelector('#fuelModal .modal-footer').getBoundingClientRect().bottom <= innerHeight);
        assert.ok((await fuel.locator('.modal-header').boundingBox()).y >= 0);
        await page.setViewportSize({width, height: 800});
      }
      await fuel.locator('#saveFuelBtn').tap();
      await fuel.waitFor({state: 'hidden'});
      assert.match(await second.locator('[data-card-fuel]').textContent(), width === 414 ? /7.25/ : /3.00/);
      if (width === 414) {
        await second.locator('.fuel-btn').tap();
        await fuel.locator('.fuel-qty').fill('8.50');
        await fuel.getByRole('button', {name: 'Cancel', exact: true}).tap();
        await fuel.waitFor({state: 'hidden'});
        assert.match(await second.locator('[data-card-fuel]').textContent(), /7.25/);
      }
      if (width === 414) {
        assert.equal(await second.locator('.transaction-type').inputValue(), 'advance');
        assert.equal(await first.locator('.transaction-type').inputValue(), 'normal');
        assert.equal(await second.locator('[name="validity_until[]"]').inputValue(), '');
        await second.locator('.gas-slip-card-toggle').tap();
        assert.equal(await page.locator('#gasSlipForm').evaluate(form => form.reportValidity()), false);
        assert.equal(await second.locator('.gas-slip-card-toggle').getAttribute('aria-expanded'), 'true');
        await second.locator('[name="validity_until[]"]').fill('2020-01-01');
      }
      await first.locator('.gas-slip-card-toggle').tap();
      await second.locator('[name="requested_by[]"]').fill('Second requester');
      await assertFits('html');
      if (screenshotDir && width === 390) {
        await page.screenshot({path: path.join(screenshotDir, 'mobile-visual-after.png'), fullPage: true});
        await second.screenshot({path: path.join(screenshotDir, 'mobile-visual-trip-and-fuel.png')});
        await second.locator('.gas-slip-purpose-preview').tap();
        await dialog.locator('.modal-content').screenshot({path: path.join(screenshotDir, 'create-slip-mobile-purpose.png')});
        await dialog.getByRole('button', {name: 'Cancel', exact: true}).tap();
      }
      const posted = await page.locator('#gasSlipForm').evaluate(form => {
        const fields = new FormData(form);
        return [fields.getAll('purpose[]'), fields.getAll('requested_by[]')];
      });
      assert.deepEqual(posted, [['Draft purpose', 'Inspect substation'], ['Mobile requester', 'Second requester']]);
      if (width === 390) {
        await page.locator('#btnTemplate').tap();
        await page.locator('#template_name').fill('Card fixture');
        await page.locator('#saveTemplateBtn').tap();
        await page.locator('#templateModal').waitFor({state: 'hidden'});
        assert.equal(await page.evaluate(() => savedTemplate.data[1].purpose), 'Inspect substation');
        assert.equal(await page.evaluate(() => savedTemplate.data[1].requested_by), 'Second requester');
      }
      if (width === 360) await page.locator('#btnAddRow').tap();
      await second.locator('.remove-row').tap();
      if (width === 360) {
        const renumbered = page.locator('#gasSlipGrid tbody > tr').nth(1);
        assert.equal(await renumbered.locator('.gas-slip-card-number').textContent(), '02');
        await renumbered.locator('.remove-row').tap();
      }
      assert.equal(await page.locator('#gasSlipGrid tbody > tr').count(), 1);
      assert.equal(await count.innerText(), '1 gas slip');
      await toggle.tap();
      await page.locator('#gasSlipForm').dispatchEvent('submit');
      assert.equal(await toggle.getAttribute('aria-expanded'), 'true', 'Validation expands a collapsed row');
      assert.match(await page.evaluate(() => prompts.at(-1).title), /Incomplete Gas Slip/);
      assert.equal(await first.locator('.destination-cell button[data-slip-error]').count(), 1);
      assert.equal(await first.locator('.fuel-btn[data-slip-error]').count(), 1);
      assert.ok(!(await first.getAttribute('class') || '').includes('table-danger'));
      assert.ok(await first.locator('.gas-slip-purpose-preview').evaluate(button =>
        document.activeElement === button || document.activeElement.matches('.destination-cell button, .fuel-btn')));
      await assertFits('html');
      await page.close();
    }

    const page = await open(browser, 390);
    await page.locator('#btnAddRow').tap();
    const first = page.locator('#gasSlipGrid tbody > tr').first();
    await first.locator('.gas-slip-purpose-preview').tap();
    const dialog = page.locator('#requestPurposeModal');
    await dialog.locator('textarea').fill('Retain\nthis');
    await page.setViewportSize({width: 1280, height: 800});
    assert.ok(await dialog.isVisible());
    assert.equal(await dialog.locator('textarea').inputValue(), 'Retain\nthis');
    await page.evaluate(() => { window.copyBelow = true; });
    await dialog.getByRole('button', {name: 'Apply Purpose'}).click();
    assert.deepEqual(await purposes(page), ['Retain this', 'Retain this']);
    assert.equal(await promptCount(page), 1);
    await page.setViewportSize({width: 390, height: 800});
    const second = page.locator('#gasSlipGrid tbody > tr').nth(1);
    await second.locator('.gas-slip-purpose-preview').tap();
    await dialog.locator('textarea').fill('Keep orphaned text');
    await second.evaluate(row => row.replaceWith(row.cloneNode(true)));
    assert.match(await dialog.locator('[data-editor-message]').textContent(), /row was replaced/);
    assert.equal(await dialog.locator('textarea').inputValue(), 'Keep orphaned text');
    assert.ok(await dialog.getByRole('button', {name: 'Apply Purpose'}).isDisabled());
    await dialog.getByRole('button', {name: 'Cancel', exact: true}).tap();
    assert.deepEqual(await purposes(page), ['Retain this', 'Retain this']);
    await page.evaluate(() => {
      const form = document.getElementById('gasSlipForm');
      const rows = document.querySelector('#gasSlipGrid').tBodies[0].rows;
      rows[1].remove();
      const row = rows[0];
      row.querySelector('[name="vehicle_id[]"]').value = '1';
      row.querySelector('.destinations-data').value = '[{"route_id":1}]';
      row.querySelector('.fuel-data').value = '[{"id":1,"qty":"5.00"}]';
      window.Swal.fire = async () => ({isConfirmed: true});
      // The setContent fixture has no base URL for the form's relative action.
      form.action = new URL(form.getAttribute('action'), 'https://fixture.test/').href;
      const previousFetch = window.fetch;
      window.fetch = async (url, options) => {
        if (!url.includes('save_gas_slip.php')) return previousFetch(url, options);
        window.submitted = options.body.getAll('purpose[]');
        return {ok:false, json:async () => ({success:false, message:'Fixture only'})};
      };
      form.requestSubmit();
    });
    await page.waitForFunction(() => Boolean(window.submitted));
    assert.deepEqual(await page.evaluate(() => submitted), ['Retain this']);
    console.log('Gas slip card and shared Purpose browser checks passed at nine narrow and six desktop widths.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
