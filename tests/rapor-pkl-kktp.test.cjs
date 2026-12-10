const {test}=require('node:test'),assert=require('node:assert/strict'),{spawnSync}=require('node:child_process');
test('PKL KKTP is always 75 in blank drafts, payload validation, import input, editor and print without changing grades',()=>{
const php=String.raw`<?php
require 'config/helper.php';require 'includes/rapor_pkl_import.php';require 'includes/rapor_pkl_print.php';
function ck($value,$message){if(!$value)throw new RuntimeException($message);}
$db=new class extends PDO { public function __construct(){} public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{return new class extends PDOStatement {public function __construct(){} public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return [['id'=>1,'nama_lengkap'=>'Guru Uji']];}};}};
$d=pkl_blank();ck(array_column($d['nilai'],'iktp')===array_fill(0,7,75),'New draft defaults');
foreach($d['nilai'] as &$v){$v['iktp']=null;$v['nilai']=80;$v['nama_guru']='Guru Uji';$v['deskripsi']='Capaian';}unset($v);$p=pki_input($d);ck(array_column($p['nilai'],'iktp')===array_fill(0,7,'75'),'Legacy blank KKTP normalizes for import');
foreach($p['nilai'] as &$v){$v['iktp']='1';$v['guru_id']='1';}unset($v);$payload=pkl_payload($db,$p);ck(array_column($payload['nilai'],'iktp')===array_fill(0,7,75),'Forged manual KKTP ignored');ck(array_column($payload['nilai'],'nilai')===array_fill(0,7,80.0),'Student grades preserved');
$assignment=['nama_kelas'=>'11 TKJ 1','semester'=>'Ganjil','tahun_ajaran'=>'2026/2027','terkunci'=>0,'aktif'=>1,'konsentrasi'=>'TKJ','tempat_terbit'=>'Kabupaten Tangerang','tanggal_terbit'=>'2026-12-18','nama_kepala_sekolah'=>'Kepala','nama_wali_kelas'=>'Wali'];
$student=['nama_lengkap'=>'Siswa Uji'];$report=['id'=>1,'versi'=>1,'payload'=>$d,'nama_siswa'=>'Siswa Uji','nama_kelas'=>'11 TKJ 1','nis'=>'001','nisn'=>'0001'];$teachers=[['id'=>1,'nama_lengkap'=>'Guru Uji']];$error='';$id=1;$sid=1;$hidden=static function(array $fields):void{};$_SERVER['REQUEST_METHOD']='GET';
ob_start();require 'includes/rapor_pkl_editor_view.php';$editor=ob_get_clean();$doc=new DOMDocument();@$doc->loadHTML($editor);$xp=new DOMXPath($doc);ck($xp->query('//input[contains(@name,"[iktp]") and @readonly and @value="75"]')->length===7,'Editor displays readonly 75 even for old drafts');
ob_start();pkl_print_render($assignment,$report);$html=ob_get_clean();@$doc->loadHTML($html);$xp=new DOMXPath($doc);ck($xp->query('//table[@class="pkl-value-table"]/tbody/tr[td[@class="pkl-subject"]]/td[3][normalize-space(.)="75"]')->length===7,'Print shows 75 for all seven subjects');ck(str_contains($html,'>560</td>')&&str_contains($html,'>80</td>'),'Totals exclude KKTP');echo 'PASS';`;
const r=spawnSync('C:/xampp/php/php.exe',[],{input:php,encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stderr,'');assert.equal(r.stdout,'PASS');
});
