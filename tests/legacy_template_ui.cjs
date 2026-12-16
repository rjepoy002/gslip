const assert = require('node:assert/strict');
const {chromium} = require(process.env.GSLIP_UI_PLAYWRIGHT || 'playwright');
const base = process.argv[2];
assert.match(base, /^http:\/\/127\.0\.0\.1:\d+$/);
(async () => {
  const browser = await chromium.launch({channel:'chrome'});
  try {
    for (const width of [1280, 375]) {
      const page = await browser.newPage({viewport:{width,height:820},isMobile:width<500,hasTouch:width<500});
      page.setDefaultTimeout(5000);
      const errors = [];
      page.on('pageerror', e => errors.push(e.message));
      let overrides;
      await page.route('**/load_template.php*', async route => {
        if (!overrides) return route.continue();
        const response = await route.fetch();
        const json = await response.json();
        json.rows = overrides.map(extra => ({...json.rows[0], ...extra}));
        await route.fulfill({json});
      });
      const types = () => page.evaluate(() => new FormData(document.querySelector('#gasSlipForm')).getAll('transaction_type[]'));
      const load = async (extra, invalid = false) => {
        overrides = extra;
        await page.goto(base+'/create_gas_slip.php?template_id=1');
        await page.waitForFunction(title => document.querySelector('.swal2-title')?.textContent===title,
          invalid ? 'Template Load Failed' : 'Template Loaded');
        await page.evaluate(() => { Swal.close(); Swal.fire=async opts=>{window.lastAlert=opts;return {isConfirmed:true}}; });
        if (width < 992 && !invalid) {
          assert.equal(await page.locator('tr[data-card-collapsed]').count(), extra?.length ?? 1);
          assert.equal(await page.locator('.gas-slip-card-toggle[aria-expanded=true]').count(), 0);
        }
      };
      const save = async (expected, fail=false) => {
        const pending = page.waitForResponse(r=>r.url().endsWith('/save_gas_slip.php'));
        await page.evaluate(()=>document.querySelector('#gasSlipForm').requestSubmit());
        const res = await pending.catch(async e=>{console.log(await page.evaluate(()=>window.lastAlert),errors);throw e});
        assert.deepEqual(JSON.parse(res.headers()['x-fixture-types']),expected);
        if (fail) {
          assert.equal(res.status(),422);
          await page.waitForFunction(()=>!document.querySelector('#btnSave').disabled);
          if (width < 992) assert.equal(await page.locator('.gas-slip-card-toggle').getAttribute('aria-expanded'),'true');
          assert.deepEqual(await types(),expected);
        } else {
          assert.equal(res.status(),200);
          await page.waitForURL('**/pending_gas_slips.php');
        }
      };
      const manual = async () => page.evaluate(() => {
        const row = document.querySelector('#gasSlipGrid tbody tr:last-child');
        for (const [name,value] of Object.entries({vehicle_id:'1',purpose:'Template fixture',requested_by:'Manual',
          destinations:'[{"route_id":9001,"km":49}]',fuel_requests:'[{"id":9001,"qty":"5.00","container":"no"}]'})) {
          row.querySelector('[name="'+name+'[]"]').value=value;
        }
        initializeExistingVehicle(row);
        Swal.fire=async()=>({isConfirmed:true});
      });
      await page.goto(base+'/create_gas_slip.php');
      await manual();
      await save(['normal']);
      await load();
      // Exercise the strict endpoint independently of the client-side guard.
      for (const value of ['', 'unsupported']) {
        const error = await page.evaluate(async type => {
          const form = document.querySelector('#gasSlipForm');
          const body = new FormData(form);
          body.set('transaction_type[]', type);
          const response = await fetch(form.action, {method:'POST',headers:{Accept:'application/json'},body});
          return [response.status, (await response.json()).message];
        }, value);
        assert.deepEqual(error, [422, 'Invalid gas slip transaction type.']);
      }
      await save(['normal']);
      await load([{transaction_type:''},{transaction_type:null},{transaction_type:'normal'}]);
      await save(['normal','normal','normal']);
      const advance = {transaction_type:'advance',validity_until:'2020-06-01'};
      await load([advance]);
      assert.equal(JSON.parse(await page.locator('.fuel-data').inputValue())[0].qty,'12.05');
      await page.evaluate(()=>document.querySelector('#btnAddRow').click());
      await manual();
      await save(['advance','normal']);
      const openFuel = async checked => {
        if (width < 992 && await page.locator('tr[data-card-collapsed]').count()) {
          await page.locator('.gas-slip-card-toggle').tap();
        }
        await page.evaluate(()=>new Promise(resolve=>{
          document.querySelector('#fuelModal').addEventListener('shown.bs.modal',()=>resolve(true),{once:true});
          document.querySelector('.fuel-btn').click();
        }));
        assert.equal(await page.isChecked('#advanceWithdrawal'),checked);
        assert.equal(await page.locator('tr[data-card-collapsed]').count(),0);
      };
      const closeFuel = async apply => {
        await page.evaluate(apply=>apply ? document.querySelector('#saveFuelBtn').click() : bootstrap.Modal.getInstance(document.querySelector('#fuelModal')).hide(),apply);
        await page.waitForFunction(()=>activeFuelRow===null);
      };
      await load();
      await openFuel(false);
      await page.check('#advanceWithdrawal');
      await closeFuel(false);
      assert.deepEqual(await types(),['normal']);
      await openFuel(false);
      await page.check('#advanceWithdrawal');
      await page.fill('#fuelRequestBody .fuel-qty','9.75');
      await closeFuel(true);
      const date=page.locator('[name="validity_until[]"]');
      assert.equal(await date.inputValue(),'');
      await date.fill('2020-06-01');
      await save(['advance']);
      await load([advance]);
      await openFuel(true);
      await page.locator('#advanceWithdrawal').click();
      await closeFuel(true);
      await date.fill('2099-01-01');
      await save(['normal']);
      await load();
      const fuel=page.locator('.fuel-data');
      const original=await fuel.inputValue();
      await fuel.evaluate(el=>el.value='[{"id":9001,"qty":"999"}]');
      await save(['normal'],true);
      assert.equal(await page.locator('[name="purpose[]"]').inputValue(),'Template fixture');
      assert.equal(JSON.parse(await fuel.inputValue())[0].qty,'999');
      await fuel.evaluate((el,value)=>el.value=value,original);
      await save(['normal']);
      await load([{}, {transaction_type:'unsupported'}],true);
      assert.deepEqual(await page.evaluate(()=>[false, true, 0, [], {}, 'NORMAL', ' '].map(transaction_type=>{
        try {
          createTemplateRow({transaction_type},0,document.querySelector('#gasSlipGrid tbody tr'));
          return false;
        } catch (error) {
          return error.message.includes('Invalid gas slip transaction type');
        }
      })),Array(7).fill(true));
      assert.deepEqual(await types(),['normal']);
      assert.equal(await page.locator('[name="purpose[]"]').inputValue(),'');
      assert.deepEqual(errors,[]);
      console.log('PASS browser submissions at width',width);
      await page.close();
    }
  } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1});
