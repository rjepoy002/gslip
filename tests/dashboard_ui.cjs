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
        $dashboardErrors=[];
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
            $dieselData=array_map(fn($n)=>$n*12.75,$monthlyData);
            $unleadedData=array_map(fn($n)=>$n*8.125,$monthlyData);
            $deptLabels=['ANOD','CPD','ISD'];$deptTotals=[11,8,5];
            $recentResult->num_rows=10;
            foreach(range(1,10) as $n){
                $topVehicleLabels[]="XYZ-123$n";$topVehicleData[]=110-$n*10;
                $topRouteResult[]=['origin'=>'Office','destination'=>str_repeat('Destination',9),'total_slips'=>$n];
                $topFuelItemResult[]=['name'=>'Diesel','total_requests'=>33,'total_quantity'=>4.75];
                $topDriverResult[]=['driver'=>str_repeat('Name',24),'total_slips'=>$n];
            }
        }
        if (${mode==='error'}) {
            $dashboardErrors=array_fill_keys(['counts','approved','fuel','vehicles'],true);
            $recentResult=false;
        }
        ?>${source.slice(source.indexOf('<!DOCTYPE'),source.indexOf('<?php include \'includes/sidebar'))}
        <link rel="stylesheet" href="assets/css/mobile.css">
        <aside class="app-sidebar"><a href="dashboard.php">Dashboard</a></aside>
        <script src="assets/js/mobile-layout.js"></script>
        ${source.slice(source.indexOf('<div class="app-content '),source.indexOf("<?php include 'includes/gas_slip_details"))}
        <?php include 'includes/gas_slip_details_modal.php'; ?>
        <script src="assets/js/bootstrap.bundle.min.js"></script>
        <script src="assets/js/app-ui.js"></script><script src="assets/js/gas-slip.js"></script>
        <script>${source.slice(source.indexOf('window.dashboardData'),source.indexOf('<script src="assets/js/notifications'))}
        <script src="assets/js/dashboard.js"></script>`;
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
        await page.route('**/*',route=>{
            const u=new URL(route.request().url());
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
            await page.screenshot({path:path.join(os.tmpdir(),'dashboard-'+width+'.png'),fullPage:true});
            console.log('PASS',width);
        }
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
        assert.equal(await page.innerText('#analytics-title small'),'2020');
        assert.equal(await page.locator('.advance-withdrawal-tag').count(),5);
        for (const width of [320,1440]) {
            await page.setViewportSize({width,height:780});
            await page.goto(url+'?year=2022');
            assert.equal(await page.inputValue('#dash-year'),'2024');
            await page.goto(url+'?mode=empty');
            assert.equal(await page.locator('canvas,.dash-header form,.dash-year-label,.dash-switch').count(),0);
            await page.getByText('No gas slip activity available.').waitFor();
            await page.getByText('No recent gas slips',{exact:true}).waitFor();
            await fit();
            await page.goto(url+'?mode=personal&year=2024');
            assert.equal(await page.locator('.dash-header select').count(),0);
            assert.match(await page.innerText('.dash-year-label'),/2020/);
            assert(await page.isVisible('.dash-year-label .bi-calendar3'));
            await fit();
        }
        await page.goto(url+'?mode=error');
        await page.getByText('Could not load analytics years.').waitFor();
        await page.goto(url+'?mode=personal&year=bad');
        assert.equal(await page.locator('canvas').count(),1);
        assert.equal(await page.locator('.dash-insights').count(),0);
        assert.equal(await page.innerText('.dash-pending strong'),'37');
        assert.equal(await page.innerText('#analytics-title small'),'2020');
        assert.deepEqual(errors,[]);
        console.log('PASS scope, year, refresh, error/empty states, duplicate initialization and console');
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1});
