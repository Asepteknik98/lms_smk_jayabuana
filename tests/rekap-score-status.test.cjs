const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path'),os=require('node:os');
const {spawnSync}=require('node:child_process');
const {pathToFileURL}=require('node:url');
test('Recap inputs align and red Remedial follows 0, 74.99, 75, empty and automatic reset',()=>{
 const temp=fs.mkdtempSync(path.join(os.tmpdir(),'rekap-status-'));const file=path.join(temp,'fixture.html');
 const cell=(value,toggle)=>`<td data-auto="80"><div class="rekap-score-cell"><input type="hidden" class="score-source" value="manual"><input type="number" class="score-input nm-score" value="${value}"><span class="rekap-remedial" hidden>Remedial</span><span class="score-label">Manual</span>${toggle?'<button class="score-toggle">Kembali ke Otomatis</button>':''}</div></td>`;
 try{
  fs.writeFileSync(file,`<!doctype html><style>${fs.readFileSync('assets/css/rekap-nilai-guru.css','utf8')}</style><div class="rekap-grade-page"><div class="rekap-results"><table class="table"><tbody><tr>${cell('74.99',true)}${cell('75',false)}${cell('0',false)}${cell('',false)}<td class="rekap-final"><div class="rekap-final-value"><strong>75</strong><span class="rekap-remedial" hidden>Remedial</span></div></td></tr></tbody></table></div></div><pre id="result">PENDING</pre><script>
 document.querySelector('.score-toggle').addEventListener('click',event=>{event.target.closest('td').querySelector('input.score-input').value='80';});
 </script><script>${fs.readFileSync('assets/js/rekap-score-status.js','utf8')}</script><script>
 const check=(v,m)=>{if(!v)throw Error(m)};
 try{
 const inputs=[...document.querySelectorAll('.score-input')],statuses=[...document.querySelectorAll('.rekap-score-cell>.rekap-remedial')];
 check(!statuses[0].hidden&&statuses[1].hidden&&!statuses[2].hidden&&statuses[3].hidden,'Threshold and empty values');
 check(getComputedStyle(statuses[0]).color==='rgb(189, 36, 36)','Remedial red');
 const tops=inputs.map(el=>el.getBoundingClientRect().top);check(Math.max(...tops)-Math.min(...tops)<1,'All inputs align');
 inputs[1].value='74';inputs[1].dispatchEvent(new Event('input',{bubbles:true}));check(!statuses[1].hidden,'Live edit below 75');
 inputs[1].value='75';inputs[1].dispatchEvent(new Event('input',{bubbles:true}));check(statuses[1].hidden,'75 has no remedial label');
 document.querySelector('.score-toggle').click();check(statuses[0].hidden,'Automatic reset refreshes status');
 document.getElementById('result').textContent='PASS';
 }catch(error){document.getElementById('result').textContent=error.message}
 </script>`);
 const run=spawnSync(process.env.CHROME_BINARY||'C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless','--no-sandbox','--in-process-gpu','--disable-gpu','--disable-software-rasterizer','--no-first-run','--disable-extensions',`--user-data-dir=${path.join(temp,'profile')}`,'--virtual-time-budget=1000','--dump-dom',pathToFileURL(file).href],{encoding:'utf8',timeout:25000,maxBuffer:2000000});
 assert.equal(run.status,0,run.error?.message||run.stderr);assert.match(run.stdout,/<pre id="result">PASS<\/pre>/,run.stdout.match(/<pre id="result">([^<]*)/)?.[1]);
 }finally{
 const resolved=fs.realpathSync(temp);assert.equal(path.dirname(resolved),fs.realpathSync(os.tmpdir()));assert.ok(path.basename(resolved).startsWith('rekap-status-'));fs.rmSync(resolved,{recursive:true,force:true,maxRetries:5,retryDelay:100});
 }
});
