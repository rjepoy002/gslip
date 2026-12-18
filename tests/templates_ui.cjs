// Called only by the disposable legacy template fixture.
const assert = require('node:assert/strict');
const {chromium} = require(process.env.GSLIP_UI_PLAYWRIGHT || 'playwright');
const base = process.argv[2];
assert.match(base, /^http:\/\/127\.0\.0\.1:\d+$/);

(async () => {
  const browser = await chromium.launch({channel: 'chrome'});
  try {
    const p = await browser.newPage();
    p.setDefaultTimeout(5000);
    const errors = [];
    p.on('response', response => { if (response.status() >= 400) errors.push(response.url()); });
    p.on('pageerror', err => errors.push(err.message));
    p.on('console', msg => { if (msg.type() === 'error') errors.push(msg.text()); });
    const writes = [];
    p.on('request', request => {
      if (/\/(update|delete)_template\.php$/.test(request.url())) writes.push(request.url());
    });
    const list = base + '/templates.php';
    const rows = p.locator('.template-row');
    const dialog = p.locator('.template-dialog:visible');
    const search = async q => {
      await p.fill('[name=q]', q);
      await Promise.all([p.waitForNavigation(), p.press('[name=q]', 'Enter')]);
    };
    const shot = async name => {
      if (process.env.GSLIP_SCREEN_DIR) await p.screenshot({path: process.env.GSLIP_SCREEN_DIR + '/templates-' + name + '.png'});
    };
    const touch = await browser.newPage({viewport:{width:375,height:800},isMobile:true,hasTouch:true});
    touch.setDefaultTimeout(5000);
    touch.on('pageerror', err => errors.push(err.message));
    await touch.goto(list);
    await touch.locator('.template-row').first().tap();
    await touch.locator('.swal2-cancel').tap();
    await touch.locator('.swal2-input:visible').waitFor();
    await touch.locator('.swal2-cancel').tap();
    await touch.locator('.swal2-popup').waitFor({state:'hidden'});
    await touch.tap('.mobile-menu-toggle');
    await touch.tap('aside a[href="create_gas_slip.php"]');
    await touch.waitForURL('**/create_gas_slip.php');
    await touch.tap('.mobile-menu-toggle');
    await touch.tap('aside a[href="templates.php"]');
    await touch.waitForURL(list);
    await touch.getByRole('link',{name:'Next'}).tap();
    await touch.waitForURL('**/templates.php?page=2');
    assert.equal(await touch.locator('.template-row').count(),2);
    await touch.close();

    await p.goto(list);
    assert.equal(await rows.count(), 15);
    assert.equal(await p.locator('.template-tools strong').innerText(), '17 templates');
    assert.deepEqual(await rows.first().locator('.template-metric').allTextContents(), ['0Rows','0Fuel Items','0Routes']);
    assert.match(await rows.first().innerText(), /Jan 17, 2026 · 12:05 PM/);
    for (const width of [1920,1366,1024,992,991,768,430,390,375,320]) {
      await p.setViewportSize({width,height:800});
      await p.waitForTimeout(320);
      assert.equal(await p.locator('thead').isVisible(), width >= 992);
      assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth &&
        [...document.querySelectorAll('.template-open')].every(el => el.scrollWidth <= el.clientWidth + 1)), String(width));
      assert.equal(await rows.first().locator('button').evaluate(el => getComputedStyle(el).fontSize), '13px');
      assert.notEqual(...await rows.evaluateAll(rs => rs.slice(0,2).map(r => getComputedStyle(r).backgroundColor)));
      if ([1366,320,390].includes(width)) await shot(width);
      await rows.first().locator('button').press('Enter');
      await dialog.waitFor();
      assert.equal(await dialog.locator('strong').textContent(),await rows.first().locator('button span').textContent());
      assert.equal(await p.locator('.swal2-container').count(),1);
      const actions = dialog.locator('.swal2-actions button:visible');
      assert.deepEqual(await actions.evaluateAll(btns=>btns.map(btn=>btn.innerText.split('\n')[0])),
        ['Load Template','Rename Template','Delete Template']);
      assert.ok(await actions.evaluateAll(btns=>btns.every((btn,i)=>btn.offsetHeight>=44 &&
        (!i || btn.offsetTop>=btns[i-1].offsetTop+btns[i-1].offsetHeight))));

      assert.ok(await dialog.evaluate(d => d.scrollWidth <= d.clientWidth && d.getBoundingClientRect().right <= innerWidth));
      if (width === 320) {
        await p.waitForTimeout(350);
        await shot('actions');
      }
      await p.keyboard.press('Escape');
      await dialog.waitFor({state:'hidden'});
      await p.locator('.swal2-container').waitFor({state:'detached'});
      assert.ok(await p.evaluate(()=>!document.body.classList.contains('swal2-shown')));
    }
    await rows.nth(1).locator('button').click();
    assert.equal(await dialog.locator('strong').textContent(),'Fleet 15');
    await dialog.locator('.swal2-close').click();
    await dialog.waitFor({state:'hidden'});
    await p.evaluate(() => document.body.classList.add('dark-mode'));
    await shot('dark');
    await search('Fleet');
    await Promise.all([p.waitForURL('**/templates.php?page=2&q=Fleet'), p.getByRole('link',{name:'Next'}).click()]);
    await rows.first().waitFor();
    assert.match(p.url(), /q=Fleet/);
    assert.equal(await rows.count(),1);
    assert.match(await p.locator('footer').innerText(),/16–16 of 16/);
    await search('Private');
    assert.equal(await p.locator('.template-empty h2').innerText(),'No matching templates');
    await Promise.all([p.waitForURL(list),p.getByLabel('Clear search').click()]);
    await p.goto(list+'?fixture_user=999');
    assert.equal(await p.locator('.template-empty h2').innerText(),'No templates yet');
    assert.equal((await (await p.request.get(base+'/load_template.php?id=2')).json()).success,false);
    for (const action of ['update','delete']) {
      await p.request.post(base+'/'+action+'_template.php',{form:{id:2,template_name:'Changed'}});
    }
    await p.setViewportSize({width:1366,height:800});
    await p.goto(list);
    for (let i=0;i<2;i++) {
      await Promise.all([p.waitForURL('**/create_gas_slip.php'), p.click('aside a[href="create_gas_slip.php"]')]);
      await Promise.all([p.waitForURL(list), p.click('aside a[href="templates.php"]')]);
    }
    await search('Test');
    await rows.first().click();
    await dialog.getByRole('button',{name:/Load Template/}).click();
    await p.waitForURL(/create_gas_slip.php\?template_id=1/);
    await p.waitForFunction(() => document.querySelector('[name="purpose[]"]')?.value === 'Template fixture');
    await p.waitForSelector('.swal2-popup',{state:'hidden'});
    await p.click('#btnAddRow');
    await p.click('#btnTemplate');
    await p.fill('#template_name','New %_ fixture');
    await p.waitForTimeout(350);
    await shot('save');
    await p.click('#saveTemplateBtn');
    await p.waitForSelector('#templateModal',{state:'hidden'});
    await p.waitForSelector('.swal2-popup',{state:'hidden'});
    await Promise.all([p.waitForURL(list), p.click('aside a[href="templates.php"]')]);
    await search('%_');
    assert.equal(await rows.count(),1);
    assert.deepEqual(await rows.first().locator('.template-metric').allTextContents(), ['2Rows','1Fuel Items','1Routes']);
    const id = await rows.first().getAttribute('data-id');
    const loaded = await (await p.request.get(base+'/load_template.php?id='+id)).json();
    assert.equal(loaded.rows.length,2);
    assert.equal(loaded.rows[0].purpose,'Template fixture');
    await rows.first().click();
    await dialog.getByRole('button',{name:/Rename Template/}).click();
    await p.waitForFunction(() => document.activeElement.matches('.swal2-input'));
    assert.equal(await dialog.locator('.swal2-input').inputValue(),'New %_ fixture');
    await p.fill('.swal2-input:visible','');
    await dialog.getByText('Save Changes',{exact:true}).click();
    await dialog.locator('.swal2-validation-message').waitFor();
    await p.fill('.swal2-input:visible','Renamed');
    await Promise.all([p.waitForNavigation(),p.press('.swal2-input:visible','Enter')]);
    await search('Renamed');
    assert.equal(await rows.count(),1);
    await rows.first().click();
    await dialog.locator('.swal2-deny').click();
    await dialog.locator('.template-delete').waitFor();
    assert.equal(await dialog.locator('strong').textContent(),'Renamed');
    assert.ok(await dialog.locator('.swal2-cancel').evaluate(el=>document.activeElement===el));
    await dialog.getByText('Cancel',{exact:true}).click();
    assert.equal(writes.length,1);
    await dialog.waitFor({state:'hidden'});
    await rows.first().click();
    await dialog.locator('.swal2-deny').click();
    await Promise.all([p.waitForNavigation(),dialog.locator('.template-delete').click()]);
    assert.equal(await rows.count(),0);
    assert.equal((await (await p.request.get(base+'/load_template.php?id='+id)).json()).success,false);
    assert.deepEqual(writes,[base+'/update_template.php',base+'/delete_template.php']);
    assert.deepEqual(errors,[]);
    console.log('PASS template management, search, navigation, save/load, rename, soft delete and responsive layout');
  } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1});
