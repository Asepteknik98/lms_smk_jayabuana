const {test}=require('node:test');
const assert=require('node:assert/strict');
const {spawnSync}=require('node:child_process');
test('Teacher dropdown reads master data, restores choice and fixes school identity',()=>{
const php=String.raw`<?php
require 'config/database.php';require 'includes/rapor_identity_fields.php';$db=Database::getInstance();
$db->exec('CREATE TEMPORARY TABLE guru(id INT PRIMARY KEY,nama_lengkap VARCHAR(100))');
$db->exec("INSERT INTO guru VALUES(1,'Guru Satu'),(2,'Guru Dua & Contoh')");
function ck($v){if(!$v)throw new RuntimeException('Identity field assertion failed');}
ck(rapor_selected_teacher($db,['wali_guru_id'=>'2'])==='Guru Dua & Contoh');
foreach(['999',[], '-1','abc'] as $bad){try{rapor_selected_teacher($db,['wali_guru_id'=>$bad]);throw new LogicException('Invalid teacher accepted');}catch(RuntimeException $e){if($e instanceof LogicException)throw $e;}}
foreach([['nama_wali_kelas'=>'Guru Satu'],['wali_guru_id'=>1]] as $values){
    ob_start();rapor_identity_fields($db,'batch',$values);$html=ob_get_clean();
    ck(str_contains($html,'name="wali_guru_id"')&&str_contains($html,'value="1" selected'));
    ck(str_contains($html,'Guru Dua &amp; Contoh'));
    ck(str_contains($html,'value="AAN ANGSORI, M.Pd" readonly')&&str_contains($html,'value="Kabupaten Tangerang" readonly'));
}
ob_start();rapor_identity_fields($db,'student',['wali_guru_id'=>1],['wali_guru_id'=>'2']);$html=ob_get_clean();ck(str_contains($html,'value="2" selected'));
echo 'PASS';
?>`;
const r=spawnSync(process.env.PHP_BINARY||'C:\\xampp\\php\\php.exe',[],{input:php,encoding:'utf8'});
assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'PASS');
});
