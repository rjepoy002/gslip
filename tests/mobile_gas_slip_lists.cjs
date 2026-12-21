// Production list markup with synthetic PHP rows and a read-only browser API fixture.
const {chromium}=require(process.env.GSLIP_UI_PLAYWRIGHT || 'playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path'),os=require('node:os');
const {execFileSync}=require('node:child_process');
const root=path.resolve(__dirname,'..');
const records=[1,2,3].map(id=>({id,gs_id:id,gas_slip_id:'202601300018'+id,
  requested_by:'R. Socrates',purpose:id===1?'test_template_1':'Meter inspections '.repeat(12),
  plate_no:'306 VUA',brand:'Honda',model:id===1?'XRM 125 FI':'XRM 125 FI '.repeat(10),
  validity_until:id===1?'2099-12-17':'2020-12-17',transaction_type:id===2?'advance':'normal',
  date_issued:'2026-01-30',approved_at:'2026-01-31',printed_at:null,route_path:'Test route'}));
const views={pending:'pending_gas_slips.php',recommended:'recommended_gas_slips.php',approved:'approved_slips.php'};
function render(view,regular,empty,group,pageNumber){
  const source=fs.readFileSync(path.join(root,views[view]),'utf8').replace(/\r\n/g,'\n');
  const start=source.indexOf('<div class="bulk-table-scroll"');
  const table=source.slice(start,source.indexOf('?>',source.indexOf("include 'includes/pagination.php'",start))+2);
  const rows=empty?[]:records.map(row=>({...row,status:view==='pending'?['pending','recommended','rejected'][row.id-1]:view}));
  const approved=view==='approved';
  if(approved&&rows.length){
    rows.forEach(row=>Object.assign(row,{user_id:20,recommended_by:11,approved_by:pageNumber===4?30:10}));
    if(pageNumber!==4)Object.assign(rows[1],{approved_by:30,authorized_print_approver:10});
    Object.assign(rows[2],{status:'printed',printed_at:'2026-02-01',route_path:'Destination'.repeat(18)});
    rows.push({...rows[0],gs_id:4,gas_slip_id:'2026013000184',approved_by:30});
  }
  const selection=approved?source.slice(source.indexOf('$approvedRows ='),source.indexOf('$bulkPageTitle =')):'';
  const approvedScripts=approved?source.slice(source.indexOf('<script>\ndocument.querySelector'),source.indexOf('<script src="assets/js/notifications.js"'))
    +source.slice(source.lastIndexOf('<script>'),source.lastIndexOf('</script>')+9):'';
  return execFileSync('php',['-r',`
    require 'includes/display_format.php';
    require 'includes/print_access.php';
    $_SESSION=['user_id'=>10,'is_recommender'=>${!regular}];
    $bulkPageContext='${view}';$bulkPageTitle=ucfirst($bulkPageContext).' Gas Slips';
    ${approved?"$bulkPageSubtitle='Overview of gas slip requests that have been approved';":''}
    $_GET['bulk_group']=${group};$hasDates=false;$search='';
    $page=3;$totalPages=8;$totalRecords=${empty?0:80};$printOnceEnabled=true;
    $result=new class {public $num_rows=${rows.length};public $rows;function fetch_assoc(){return array_shift($this->rows);}function fetch_all($mode){return $this->rows;}};
    $result->rows=json_decode(stream_get_contents(STDIN),true);
    $userId=10;$role='user';${selection}
    ?><!doctype html><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <?php foreach(['bootstrap.min','style','bulk-processing','mobile'] as $file) echo '<link rel="stylesheet" href="assets/css/'.$file.'.css">'; ?>
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    ${view!=='recommended'?'<link rel="stylesheet" href="assets/css/pending.css">':''}
    ${approved?'<link rel="stylesheet" href="assets/css/approved.css"><link rel="stylesheet" href="assets/css/icons/bootstrap-icons.css">':''}
    <body class="${view}-page">
    <div class="app-content"><main class="main-content"><div class="panel-container">
    <?php include 'includes/bulk_processing_ui.php'; ?>${table}
    </div></main></div>
    <?php include 'includes/gas_slip_details_modal.php';include 'includes/autorefresh.php';?>
    <script src="assets/js/bootstrap.bundle.min.js"></script><script src="assets/js/app-ui.js"></script><script src="assets/js/gas-slip.js"></script>
    ${approvedScripts}
  `],{cwd:root,input:JSON.stringify(rows),encoding:'utf8'});
}
(async()=>{
 const browser=await chromium.launch({channel:'chrome'});
 try{
  const page=await browser.newPage({viewport:{width:390,height:820},hasTouch:true,isMobile:true});
  page.setDefaultTimeout(5000);
  const errors=[];
  page.on('pageerror',e=>errors.push(e.message));
  let opened=0, empty=false, fail=false;
  await page.route('**/*',async route=>{
    const req=route.request(),url=new URL(req.url()),file=url.pathname.slice(1);
    if(file.startsWith('assets/')) return route.fulfill({path:path.join(root,file)});
    if(file==='print_gas_slip.php')return route.fulfill({body:'Fixture print handoff'});
    if(file==='bulk_processing.php'){
      const data=req.postDataJSON();
      assert.equal(data.op,'state');
      if(fail)return route.fulfill({status:500,json:{success:false,message:'Fixture retrieval failed'}});
      return route.fulfill({json:{success:true,action:url.host==='approve.test'?'approve':'recommend',
        records:empty||data.group===2?[]:records,counts:{0:empty?0:3,1:empty?0:3,2:0},groups:[{id:1,group_name:'Operations and field assignments',names:['R. Socrates']},{id:2,group_name:'Empty group',names:['Test']}]}});
    }
    if(file==='view_gas_slip_modal.php'){
      if(url.searchParams.get('mode')==='body')return route.fulfill({body:'Fixture details'});
      opened++;
      return route.fulfill({json:{...records[1],statusLabel:'Pending',statusClass:'bg-info'}});
    }
    if(file==='includes/sync_permissions.php')return route.fulfill({json:{success:true,logged_in:true}});
    const group=Number(url.searchParams.get('bulk_group')||0);
    return route.fulfill({contentType:'text/html',body:render(file,url.searchParams.has('regular'),empty||group===2,group,Number(url.searchParams.get('page')))});
  });
  for(const target of ['list.test/pending','approve.test/pending?bulk_group=1','list.test/pending?regular','list.test/recommended','list.test/approved']){
    await page.goto('http://'+target);
    const bulk=target.includes('pending')&&!target.includes('regular');
    if(bulk) await page.waitForSelector('.bulk-check');
    await page.evaluate(()=>document.fonts.ready);
    for(const width of [320,360,375,390,430,768,992,1280]){
      await page.setViewportSize({width,height:820});
      await page.evaluate(dark=>document.body.classList.toggle('dark-mode',dark),width===430);
      await page.waitForTimeout(280);
      assert.equal(await page.locator('.slip-list-summary').first().isVisible(),width<992);
      if(bulk){
        assert.equal(await page.locator('#bulk-all').count(),1);
        assert.equal(await page.locator('thead #bulk-all').count(),Number(width>=992));
        if(width<992){
          const boxes=await page.locator('.bulk-actions > :visible').evaluateAll(controls=>controls.map(el=>{
            const r=el.getBoundingClientRect();
            return {id:el.id,center:r.top+r.height/2,left:r.left,right:r.right,height:r.height,width:r.width};
          }));
          assert.deepEqual(boxes.map(b=>b.id),['bulk-all','','bulk-selected-count','bulk-action',...(target.startsWith('approve')?['bulk-reject']:[])]);
          assert.ok(boxes.every((b,i)=>Math.abs(b.center-boxes[0].center)<1 && (!i||b.left>=boxes[i-1].right)));
          assert.ok(boxes.slice(3).every(b=>b.width===40 && b.height===40));
          assert.equal(await page.locator('thead').evaluate(el=>el.offsetHeight),0);
        }
      }
      if(target.includes('pending')){
        const tags=await page.locator('.slip-list-number').evaluateAll(cells=>cells.map(c=>Array.from(c.querySelectorAll('.badge'),b=>b.innerText)));
        assert.deepEqual(tags,[['P'],['R','A'],['X','Expired']]);
        assert.equal(await page.locator('.expired-row').evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(255, 241, 242)');
        assert.equal(await page.locator('.bulk-table-scroll').evaluate(el=>el.scrollWidth<=el.clientWidth+1),true);
        if(width>=992)assert.deepEqual(await page.locator('.pending-status').allTextContents(),['For Recommendation','For Approval','Rejected']);
      }
      if(target.endsWith('approved')){
        assert.equal(await page.locator('.print-check').count(),2);
        assert.equal(await page.locator('[data-id="3"] .print-check').count(),0);
        assert(await page.locator('[data-id="4"]').isVisible());
        assert.equal(await page.locator('[data-id="4"] .print-check').count(),0);
        assert(await page.locator('#printSelected').isVisible());
        assert.equal(await page.locator('.print-check:checked').count(),0);
        assert(await page.locator('[title="Printed"]').isVisible());
        assert.equal(await page.locator('.bulk-table-scroll').evaluate(el=>el.scrollWidth<=el.clientWidth+1),true);
        if(width>=992)assert.equal(await page.locator('thead th:visible').count(),8);
        else {
          const toggle=page.locator('[data-id="3"] .approved-expand');
          assert.equal(await toggle.getAttribute('aria-expanded'),'false');
          await toggle.tap();
          assert.equal(await page.locator('.approved-field:visible').count(),5);
          assert(await page.locator('#route-3').evaluate(el=>el.scrollWidth<=el.clientWidth+1));
          await toggle.press('Enter');
          assert.equal(await page.locator('.approved-field:visible').count(),0);
        }
      }
      if(width>=992)continue;
      const metrics=await page.evaluate(()=>[document.documentElement,...document.querySelectorAll('.panel-container,.bulk-table-scroll,.slip-list-line')].filter(el=>el.scrollWidth>el.clientWidth+1).map(el=>[el.className,el.scrollWidth,el.clientWidth]));
      assert.deepEqual(metrics,[],target+width+JSON.stringify(metrics));
      assert.match(await page.locator('.slip-list-line').first().innerText(),/12\/17\/99/);
      assert.equal(await page.locator('.advance-withdrawal-row .badge').last().innerText(),'A');
      if(process.env.GSLIP_LIST_PREVIEW) await page.screenshot({path:path.join(os.tmpdir(),target.replace(/[^a-z]/g,'')+width+'.png')});
    }
    await page.setViewportSize({width:360,height:820});
    if(bulk){
      const action=page.locator('#bulk-action');
      const verb=target.startsWith('approve')?'Approve':'Recommend';
      assert.equal(await action.getAttribute('aria-label'),verb+' All (3)');
      await action.hover();
      const tooltip=()=>action.evaluate(el=>getComputedStyle(el,'::after').content);
      assert.equal(await tooltip(),JSON.stringify(verb+' All (3)'));
      await page.mouse.move(1,1);
      await page.locator('#bulk-all').focus();
      await page.keyboard.press('Tab');
      assert.equal(await tooltip(),JSON.stringify(verb+' All (3)'));
      await page.locator('label[for=bulk-all]').tap();
      assert.equal(await page.locator('#bulk-selected-count').innerText(),'3 selected');
      await page.locator('.bulk-check').first().uncheck();
      assert.equal(await action.getAttribute('aria-label'),verb+' Selected (2)');
      if(verb==='Approve')assert.equal(await page.locator('#bulk-reject').getAttribute('aria-label'),'Reject Selected (2)');
      await Promise.all([page.waitForEvent('load'),page.evaluate(()=>{void refreshDashboard()})]);
      await page.waitForSelector('.bulk-check:checked');
      assert.equal(await page.locator('.expired-row .pending-expiry').innerText(),'Expired');
      assert.equal(await page.locator('.bulk-check:checked').count(),2);
      await Promise.all([page.waitForEvent('load'),page.locator('.page-link').last().tap()]);
      await page.waitForSelector('.bulk-check:checked');
      assert(await page.locator('.advance-withdrawal-tag').isVisible());
      assert.equal(new URL(page.url()).searchParams.get('bulk_group'),verb==='Approve'?'1':'0');
      assert.equal(await page.locator('#bulk-selected-count').innerText(),'2 selected');
    }else assert.equal(await page.locator('#bulk-action,.bulk-check').count(),0);
    if(target.endsWith('approved')){
      await page.locator('.print-check').first().tap();
      assert.equal(await page.locator('.approved-field:visible').count(),0);
      await page.locator('.approved-expand').first().tap();
      assert.equal(await page.locator('.print-check:checked').count(),1);
      await page.locator('label[for=checkAll]').tap();
      assert.equal(await page.locator('#print-selected-count').innerText(),'2 selected');
      await Promise.all([page.waitForEvent('load'),page.locator('#printSelected').tap()]);
      assert.equal(new URL(page.url()).searchParams.get('ids'),'1,2');
      await page.goto('http://'+target);
      await Promise.all([page.waitForEvent('load'),page.locator('.page-link').last().tap()]);
      assert.equal(new URL(page.url()).searchParams.get('page'),'4');
      assert.equal(await page.locator('.gas-slip-row').count(),4);
      assert.equal(await page.locator('#printSelected,#checkAll,#print-selected-count,.print-check').count(),0);
      await Promise.all([page.waitForEvent('load'),page.evaluate(()=>{void refreshDashboard()})]);
      assert.equal(await page.locator('#printSelected,#checkAll,#print-selected-count,.print-check').count(),0);
      assert(await page.locator('.advance-withdrawal-tag').isVisible());
    }
    assert.equal(await page.locator('#gasSlipModal').isVisible(),false);
    const before=opened;
    await page.locator('.slip-list-purpose').nth(1).tap();
    await page.getByText('Fixture details').waitFor();
    assert.equal(opened,before+1);
    assert.deepEqual(errors,[]);
    console.log('PASS',target);
  }
  for(const width of [320,1280]){
    await page.setViewportSize({width,height:820});
    for(const view of Object.keys(views)){
      empty=true;
      await page.goto('http://list.test/'+view);
      await page.locator('#bulk-tabs .active').waitFor();
      assert.match(await page.locator('.slip-empty h3').innerText(),new RegExp(view));
      assert.equal(await page.locator('table.styled-table,.pagination,#bulk-all,#printSelected:visible,.bulk-actions:not(.bulk-print-actions):visible').count(),0);
      assert.ok(!await page.getByText(/Showing page/).count());
      assert.ok(await page.locator('#bulk-manage').isVisible());
      assert.equal(await page.locator('#bulk-tabs .active .bulk-tab-count').innerText(),'0');
      assert.ok(await page.locator('.slip-empty').evaluate(el=>el.scrollWidth===el.clientWidth && getComputedStyle(el).borderRadius==='12px'));
      if(process.env.GSLIP_LIST_PREVIEW) await page.screenshot({path:path.join(os.tmpdir(),'empty-'+view+width+'.png')});
      const refresh=()=>Promise.all([page.waitForEvent('load'),page.evaluate(()=>{void refreshDashboard()})]);
      empty=false;
      await refresh();
      await page.locator('.gas-slip-row').first().waitFor();
      assert.equal(await page.locator('.slip-empty').count(),0);
      await page.getByRole('tab',{name:/Empty group/}).click();
      await page.locator('.slip-empty').waitFor();
      assert.match(await page.locator('.slip-empty h3').innerText(),/this group/);
      assert.equal(await page.locator('#bulk-tabs .active .bulk-tab-count').innerText(),'0');
      fail=true;
      await refresh();
      await page.locator('#bulk-retry').waitFor();
      assert.ok(!await page.locator('.slip-empty').isVisible());
      fail=false;
      await page.locator('#bulk-retry').click();
      await page.locator('.slip-empty').waitFor();
      await page.getByRole('tab',{name:/All Gas Slips/}).click();
      await page.locator('.gas-slip-row').first().waitFor();
      empty=true;
      await refresh();
      await page.locator('.slip-empty').waitFor();
      assert.deepEqual(errors,[]);
      console.log('PASS empty, groups, error, retry and refresh',width,view);
    }
  }
 }finally{await browser.close()}
})().catch(error=>{console.error(error);process.exitCode=1});
