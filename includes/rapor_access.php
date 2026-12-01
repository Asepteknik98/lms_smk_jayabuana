<?php
class RaporAccessDenied extends RuntimeException {}

function rapor_is_teacher(): bool {return (int)($_SESSION['role_id']??0)===2;}
function rapor_teacher_assignments(PDO $db): array {
    if(!rapor_is_teacher())return [];
    if(!rapor_admin_ready($db))return [];
    $q=$db->prepare('SELECT a.kelas_id,a.tahun_ajaran,a.semester,a.jenis,a.wali_guru_id,a.nama_wali_kelas,k.nama_kelas FROM rapor_administrasi a JOIN guru g ON g.id=a.wali_guru_id JOIN kelas k ON k.id=a.kelas_id WHERE g.user_id=? ORDER BY a.tahun_ajaran DESC,a.semester,a.jenis,k.nama_kelas');
    $q->execute([(int)($_SESSION['user_id']??0)]);return $q->fetchAll();
}
function rapor_assignment_assert(PDO $db,int $kelas,string $tahun,string $semester,string $jenis): void {
    if(!rapor_is_teacher())return;
    if(rapor_admin_ready($db)){
        $q=$db->prepare('SELECT a.id FROM rapor_administrasi a JOIN guru g ON g.id=a.wali_guru_id WHERE a.kelas_id=? AND a.tahun_ajaran=? AND a.semester=? AND a.jenis=? AND g.user_id=?'.($db->inTransaction()?' FOR UPDATE':''));
        $q->execute([$kelas,$tahun,$semester,$jenis,(int)($_SESSION['user_id']??0)]);if($q->fetchColumn())return;
    }
    throw new RaporAccessDenied('Anda belum ditugaskan admin untuk rapor kelas, tahun ajaran, semester, dan jenis '.$jenis.' ini. Hubungi admin untuk mendapatkan penugasan.');
}
function rapor_assignment_page(PDO $db,int $kelas,string $tahun,string $semester,string $jenis): void {
    try{rapor_assignment_assert($db,$kelas,$tahun,$semester,$jenis);}
    catch(RaporAccessDenied $e){http_response_code(403);$assignmentMessage=$e->getMessage();require __DIR__.'/rapor_assignment_notice.php';exit;}
}
function rapor_assignment_choices(array $assignments,string $tahun,string $semester,string $jenis): array {
    $classes=[];foreach($assignments as $a)if($a['tahun_ajaran']===$tahun&&$a['semester']===$semester&&$a['jenis']===$jenis)$classes[(int)$a['kelas_id']]=['id'=>(int)$a['kelas_id'],'nama_kelas'=>$a['nama_kelas']];
    return array_values($classes);
}
function rapor_assignment_identity(PDO $db,int $kelas,string $tahun,string $semester,string $jenis): array {
    rapor_assignment_assert($db,$kelas,$tahun,$semester,$jenis);
    $settings=rapor_admin_load($db,$kelas,$tahun,$semester,$jenis,$db->inTransaction());
    $q=$db->prepare('SELECT id,nama_lengkap FROM guru WHERE id=?');$q->execute([(int)($settings['wali_guru_id']??0)]);$teacher=$q->fetch();
    if(!$teacher)throw new RaporAccessDenied('Guru penanggung jawab rapor belum ditetapkan admin.');
    return ['wali_guru_id'=>(int)$teacher['id'],'nama_wali_kelas'=>$teacher['nama_lengkap']];
}
function rapor_assignment_filter_form(PDO $db,array &$classes,array &$years,string &$tahun,string &$semester,string &$jenis,int $kelas): array {
    if(!rapor_is_teacher())return ['semester'=>['Ganjil','Genap'],'jenis'=>['UTS','UAS']];
    $assignments=rapor_teacher_assignments($db);
    if(!$assignments){$assignmentMessage='Anda belum mendapat penugasan rapor. Hubungi admin untuk menetapkan kelas, semester, dan jenis UTS/UAS Anda.';require __DIR__.'/rapor_assignment_notice.php';exit;}
    $input=($_SERVER['REQUEST_METHOD']??'GET')==='POST'?$_POST:$_GET;
    if(!isset($input['tahun_ajaran']))$tahun=$assignments[0]['tahun_ajaran'];
    $years=array_values(array_unique(array_column($assignments,'tahun_ajaran')));
    $inYear=array_values(array_filter($assignments,static fn($a)=>$a['tahun_ajaran']===$tahun));
    $semesters=array_values(array_unique(array_column($inYear,'semester')));
    if(!isset($input['semester']))$semester=$semesters[0]??$semester;
    $inSemester=array_values(array_filter($inYear,static fn($a)=>$a['semester']===$semester));
    $types=array_values(array_unique(array_column($inSemester,'jenis')));
    if(!isset($input['jenis']))$jenis=$types[0]??$jenis;
    $ids=array_column(rapor_assignment_choices($assignments,$tahun,$semester,$jenis),'id');
    $classes=array_values(array_filter($classes,static fn($c)=>in_array((int)$c['id'],$ids,true)));
    if($kelas)rapor_assignment_page($db,$kelas,$tahun,$semester,$jenis);
    return ['semester'=>$semesters,'jenis'=>$types];
}
