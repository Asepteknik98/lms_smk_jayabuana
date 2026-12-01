const {test}=require('node:test');
const assert=require('node:assert/strict');
const {spawnSync}=require('node:child_process');
const fs=require('node:fs'),os=require('node:os'),path=require('node:path');
const context={kelas_id:1,tahun_ajaran:'2026/2027',semester:'Ganjil',jenis:'UTS'};
const reports={1:{id:1,siswa_id:1,nis:'001',nama_siswa:'Satu',nama_kelas:'11 TKJ 7',sakit:9,izin:8,alfa:7,catatan_wali_kelas:'Catatan lama'},2:{id:2,siswa_id:2,nis:'002',nama_siswa:'Dua',nama_kelas:'11 TKJ 7',sakit:0,izin:0,alfa:0,catatan_wali_kelas:''}};
function document(month='Oktober',rows='1 001 Satu 20 2 3 1 0\n2 002 Dua 21 1 0 0 1'){
 return `Laporan Presensi Harian Setiap Kelas\nDepartemen : SMK JAYA BUANA\nTahun Ajaran : 2026/2027\nSemester : 1\nKelas : 11 - 11 TKJ 7\nPeriode Presensi : 1 ${month} 2026 s/d 30 ${month} 2026\nNo    N I S    Nama    Hadir    Ijin    Sakit    Alpa    Cuti\n${rows}`;
}
function php(code,data={}){
 const payload=Buffer.from(JSON.stringify(data)).toString('base64');
 const run=spawnSync('C:/xampp/php/php.exe',[],{input:`<?php require 'includes/rapor_attendance_pdf.php';$d=json_decode(base64_decode('${payload}'),true);${code}`,encoding:'utf8'});
 assert.equal(run.status,0,run.stderr+run.stdout);return JSON.parse(run.stdout);
}
test('PDF mapping, multi-month totals, NIS leading zeros and replacement preview',()=>{
 const result=php(`echo json_encode(rai_pdf_preview($d['reports'],$d['documents'],$d['context']));`,{reports,context,documents:[{name:'Oktober.pdf',text:document()},{name:'November.pdf',text:document('November')}]});
 assert.equal(result.rows[1].sakit,6);assert.equal(result.rows[1].izin,4);assert.equal(result.rows[1].alfa,2);
 assert.equal(result.rows[1].nis,'001');assert.equal(result.rows[1].before.sakit,9);assert.equal(result.rows[1].catatan_wali_kelas,'Catatan lama');
 assert.equal(result.rows[2].sakit,0);assert.equal(result.periods.length,2);
});
test('Reject wrong scope, overlap, unknown/duplicate NIS, incomplete rows, changed rosters, invalid dates and scans',()=>{
 const good={name:'Oktober.pdf',text:document()};
 const invalid=[
  [good,good],
  [{...good,text:document().replace('2026/2027','2025/2026')}],
  [{...good,text:document().replace('Semester : 1','Semester : 2')}],
  [{...good,text:document().replace('11 - 11 TKJ 7','11 - 11 TKJ 8')}],
  [{...good,text:document().replace('001 Satu','999 Satu')}],
  [{...good,text:document()+'\n3 001 Satu 20 2 3 1 0'}],
  [{...good,text:document().replace('20 2 3 1 0','20 2 ??? 1 0')}],
  [good,{name:'November.pdf',text:document('November','1 001 Satu 20 2 3 1 0')}],
  [{...good,text:document().replace('30 Oktober','32 Oktober')}],
  [{...good,text:document('Januari')}],
  [{...good,text:'Scan tanpa teks'}],
  [{...good,text:document().replace('20 2 3 1 0','20 20 20 20 20')}],
  [{...good,text:document().replace('Ijin    Sakit','Sakit    Ijin')}]
 ];
 const results=php(`$out=[];foreach($d['invalid'] as $files){try{rai_pdf_preview($d['reports'],$files,$d['context']);$out[]=false;}catch(RuntimeException $e){$out[]=true;}}echo json_encode($out);`,{reports,context,invalid});
 assert.ok(results.every(Boolean),JSON.stringify(results));
});
function makePdf(text){
 const widths=[5,10,25,8,8,8,8,8];
 const line=values=>values.map((v,i)=>v.padEnd(widths[i])).join('');
 text=text.split('\n').map(row=>row.startsWith('No ')?line(['No','N I S','Nama','Hadir','Ijin','Sakit','Alpa','Cuti']):/^\d+ /.test(row)?line(row.split(' ')):row).join('\n');
 const escape=s=>s.replace(/([\\()])/g,'\\$1');
 const stream='BT /F1 10 Tf 40 790 Td 14 TL\n'+text.split('\n').map((line,i)=>(i?'T* ':'')+'('+escape(line)+') Tj').join('\n')+'\nET';
 const objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 900] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>','<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>',`<< /Length ${Buffer.byteLength(stream)} >>\nstream\n${stream}\nendstream`];
 let pdf='%PDF-1.4\n',offsets=[0];objects.forEach((obj,i)=>{offsets.push(Buffer.byteLength(pdf));pdf+=`${i+1} 0 obj\n${obj}\nendobj\n`;});
 const xref=Buffer.byteLength(pdf);pdf+=`xref\n0 6\n0000000000 65535 f \n`+offsets.slice(1).map(n=>String(n).padStart(10,'0')+' 00000 n \n').join('')+`trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`;return pdf;
}
test('Extract a real PDF with local pdftotext and parse it end to end',()=>{
 const dir=fs.mkdtempSync(path.join(os.tmpdir(),'rai-pdf-test-'));const file=path.join(dir,'presensi.pdf');
 try{
  fs.writeFileSync(file,makePdf(document()));
  const result=php(`$text=rai_pdf_text($d['path']);echo json_encode(rai_pdf_preview($d['reports'],[['name'=>'presensi.pdf','text'=>$text]],$d['context']));`,{path:file,reports,context});
  assert.equal(result.rows[1].sakit,3);assert.equal(result.rows[1].izin,2);assert.equal(result.rows[1].alfa,1);
  fs.writeFileSync(file,makePdf(''));
  const rejected=php(`try{rai_pdf_text($d['path']);echo 'false';}catch(RuntimeException $e){echo 'true';}`,{path:file});assert.equal(rejected,true);
 }finally{fs.unlinkSync(file);fs.rmdirSync(dir);}
});
