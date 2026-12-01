const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const os=require('node:os');
const {spawnSync}=require('node:child_process');
const {pathToFileURL}=require('node:url');
const script=fs.readFileSync('assets/js/rapor-admin-panels.js','utf8');
test('admin tabs preserve form input, support keyboard and open assignment links',()=>{
 const temp=fs.mkdtempSync(path.join(os.tmpdir(),'lms-admin-panels-'));
 try{
  const file=path.join(temp,'fixture.html');
  fs.writeFileSync(file,`<!doctype html><div class="rapor-admin-page"><section class="admin-period-card"></section><div class="admin-report-metrics"></div><details class="admin-summary-info"></details><section id="admin-class-detail"><form><input id="teacher" value="Guru awal"></form></section><section class="admin-progress-card">Progres</section><section class="admin-student-card">Siswa</section><details class="rapor-audit-history">Riwayat</details></div><pre id="result">PENDING</pre><script>${script}</script><script>
  const check=(value,message)=>{if(!value)throw Error(message)};
  try{
   const tabs=[...document.querySelectorAll('[role="tab"]')];
   const visible=()=>[...document.querySelectorAll('[role="tabpanel"]')].filter(p=>!p.hidden);
   check(tabs.length===3&&visible().length===1,'One initial panel');
   check(visible()[0].id==='admin-pane-assignment','Assignment opens first');
   const overview=()=>[...document.querySelectorAll('.admin-period-card,.admin-report-metrics,.admin-summary-info')];
   check(overview().every(el=>el.hidden),'Overview hidden in assignment');
   document.getElementById('teacher').value='Guru baru';
   tabs[1].click();check(visible()[0].id==='admin-pane-progress','Progress opens');
   check(overview().every(el=>!el.hidden),'Overview available in progress');
   tabs[1].dispatchEvent(new KeyboardEvent('keydown',{key:'ArrowRight',bubbles:true}));
   check(visible()[0].id==='admin-pane-students','Keyboard opens students');
   check(visible()[0].querySelector('.rapor-audit-history'),'History stays in details');
   tabs[0].click();check(document.getElementById('teacher').value==='Guru baru','Input preserved');
   tabs[2].click();window.location.hash='admin-class-detail';
   window.dispatchEvent(new Event('hashchange'));
   check(visible().length===1&&visible()[0].id==='admin-pane-assignment','Class link opens assignment');
   check(overview().every(el=>el.hidden),'Overview hidden again after assignment link');
   check(tabs[0].getAttribute('aria-selected')==='true'&&tabs[1].tabIndex===-1,'Accessible state');
   document.getElementById('result').textContent='PASS';
  }catch(error){document.getElementById('result').textContent=error.message}
  </script>`);
  const run=spawnSync(process.env.CHROME_BINARY||'C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless','--no-sandbox','--in-process-gpu','--disable-gpu','--disable-software-rasterizer','--no-first-run','--disable-extensions',`--user-data-dir=${path.join(temp,'profile')}`,'--virtual-time-budget=1500','--dump-dom',pathToFileURL(file).href],{encoding:'utf8',timeout:25000,maxBuffer:2000000});
  assert.equal(run.status,0,run.error?.message||run.stderr);
  assert.match(run.stdout,/<pre id="result">PASS<\/pre>/,run.stdout);
 }finally{
  const resolved=fs.realpathSync(temp);
  assert.equal(path.dirname(resolved),fs.realpathSync(os.tmpdir()));
  assert.ok(path.basename(resolved).startsWith('lms-admin-panels-'));
  fs.rmSync(resolved,{recursive:true,force:true,maxRetries:5,retryDelay:100});
 }
});
