// Render the actual PHP fragments and POST handler with an in-memory test session.
const { chromium } = require(process.env.GSLIP_UI_PLAYWRIGHT || 'playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs'), path = require('node:path'), os = require('node:os');
const {execFileSync} = require('node:child_process');
process.chdir(path.resolve(__dirname, '..'));
const read = file => fs.readFileSync(file, 'utf8');
const source = read('approved_slips.php');
const modal = source.slice(source.lastIndexOf('<div', source.indexOf('id="filterModal"')),source.indexOf('<script src="assets/js/bootstrap'));
const chips = source.slice(source.indexOf('<?php if ($filterChips)'),source.indexOf('<!-- APPROVED GAS SLIPS TABLE'));
const styles = ['approved-filters','bootstrap.min','style','bulk-processing','pending','approved','icons/bootstrap-icons','mobile']
    .map(file => '<link rel="stylesheet" href="/assets/css/'+file+'.css">').join('');
let session = {user_id:1,session_token:'fixture',role:'user',department_id:1,area:1,approved_filter_token:'fixture'};
const php = (code, post={}) => execFileSync('php',['-r',`
    [$_SESSION,$_POST]=json_decode(stream_get_contents(STDIN),true);
    $_SERVER['REQUEST_METHOD']='POST'; $_GET['bulk_group']=3;
    date_default_timezone_set('Asia/Manila');
    ${code}`],{input:JSON.stringify([session,post]),encoding:'utf8'});
