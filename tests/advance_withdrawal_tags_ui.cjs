// Browser regression with real PHP cell templates and read-only fixture rows.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require(process.env.GSLIP_UI_PLAYWRIGHT || 'playwright');

const root = path.resolve(__dirname, '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const pages = {
    'pending_gas_slips.php': ['pending_gas_slips.php', 'pending', 'P'],
    'approved_slips.php': ['approved_slips.php', 'printed', 'P'],
    'recommended_gas_slips.php': ['recommended_gas_slips.php', 'recommended', 'R'],
    'draft_gas_slips.php': ['draft_gas_slips.php', 'draft', 'D'],
    'dashboard.php': ['includes/dashboard/charts.php', 'approved', 'A'],
    'reports.php': ['reports/report_gas_slips.php', 'approved', null],
    'main.php': ['main.php', 'approved', null],
};
const fixture = {};
for (const [page, [sourceFile, status, workflow]] of Object.entries(pages)) {
    const source = read(sourceFile);
    const tag = source.indexOf("<?= advanceWithdrawalTag($row['transaction_type']) ?>");
    const cell = source.slice(source.lastIndexOf('<td', tag), source.indexOf('</td>', tag) + 5);
    const header = read(page).match(/<link rel="stylesheet" href="assets\/css\/style\.css[^\n]+/)[0];
    const script = read(page).match(/<script src="assets\/js\/app-ui\.js[^\n]+/)[0];
    const expiry = page === 'pending_gas_slips.php'
        ? source.slice(source.indexOf("$rowClass = '';"), source.indexOf('?>', source.indexOf("$rowClass = '';")))
        : "$rowClass = '';";
    const body = execFileSync('php', ['-r', `
        require 'includes/display_format.php';
        foreach (['advance', 'normal'] as $i => $type) {
            $row = ['gas_slip_id' => '202601300017' . ($i + 8), 'transaction_type' => $type,
                    'status' => '${status}', 'printed_at' => null, 'validity_until' => '2020-01-01'];
            $gas_slip_id = htmlspecialchars($row['gas_slip_id']);
            $status = $row['status'];
            ${expiry}
            echo '<tr id="' . $type . '" class="gas-slip-row ' . $rowClass . advanceWithdrawalRowClass($type) . '">';
            ?>${cell}<?php echo '<td>Inspection</td></tr>';
        }
    `], {cwd: root, encoding: 'utf8'});
    const assets = execFileSync('php', ['-r', '?>' + header + '\n' + script], {cwd: root, encoding: 'utf8'});
    assert.match(assets, /style\.css\?v=\d+/);
    fixture[page] = {body, assets, workflow};
}

const links = Object.keys(pages).map(page => `<a href="${page}">${page}</a>`).join(' ');
const assetFiles = ['assets/css/bootstrap.min.css', 'assets/css/style.css', 'assets/css/pending.css', 'assets/js/app-ui.js'];
const server = http.createServer((request, response) => {
    const file = new URL(request.url, 'http://localhost').pathname.slice(1);
    if (assetFiles.includes(file)) {
        response.setHeader('Content-Type', file.endsWith('.css') ? 'text/css' : 'text/javascript');
        response.setHeader('Cache-Control', 'public, max-age=3600');
        return response.end(read(file));
    }
    const page = fixture[file];
    if (!page) {
        response.statusCode = 404;
        return response.end();
    }
    response.setHeader('Content-Type', 'text/html; charset=utf-8');
    response.end(`<!doctype html><link rel="stylesheet" href="assets/css/bootstrap.min.css">
        ${page.assets}${file === 'pending_gas_slips.php' ? '<link rel="stylesheet" href="assets/css/pending.css"><body class="pending-page">' : ''}
        <nav>${links}</nav><div class="bulk-table-scroll"><table id="listing" class="styled-table excel-table">
        <thead><tr><th>Number</th><th>Purpose</th></tr></thead><tbody>${page.body}</tbody></table>`);
});

async function check(page, name) {
    const tag = page.locator('#advance .advance-withdrawal-tag');
    assert.equal(await tag.count(), 1);
    assert.equal(await tag.textContent(), 'A');
    assert.ok(await tag.isVisible());
    assert.equal(await page.locator('#normal .advance-withdrawal-tag').count(), 0);
    const badges = fixture[name].workflow ? [fixture[name].workflow, 'A'] : ['A'];
    assert.deepEqual((await page.locator('#advance td:first-child .badge').allTextContents()).map(s => s.trim()), badges);
    assert.equal(await page.locator('#advance td').last().evaluate(el => getComputedStyle(el).color), 'rgb(30, 58, 138)');
    assert.equal(await tag.evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(30, 64, 175)');
}

(async () => {
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    const browser = await chromium.launch({channel: 'chrome'});
    try {
        const page = await browser.newPage();
        const pending = 'pending_gas_slips.php';
        const approved = 'approved_slips.php';
        await page.goto(`http://127.0.0.1:${server.address().port}/${pending}`);
        await check(page, pending);
        for (const name of [approved, pending, approved, 'dashboard.php', pending,
            'recommended_gas_slips.php', 'draft_gas_slips.php', 'reports.php', pending]) {
            await page.getByRole('link', {name, exact: true}).click();
            await check(page, name);
        }
        await page.goBack();
        await check(page, 'reports.php');
        await page.goForward();
        await check(page, pending);
        await page.reload();
        await check(page, pending);

        const tag = page.locator('#advance .advance-withdrawal-tag');
        const background = type => page.locator(`#${type}`).evaluate(el => getComputedStyle(el).backgroundColor);
        assert.equal(await background('normal'), 'rgb(255, 241, 242)');
        assert.equal(await page.locator('#normal .pending-expiry').innerText(), 'Expired');
        assert.equal(await background('advance'), 'rgb(255, 255, 255)');
        await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));
        await tag.focus();
        assert.equal(await page.locator('.advance-withdrawal-tooltip').count(), 1);
        assert.equal(await page.locator('.advance-withdrawal-tooltip').textContent(), await tag.getAttribute('aria-label'));
        await page.keyboard.press('Escape');
        assert.equal(await page.locator('.advance-withdrawal-tooltip').count(), 0);

        // Bootstrap alone reproduced the stale stylesheet failure for the old empty markup.
        const oldTagVisible = await tag.evaluate(el => {
            document.querySelector('link[href*="style.css"]').disabled = true;
            const oldTag = el.cloneNode(false);
            el.after(oldTag);
            const visible = oldTag.getClientRects().length > 0;
            oldTag.remove();
            return visible;
        });
        assert.equal(oldTagVisible, false);
        assert.ok(await tag.isVisible());

        await page.getByRole('link', {name: 'main.php', exact: true}).click();
        await check(page, 'main.php');
        for (const filename of ['jquery.min.js', 'jquery.dataTables.min.js']) {
            await page.addScriptTag({path: path.join(root, 'assets/js', filename)});
        }
        const numbers = await page.evaluate(() => {
            const table = $('#listing').DataTable({pageLength: 1, order: [[0, 'desc']]});
            const first = document.querySelector('#listing tbody tr').id;
            table.page('next').draw('page');
            const next = document.querySelector('#listing tbody tr').id;
            table.search('2026013000178').draw();
            const match = document.querySelector('#listing tbody tr .advance-withdrawal-tag')?.textContent;
            const search = table.column(0).cache('search').toArray();
            return {first, next, match, search, matches: table.rows({search: 'applied'}).count()};
        });
        assert.deepEqual(numbers, {
            first: 'normal', next: 'advance', match: 'A', search: ['2026013000179', '2026013000178'], matches: 1
        });

        const createHeader = read('create_gas_slip.php').match(/<th>Validity Until<button[\s\S]*?<\/th>/)[0];
        const touch = await browser.newPage({viewport: {width: 375, height: 720}, hasTouch: true, isMobile: true});
        await touch.setContent(`<meta name="viewport" content="width=device-width">
            <div style="overflow:hidden;height:40px"><table class="excel-table"><tr>${createHeader}</tr></table></div>`);
        await touch.addStyleTag({path: path.join(root, 'assets/fontawesome/css/all.min.css')});
        await touch.addStyleTag({path: path.join(root, 'assets/css/style.css')});
        await touch.addScriptTag({path: path.join(root, 'assets/js/app-ui.js')});
        await touch.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));
        const help = touch.locator('.validity-date-help');
        await help.tap({timeout: 5000});
        const helpTooltip = touch.locator('.advance-withdrawal-tooltip');
        assert.equal(await helpTooltip.textContent(), await help.getAttribute('aria-label'));
        assert.ok(await helpTooltip.evaluate(el => {
            const box = el.getBoundingClientRect();
            return el.parentElement === document.body && box.right <= innerWidth && box.bottom > 40;
        }));
        await touch.keyboard.press('Escape');
        assert.equal(await helpTooltip.count(), 0);
        await help.blur();
        await help.focus();
        assert.ok(await helpTooltip.isVisible());
        await help.blur();
        await help.hover();
        assert.ok(await helpTooltip.isVisible());
        await touch.close();
        console.log('Advance tag order, cached asset navigation, history, refresh, expired color, and tooltip passed.');
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
}).finally(() => server.close());
