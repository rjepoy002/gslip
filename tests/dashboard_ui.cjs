// Production templates, assets and chart library, with no requests to the application DB.
const fs = require('node:fs'), path = require('node:path'), os = require('node:os');
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require(process.env.GSLIP_UI_PLAYWRIGHT || 'playwright');
process.chdir(path.resolve(__dirname,'..'));
const source = fs.readFileSync('dashboard.php','utf8');
function fixture(url) {
    const mode = url.searchParams.get('mode') || 'full';
    const year = url.searchParams.get('year') || '';
    const code = `
        $_GET['year']=${JSON.stringify(year)};
        require 'includes/dashboard/years.php';
        $today=new DateTimeImmutable('2026-01-15');
        $userId=${url.searchParams.get('actor')==='other'?24:21};
        $dashboardErrors=[];
        $period=(int)${Number(url.searchParams.get('period'))};
        $allTime=${url.searchParams.get('ranking')==='all'};
        $dashboardYears=${['empty','error'].includes(mode)?'[]':mode==='personal'?'[2020]':'[2024,2020]'};
        $dashboardYear=dashboardSelectedYear($dashboardYears,$_GET['year']);
        $isAdmin=${mode!=='personal'}; $isPrivateApprover=$isApprover=$isRecommender=false;
        $canCreateGasSlip=true; $area_total=$total=1459;
        $department_name='CPD'; $area_name='Area';
        $counts=['draft'=>2,'pending'=>32,'recommended'=>5,'approved'=>1200];
        $secondaryApprover=$secondaryDelegation=$recommenderOnlyApproval=null;
        $recentResult=new class {
            public $num_rows=0;
            function fetch_assoc(){
                static $id=0;
                if (++$id>$this->num_rows) return false;
                return ['id'=>$id,'gas_slip_id'=>'202612170009'.$id,'status'=>$id%2?'approved':'printed',
                    'transaction_type'=>$id%2?'advance':'normal','date_issued'=>'2026-02-12 10:00:00',
                    'requested_by'=>'Test Person','plate_no'=>'XYZ-1234','purpose'=>'Area inspection',
                    'route_path'=>'Office to field'];
            }
        };
        $topVehicleLabels=$topVehicleData=$topRouteResult=$topFuelItemResult=$topDriverResult=[];
        if (${['full','personal'].includes(mode)}) {
            $hasApprovedMonths=$hasFuelMonths=true;
            $monthlyData=[1,5,2,6,4,3,4,6,10,7,12,8];
            $advanceData=array_fill(0,12,1);
            $dieselData=array_map(fn($n)=>$n*12.75,$monthlyData);
            $unleadedData=array_map(fn($n)=>$n*8.125,$monthlyData);
            $deptLabels=['ANOD','CPD','ISD'];$deptTotals=[11,8,5];
            $recentResult->num_rows=10;
            foreach(range(1,10) as $n){
                $topVehicleLabels[]="XYZ-123$n";$topVehicleData[]=110-$n*10;
                $topRouteResult[]=['origin'=>'Office','destination'=>str_repeat('Destination',9),'total_slips'=>$n];
                $topFuelItemResult[]=['name'=>'Diesel','unit'=>'L','total_requests'=>33,'total_quantity'=>4.75];
                $topDriverResult[]=['requester'=>str_repeat('Name',24),'total_slips'=>$n];
            }
        }
        if (${mode==='error'}) {
            $dashboardErrors=array_fill_keys(['counts','approved','fuel','vehicles'],true);
            $recentResult=false;
        }
        ?>${source.slice(source.indexOf('<!DOCTYPE'),source.indexOf('<body>')+6)}
        <link rel="stylesheet" href="assets/css/mobile.css">
        <aside class="app-sidebar"><button id="sidebarToggle">Toggle</button><button id="darkModeToggle">Theme</button><a href="dashboard.php">Dashboard</a></aside>
        <script src="assets/js/dark-mode.js"></script>
        <script src="assets/js/mobile-layout.js"></script>
        ${source.slice(source.indexOf('<div class="app-content '),source.indexOf("<?php include 'includes/gas_slip_details"))}
        <?php include 'includes/gas_slip_details_modal.php'; ?>
        <script src="assets/js/bootstrap.bundle.min.js"></script>
        <script src="assets/js/app-ui.js"></script><script src="assets/js/gas-slip.js"></script>
        <script>${source.slice(source.indexOf('window.dashboardData'),source.indexOf('<script src="assets/js/notifications'))}
        <script src="assets/js/dashboard.js"></script>
        <?php if (${url.searchParams.has('idle')}) { $autoRefreshTime=1400; include 'includes/autorefresh.php'; } ?>`;
    const html=execFileSync('php',['-d','display_errors=1','-r',code],{encoding:'utf8'});
    assert.doesNotMatch(html,/Warning:|Fatal error:|Deprecated:/);
    return html;
}
(async()=>{
    const browser=await chromium.launch({channel:'chrome'});
    try {
        const page=await browser.newPage();
        const errors=[];
        page.on('pageerror',e=>errors.push(e.message));
        page.on('console',msg=>{if(msg.type()==='error')errors.push(msg.text())});
        page.setDefaultTimeout(4000);
        const url='http://fixture.test/dashboard.php';
        const details=[];
        let requests=0, syncs=0;
        const sections=['analytics','mix','insights','departments','recent'];
        const button=key=>page.locator('[aria-controls="'+key+'-body"]');
        const settled=()=>page.waitForFunction(()=>[...document.querySelectorAll('.dash-body')].every(body =>
            !body.getAnimations().length && body.hidden === body.inert));
        const assertStates=async closed=>{
            await settled();
            const states=await page.locator('.dash-toggle').evaluateAll(buttons=>buttons.map(btn=>{
                const body=document.getElementById(btn.getAttribute('aria-controls'));
                const open=btn.getAttribute('aria-expanded')==='true';
                const verb=open?'Collapse':'Expand';
                const valid=btn.title.startsWith(verb) && btn.title===btn.getAttribute('aria-label') &&
                    btn.firstChild.classList.contains(open?'bi-chevron-up':'bi-chevron-down') &&
                    open===Boolean(body.offsetHeight) && btn.offsetHeight>=44;
                return [body.id,valid,open];
            }));
            assert.deepEqual(states,sections.map(k=>[k+'-body',true,!closed.includes(k)]));
        };
        const chartFit=async()=> {
            await page.waitForFunction(()=>[...document.querySelectorAll('canvas')].every(c=>
                !c.offsetWidth || (c.offsetHeight>0 && Math.abs(c.offsetWidth-c.parentElement.clientWidth)<=1)));
            assert(await page.evaluate(()=>{
                const instances=Object.values(Chart.instances);
                return new Set(instances.map(chart=>chart.canvas)).size===instances.length &&
                    instances.every(chart=>chart.canvas.isConnected);
            }));
        };
        await page.route('**/*',route=>{
            const u=new URL(route.request().url());
            if (u.pathname.endsWith('/sync_permissions.php')) {
                syncs++;
                return route.fulfill({json:{success:true,logged_in:true}});
            }
            if (!u.pathname.startsWith('/assets/')) requests++;
            if(u.pathname.startsWith('/assets/')) return route.fulfill({path:'.'+u.pathname});
            if(u.pathname==='/view_gas_slip_modal.php'){
                const mode=u.searchParams.get('mode');
                details.push([u.searchParams.get('id'),mode]);
                return route.fulfill(mode==='json'?{json:{gas_slip_id:'TEST1',transaction_type:'advance',
                    statusClass:'bg-success',statusLabel:'Approved'}}:{body:'Fixture details'});
            }
            return route.fulfill({contentType:'text/html',body:fixture(u)});
        });
        await page.goto(url);
        assert.deepEqual(await page.locator('#dash-year option').allTextContents(),['2024','2020']);
        assert.equal(await page.inputValue('#dash-year'),'2024');
        const fit=async()=> {
            const overflow=await page.evaluate(()=>[document.documentElement,...document.querySelectorAll('#dashboard, .dash-box, .dash-canvas, .dash-tabs, .dash-recent table')]
                .filter(el=>el.clientWidth && el.scrollWidth>el.clientWidth+1).map(el=>el.outerHTML.slice(0,85)));
            if (overflow.length) {
                await page.screenshot({path:path.join(os.tmpdir(),'dashboard-error.png'),fullPage:true});
                console.log(await page.evaluate(()=>[...document.querySelectorAll('body *')].filter(el=>el.getBoundingClientRect().right>innerWidth+1).slice(0,15).map(el=>[el.className,el.offsetWidth,el.getBoundingClientRect().right])));
            }
            assert.deepEqual(overflow,[]);
        };
        for(const width of [320,375,390,430,768,1024,1440]){
            await page.setViewportSize({width,height:850});
            const mobile=width<992;
            await page.waitForFunction(n=>[...document.querySelectorAll('canvas')].filter(el=>el.offsetWidth>0).length===n,mobile?2:3);
            await page.locator('.app-content').evaluate(el=>Promise.all(el.getAnimations().map(a=>a.finished)));
            await fit();
            assert(await page.evaluate(()=> {
                const cards = [...document.querySelectorAll('.dash-totals > *')].map(e=>e.getBoundingClientRect());
                return cards[1].right <= cards[2].left && (cards[0].bottom <= cards[1].top || cards[0].right <= cards[1].left)
                    && [...document.querySelectorAll('#dashboard button,#dashboard select')].every(e=>!e.offsetWidth || e.scrollWidth<=e.clientWidth+1);
            }));
            await assertStates([]);
            const before=requests;
            await page.locator('#analytics-title').click();
            await button('departments').press('Space');
            await assertStates(['analytics','departments']);
            await fit();
            await button('analytics').press('Enter');
            await button('departments').click();
            await assertStates([]);
            await chartFit();
            assert.equal(requests,before);
            if(mobile) {
                await page.click('.mobile-menu-toggle');
                await page.waitForSelector('.app-sidebar.mobile-open');
                await page.keyboard.press('Escape');
                for (const chart of ['fuelBarChart','approvedLineChart','fuelBarChart','approvedLineChart']) {
                    await page.click('[data-chart='+chart+']');
                    assert(await page.locator('#'+chart).isVisible());
                    await fit();
                }
                assert.equal(await page.locator('.gas-slip-row:visible').count(),5);
                await page.click('.dash-recent .dash-more');
                assert.equal(await page.locator('.gas-slip-row:visible').count(),10);
                await page.click('.dash-recent .dash-more');
            } else assert.equal(await page.locator('.gas-slip-row:visible').count(),10);
            for (const key of ['routes','drivers','fuel_items','vehicles']) {
                await page.click('[data-rank='+key+']');
                assert.equal(await page.locator('.dash-insights li:visible').count(),5);
                await page.click('.dash-insights .dash-more:visible');
                assert.equal(await page.locator('.dash-insights li:visible').count(),10);
                await fit();
            }
            await page.click('.dash-insights .dash-more:visible');
            assert.equal(await page.evaluate(()=>Object.keys(Chart.instances).length),3);
            await page.evaluate(dark=>{document.body.classList.toggle('dark-mode',dark);scrollTo(0,0)},width===390);
            await page.waitForFunction(()=>document.querySelectorAll('.dash-canvas.drawn').length===3);
            await page.screenshot({path:path.join(process.env.GSLIP_SCREEN_DIR || os.tmpdir(),'refined-'+width+'.jpg'),quality:85,fullPage:true});
            console.log('PASS',width);
        }
        for (const [period, range, total] of [['3','Oct – Dec 2024','27'],['6','Jul – Dec 2024','47'],['0','Jan – Dec 2024','68']]) {
            await page.selectOption('#dash-period',period);
            await page.waitForSelector('.dash-insights:not([aria-busy])');
            assert.equal(await page.innerText('#dash-range'),range);
            assert.equal(await page.innerText('#mix-total'),total);
            assert.equal(await page.innerText('.dash-total strong'),'1,459');
            assert.equal(await page.evaluate(()=>Object.keys(Chart.instances).length),3);
        }
        await page.selectOption('#rank-period','all');
        await page.waitForSelector('.dash-insights:not([aria-busy])');
        assert.equal(await page.innerText('#rank-label'),'All Time');
        await page.setViewportSize({width:375,height:600});
        await page.click('[data-chart=fuelBarChart]');
        await page.click('[data-rank=drivers]');
        await page.reload();
        assert(await page.isVisible('#fuelBarChart'));
        assert(await page.isVisible('[data-ranking=drivers]'));
        await page.locator('.gas-slip-row .dash-person').first().click();
        await page.getByText('Fixture details').waitFor();
        assert(await page.isVisible('#gasSlipModalTitle .advance-withdrawal-badge'));
        assert.deepEqual(details,[['1','json'],['1','body']]);
        await page.click('#gasSlipModal .btn-close');
        await page.waitForSelector('#gasSlipModal',{state:'hidden'});
        await Promise.all([page.waitForNavigation(),page.selectOption('#dash-year','2020')]);
        assert.equal(await page.inputValue('#dash-year'),'2020');
        assert.equal(await page.locator('.advance-withdrawal-tag').count(),5);
        for (const width of [320,1440]) {
            await page.setViewportSize({width,height:780});
            await page.goto(url+'?year=2022');
            assert.equal(await page.inputValue('#dash-year'),'2024');
            await page.goto(url+'?mode=empty');
            assert.equal(await page.locator('canvas,.dash-controls form,.dash-year-label,.dash-switch').count(),0);
            await page.getByText('No authorized gas slips available.').waitFor();
            await page.getByText('No recent gas slips',{exact:true}).waitFor();
            await fit();
            await page.goto(url+'?mode=personal&year=2024');
            assert.equal(await page.locator('#dash-year').count(),0);
            assert.match(await page.innerText('.dash-year-label'),/2020/);
            assert(await page.isVisible('.dash-year-label .bi-calendar3'));
            await fit();
        }
        await page.goto(url);
        await page.evaluate(()=>{dashboardData.currentYear=dashboardData.year;dashboardData.currentMonth=1;});
        await page.selectOption('#dash-period','6');
        await page.waitForSelector('.dash-insights:not([aria-busy])');
        assert.equal(await page.innerText('#dash-range'),'Jan 2024 · Jan in progress');
        assert.equal(await page.innerText('#mix-advance'),'1 (100.0%)');
        await page.selectOption('#dash-period','0');
        await page.waitForSelector('.dash-insights:not([aria-busy])');
        assert.match(await page.innerText('#dash-range'),/Future months/);
        await page.setViewportSize({width:375,height:760});
        // Exercise all five together, including a ranking refresh while its body is hidden.
        await page.goto(url);
        await page.click('[data-rank=drivers]');
        await page.click('[data-chart=fuelBarChart]');
        for (const key of sections) await button(key).click();
        await assertStates(sections);
        assert(await page.isVisible('#dash-range') && await page.isVisible('#rank-label'));
        await page.selectOption('#dash-period','3');
        await page.waitForSelector('.dash-insights:not([aria-busy])');
        await page.selectOption('#rank-period','all');
        await page.waitForSelector('.dash-insights:not([aria-busy])');
        await assertStates(sections);
        await page.reload();
        await assertStates(sections);
        assert.equal(await page.evaluate(()=>Object.keys(Chart.instances).length),0);
        await page.evaluate(()=>document.body.classList.add('dark-mode'));
        await button('analytics').click();
        await button('insights').click();
        await assertStates(['mix','departments','recent']);
        assert.equal(await page.inputValue('#dash-period'),'3');
        assert.equal(await page.inputValue('#rank-period'),'all');
        assert(await page.isVisible('#fuelBarChart') && await page.isVisible('[data-ranking=drivers]'));
        await chartFit();
        await button('analytics').click();
        await Promise.all([page.waitForNavigation(),page.selectOption('#dash-year','2020')]);
        const closed=['analytics','mix','departments','recent'];
        await assertStates(closed);
        await page.goto(url+'?actor=other');
        await assertStates([]);
        await page.click('.mobile-menu-toggle');
        await Promise.all([page.waitForNavigation(),page.click('.app-sidebar a')]);
        await assertStates(closed);
        await page.goto(url+'?idle=1');
        await page.waitForNavigation({waitUntil:'load'});
        assert.equal(syncs,1);
        await assertStates(closed);
        await page.goto(url);
        await page.emulateMedia({reducedMotion:'reduce'});
        for (const key of closed) await button(key).click();
        await assertStates([]);
        assert.equal(await page.evaluate(()=>document.querySelector('#analytics-body').getAnimations().length),0);
        await page.evaluate(()=>{
            const key='gslip.dashboard.v1.'+document.querySelector('#dashboard').dataset.preferenceScope+'.mix-body';
            localStorage.setItem(key,'invalid');
        });
        await page.reload();
        await assertStates([]);
        await page.addInitScript(()=>Object.defineProperty(window,'localStorage',{get(){throw new Error('blocked')}}));
        await page.reload();
        await assertStates([]);
        await button('mix').click();
        await assertStates(['mix']);
        await page.evaluate(()=>document.querySelector('#darkModeToggle').click());
        assert(await page.evaluate(()=>document.body.classList.contains('dark-mode')));
        console.log('PASS independent sections, controls, charts, scoped storage, sidebar, idle refresh, keyboard and reduced motion');
        await page.goto(url+'?mode=error');
        assert.equal(await page.innerText('.dash-total strong'),'Unavailable');
        await page.getByText('Could not load analytics years.').waitFor();
        await page.goto(url+'?mode=personal&year=bad');
        assert.equal(await page.locator('canvas').count(),1);
        assert.equal(await page.locator('.dash-insights').count(),0);
        assert.equal(await page.innerText('.dash-pending strong'),'32');
        assert.match(await page.innerText('.dash-year-label'), /2020/);
        assert.equal(await page.evaluate(()=> 'dieselData' in dashboardData || 'deptLabels' in dashboardData),false);
        assert.deepEqual(errors,[]);
        console.log('PASS scope, year, refresh, error/empty states, duplicate initialization and console');
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1});