const save = post => php(read('save_filters.php').slice(5).replace('session_start();','').replace(/exit;\s*$/, 'echo json_encode($_SESSION);'),post);
function render(){
    return '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1">'+styles+'<body class="approved-page">'+php(`
        $search=$_SESSION['approved_slips_search']??'';
        $dateFrom=$_SESSION['date_from']??null; $dateTo=$_SESSION['date_to']??null;
        $hasDates=$dateFrom||$dateTo;
        include 'includes/approved_slips_toolbar.php';?>${chips}${modal}
        <script src="/assets/js/bootstrap.bundle.min.js"></script>
        <script src="/assets/js/approved-filters.js"></script>
        <script src="/assets/js/approved-filters.js"></script>
        <?php include 'includes/autorefresh.php';`);
}
(async()=>{
    assert.match(save({token:'fixture',print_status:'all',date_from:'2026-02-30'}),/Invalid filters/);
    assert.match(save({token:'fixture',print_status:'all',date_from:'2026-02-20',date_to:'2026-02-10'}),/Invalid filters/);
    assert.match(save({token:'bad'}),/Reopen/);
    const browser=await chromium.launch({channel:'chrome'});
    try {
        const page=await browser.newPage({timezoneId:'America/Los_Angeles'});
        page.setDefaultTimeout(5000);
        await page.clock.setFixedTime(new Date('2026-12-16T18:00:00Z'));
        const errors=[];
        let posts=0;
        page.on('pageerror',e=>errors.push(e.message));
        await page.route('**/*',async route=>{
            const req=route.request(), url=new URL(req.url());
            if(url.pathname.startsWith('/assets/'))return route.fulfill({path:'.'+url.pathname});
            if(url.pathname.endsWith('sync_permissions.php'))return route.fulfill({json:{success:true,logged_in:true}});
            if(req.method()==='POST'){
                const post=Object.fromEntries(new URLSearchParams(req.postData()));
                assert.equal(post.bulk_group,'3');
                session=JSON.parse(save(post)); posts++;
                return route.fulfill({contentType:'text/html',body:render()});
            }
            return route.fulfill({contentType:'text/html',body:render()});
        });
        const url='http://fixture.test/approved_slips.php?bulk_group=3';
        const open=async()=>{await page.click('.approved-filter-toggle');await page.waitForSelector('#filterModal.show');};
        const close=async()=>{await page.click('#filterModal .btn-close');await page.waitForSelector('#filterModal',{state:'hidden'});};
        const submit=async(selector='#filterModal [type=submit]')=>{
            const before=posts;
            await Promise.all([page.waitForNavigation(),page.click(selector)]);
            assert.equal(posts,before+1);
        };
        await page.goto(url);
        for(const width of [320,375,390,430,1280]){
            await page.setViewportSize({width,height:width===375?330:760});
            await page.evaluate(dark=>document.body.classList.toggle('dark-mode',dark),width===390);
            await open();
            await page.locator('#filterModal').evaluate(el=>Promise.all(el.getAnimations({subtree:true}).map(a=>a.finished)));
            const box=await page.locator('#filterModal form').boundingBox();
            assert.equal(box.width,Math.min(width,460));
            assert(await page.locator('#filterModal .modal-body').evaluate(el=>el.scrollWidth<=el.clientWidth));
            assert(await page.locator('#filterModal .modal-footer').evaluate(el=>el.getBoundingClientRect().bottom<=innerHeight+1));
            assert(box.y >= 0);
            await page.screenshot({path:path.join(os.tmpdir(),'approved-filter-'+width+'.png')});
            await close();
        }
        await open();
        for(const [key,start,end] of [['today','17','17'],['week','14','20'],['month','01','31'],['any','','']]){
            await page.click('[data-range='+key+']');
            assert.equal(await page.inputValue('[name=date_from]'),start&&'2026-12-'+start);
            assert.equal(await page.inputValue('[name=date_to]'),end&&'2026-12-'+end);
        }
        await page.fill('[name=date_from]','2026-12-20');
        await page.fill('[name=date_to]','2026-12-10');
        assert.equal(await page.locator('[data-range][aria-pressed=true]').count(),0);
        assert.equal(await page.locator('form').evaluate(f=>f.checkValidity()),false);
        await page.click('[data-range=week]');
        await page.fill('[name=search]','Draft');
        await page.evaluate(()=>refreshDashboard());
        assert.equal(await page.inputValue('[name=search]'),'Draft');
        await close(); await open();
        assert.equal(await page.inputValue('[name=search]'),'');
        await page.fill('[name=search]','temporary');
        await page.click('#clearApprovedSlipsSearch');
        assert.equal(await page.inputValue('[name=search]'),'');
        await page.fill('[name=search]','Field');
        await page.click('[for=print-printed]');
        await page.click('[data-range=month]');
        await submit();
        assert.equal(session.show_printed,2);
        assert.equal(session.approved_slips_search,'Field');
        assert.equal(session.date_from,'2026-12-01');
        assert.equal(session.date_to,'2026-12-31');
        await page.goto(url);
        await Promise.all([page.waitForNavigation(),page.evaluate(()=>{refreshDashboard()})]);
        await page.goto('about:blank');await page.goto(url);
        for(const [i,key] of ['dates','search','status'].entries()){
            assert.equal(await page.textContent('.approved-filter-toggle .badge'),String(3-i));
            await submit('[data-remove-filter='+key+']');
        }
        assert.equal(await page.locator('.approved-chips').count(),0);
        await open();await page.click('[for=print-unprinted]');await submit();
        assert.equal(session.show_printed,0);
        await open();await page.click('#resetApprovedFilters');await submit();
        assert.equal(session.show_printed,1);
        const mobile=await browser.newPage({isMobile:true,hasTouch:true,viewport:{width:320,height:568}});
        mobile.on('pageerror',e=>errors.push(e.message));
        await mobile.route('**/*',route=>{
            const file=new URL(route.request().url()).pathname;
            return file.startsWith('/assets/') ? route.fulfill({path:'.'+file}) : route.fulfill({contentType:'text/html',body:render()});
        });
        await mobile.goto(url);
        await mobile.tap('.approved-filter-toggle');
        await mobile.tap('[for=print-printed]');
        assert(await mobile.isChecked('#print-printed'));
        await mobile.tap('[name=date_from]');
        assert.equal(await mobile.locator('[name=date_from]').evaluate(el=>el.type),'date');
        await mobile.keyboard.press('Escape');
        await mobile.close();
        assert.deepEqual(errors,[]);
        console.log('Approved filter browser and session checks passed');
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
