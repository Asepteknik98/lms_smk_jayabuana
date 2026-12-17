<?php
require_once __DIR__.'/rapor_ekstrakurikuler.php';
require_once __DIR__.'/rapor_print_template.php';
require_once __DIR__.'/../config/jurusan.php';
// Pure rendering: saved subjects and the derived Mulok supplied by the data loader.
/** @param mixed $value Saved report value to escape for HTML output. */
function rapor_print_escape($value): string {
    return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
/** Format academic titles only for display; the rest of the name inherits capitals. */
function rapor_print_person_name(string $name): string {
    $titles=['S.Pd.I','M.Pd.I','S.Kom','M.Kom','S.Pd','M.Pd','S.Psi','M.Psi','S.Sos','M.Sos','S.Ag','M.Ag','S.Si','M.Si','S.E','M.E','S.H','M.H','S.T','M.T','S.M','M.M','S.S','M.S','Drs.','Dra.','Prof.','Dr.'];
    $map=[];foreach($titles as $title)$map[strtoupper(str_replace('.','',$title))]=$title;
    $patterns=array_map(static fn(string $title):string=>str_replace('\\.','\\.\\s*',preg_quote($title,'/')),$titles);
    $pattern='/(?<![\p{L}\p{N}])('.implode('|',$patterns).')(?![\p{L}\p{N}])/iu';
    $parts=preg_split($pattern,$name,-1,PREG_SPLIT_DELIM_CAPTURE);$html='';
    foreach($parts as $i=>$part){
        if($i%2===0){$html.=rapor_print_escape($part);continue;}
        $key=strtoupper(preg_replace('/[.\s]+/u','',$part));
        $html.='<span class="academic-title">'.rapor_print_escape($map[$key]).'</span>';
    }
    return $html;
}
/** Display-only whole numbers; source values and ranking calculations remain untouched.
 * @param mixed $value Saved numeric value; null renders as an empty cell. */
function rapor_print_number($value): string {
    return $value===null?'':number_format(round((float)$value,0,PHP_ROUND_HALF_UP),0,',','.');
}
function rapor_print_date(?string $date): string {
    if(!$date)return '................................';
    $months=[1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
    return $d?$d->format('j').' '.$months[(int)$d->format('n')].' '.$d->format('Y'):'................................';
}
function rapor_print_head_signature(array $report): void {
    $name=trim((string)($report['nama_kepala_sekolah']??''));
    $signature=__DIR__.'/../assets/img/ttd-kepsek.jpeg';
    ?>
    <section class="head-signature" aria-label="Pengesahan Kepala Sekolah">
        <div class="signature-heading">Mengetahui:<br>Kepala Sekolah</div>
        <div class="signature-space" aria-label="<?= is_file($signature)?'Tanda tangan Kepala Sekolah':'Ruang tanda tangan manual Kepala Sekolah' ?>"><?php if(is_file($signature)): ?><img class="head-signature-image" src="../assets/img/ttd-kepsek.jpeg?v=<?= (int)filemtime($signature) ?>" alt="Tanda tangan Kepala Sekolah"><?php endif ?></div>
        <strong><?= rapor_print_person_name($name!==''?$name:'................................') ?></strong>
    </section>
    <?php
}
function rapor_print_table(array $rows,int $level=0): void {
    ?>
    <table class="grades"><colgroup><col style="width:5%"><col style="width:45%"><col style="width:7%"><col style="width:10%"><col style="width:33%"></colgroup>
    <thead><tr><th rowspan="2">NO</th><th rowspan="2">MATA PELAJARAN</th><th colspan="3">NILAI</th></tr><tr><th>KKTP</th><th>NILAI</th><th>DESKRIPSI CAPAIAN PEMBELAJARAN</th></tr></thead>
    <tbody data-grade-body>
    <?php $previousGroup=null;$groupNumber=0;foreach($rows as $i=>$m): $group=$m['kelompok']?:'Mata Pelajaran';$groupTitle=rapor_print_group_title($group);if($previousGroup!==$group):$previousGroup=$group;$groupNumber=0; ?>
    <tr class="group-heading"><td colspan="5"><?= rapor_print_escape($groupTitle) ?></td></tr><?php endif ?>
    <tr data-grade-row data-group="<?= rapor_print_escape($group) ?>" data-group-title="<?= rapor_print_escape($groupTitle) ?>"><td class="center"><?= ++$groupNumber ?></td><td><div class="subject-name"><?= rapor_print_escape($level===11&&in_array(rapor_print_subject_key((string)$m['nama_mapel']),['muatanlokal','mulok'],true)?'SENI BUDAYA':$m['nama_mapel']) ?></div><div class="teacher">Guru: <strong><?= rapor_print_person_name((string)$m['nama_guru']) ?></strong></div></td><td class="center kktp">75</td><td class="score"><?= !empty($m['mulok_otomatis'])&&$m['nilai_akhir']===null?'&mdash;':rapor_print_number($m['nilai_akhir']) ?></td><td class="narrative"><div class="learning-description"><?= nl2br(rapor_print_escape($m['deskripsi']??'')) ?></div></td></tr>
    <?php endforeach ?>
    <?php if(!$rows): ?><tr class="empty-grades"><td colspan="5">Belum ada mata pelajaran tersimpan. Lengkapi dan simpan nilai pada halaman pengisian rapor.</td></tr><?php endif ?>
    </tbody></table>
    <?php
}
function rapor_print_render(array $r): void {
    $titles=$r['judul_cetak']??[];
    $reportTitle=trim($titles['judul']??'')?:'LAPORAN PENCAPAIAN KOMPETENSI PESERTA DIDIK';
    $assessmentTitle=trim($titles['penilaian']??'')?:'PENILAIAN SUMATIF '.($r['jenis']==='UAS'?'AKHIR':'TENGAH').' SEMESTER';
    $concentration=mb_strtoupper(school_jurusan_name(trim($titles['konsentrasi']??'')?:($r['jurusan']?:'—')),'UTF-8');
    $rows=$r['mapel']?: (rapor_print_level($r)?[]:rapor_print_template_rows([]));$complete=(bool)$rows;$sum=0;$academicCount=count($rows);
    foreach($rows as $m){if($m['nilai_akhir']===null)$complete=false;else $sum+=round((float)$m['nilai_akhir'],0,PHP_ROUND_HALF_UP);}
    // Mulok mirrors an existing subject, so it does not count its score twice.
    if(!empty($r['mulok'])){
        $hasMulok=false;foreach($rows as $row)if(rapor_print_subject_key($row['nama_mapel'])===rapor_print_subject_key($r['mulok']['nama_mapel'])){$hasMulok=true;break;}
        if(!$hasMulok)$rows[]=$r['mulok'];
    }
    $rows=rapor_print_apply_source_values(rapor_print_template_rows($rows,$r),$r);
    // Presentation only: regular grade 12 no longer displays the local-content section.
    if(rapor_print_level($r)===12)$rows=array_values(array_filter($rows,static fn(array $row):bool=>
        rapor_print_group_title((string)($row['kelompok']??''))!=='C. Muatan Lokal'
        &&rapor_print_subject_title((string)($row['nama_mapel']??''),12)!=='Rampak Bedug'));
    if(!empty($r['print_source_values'])){
        // Totals follow the displayed academic values; derived Mulok is not counted twice.
        $academic=array_values(array_filter($rows,static fn($row)=>$row['kelompok']!=='Mulok'&&empty($row['mulok_otomatis'])));
        $complete=(bool)$academic;$academicCount=count($academic);$sum=0;
        foreach($academic as $row){if($row['nilai_akhir']===null)$complete=false;else $sum+=round((float)$row['nilai_akhir'],0,PHP_ROUND_HALF_UP);}
    }

    ?>
    <article class="report" aria-label="Rapor <?= rapor_print_escape($r['nama_siswa']) ?>">
    <?php for($page=1;$page<=2;$page++): ?>
    <section class="sheet sheet-<?= $page ?>" aria-label="Halaman <?= $page ?>">
    <img class="sheet-watermark" src="../assets/img/jb.png" alt="" aria-hidden="true" draggable="false">
    <div class="sheet-content">
    <?php if(is_file(__DIR__.'/../assets/img/rapor-header.png')): ?>
    <header class="letterhead" data-image-header><img src="../assets/img/rapor-header.png?v=<?= (int)filemtime(__DIR__.'/../assets/img/rapor-header.png') ?>" width="3463" height="588" alt="Kop SMKS Jaya Buana dan logo mitra"></header>
    <?php else: ?>
    <header class="letterhead"><img src="../assets/img/jb.png" alt="Logo SMKS Jaya Buana"><div><div class="foundation">YAYASAN PONPES RIYADLUL JANNAH</div><div class="school-name">SMKS JAYA BUANA</div><div class="address">Jl. Bedeng - Tamiang KM. 01, Ds. Kemuning<br>Kec. Kresek, Kab. Tangerang, Prov. Banten 15620</div><em>“Muda - Mandiri - Maju”</em></div></header>
    <div class="ornament"></div>
    <?php endif ?>
    <h1><?= rapor_print_escape($reportTitle) ?><br><?= rapor_print_escape($assessmentTitle) ?></h1>
    <h2>KONSENTRASI KEAHLIAN: <?= rapor_print_escape($concentration) ?></h2>
    <div class="identity"><dl><dt>Nama Siswa</dt><dd>: <?= rapor_print_escape($r['nama_siswa']) ?></dd><dt>NIS</dt><dd>: <?= rapor_print_escape($r['nis']) ?></dd><dt>NISN</dt><dd>: <?= rapor_print_escape($r['nisn']) ?></dd></dl><dl><dt>Kelas</dt><dd>: <?= rapor_print_escape($r['nama_kelas']) ?></dd><dt>Semester</dt><dd>: <?= $r['semester']==='Genap'?'2 (Genap)':'1 (Ganjil)' ?></dd><dt>Tahun Ajaran</dt><dd>: <?= rapor_print_escape($r['tahun_ajaran']) ?></dd></dl></div>
    <?php if($page===1): ?>
    <?php rapor_print_table($rows,rapor_print_level($r)); ?>
    <table class="totals"><colgroup><col style="width:57%"><col style="width:10%"><col style="width:33%"></colgroup><tr><th>JUMLAH</th><td><?= $complete?rapor_print_number($sum):'' ?></td><td></td></tr><tr><th>RATA-RATA</th><td><?= $complete?rapor_print_number($sum/$academicCount):'' ?></td><td></td></tr><?php $rankInfo=$r['peringkat']??[];$rank=$rankInfo['peringkat']??null;$showRank=$rank!==null&&(int)$rank>=1&&(int)$rank<=10; ?><tr class="ranking-total"><th>Peringkat kelas<?= $showRank&&!empty($rankInfo['sementara'])?' (sementara)':'' ?></th><td class="ranking-value"><?= $showRank?(int)$rank:'-' ?></td><td><?= $showRank?'dari '.(int)($rankInfo['peserta']??0).' siswa':'' ?></td></tr></table>
    <?php else: ?>
    <h3>D. EKSTRAKURIKULER</h3>
    <div class="extra-columns">
    <?php $extras=rapor_ekstra_template($r['ekstra']);$half=11;foreach([array_slice($extras,0,$half),array_slice($extras,$half)] as $col=>$activities): ?>
    <table class="extras"><thead><tr><th>NO</th><th>KEGIATAN EKSTRAKURIKULER</th><th>NILAI</th></tr></thead><tbody><?php foreach($activities as $i=>$e): ?><tr><td class="center"><?= $col*$half+$i+1 ?></td><td><?= rapor_print_escape($e['nama_kegiatan']) ?></td><td class="center"><?= rapor_print_escape(($e['grade']??'')!==''?$e['grade']:'-') ?></td></tr><?php endforeach ?></tbody></table>
    <?php endforeach ?>
    </div>
    <div class="notes"><table><thead><tr><th colspan="3">Absensi Kehadiran</th></tr></thead><tbody><?php foreach(['sakit'=>'Sakit','izin'=>'Izin','alfa'=>'Tanpa Keterangan'] as $key=>$label): ?><tr><td><?= $label ?></td><td class="center"><?= (int)$r[$key] ?></td><td>Hari</td></tr><?php endforeach ?></tbody></table><table><thead><tr><th>CATATAN WALI KELAS</th></tr></thead><tbody><tr><td class="narrative homeroom-note"><?= nl2br(rapor_print_escape($r['catatan_wali_kelas']?:'—')) ?></td></tr></tbody></table></div>
    <div class="signatures"><?php rapor_print_head_signature($r); ?><div><div class="signature-heading">Wali Kelas</div><div class="signature-space"></div><strong><?= rapor_print_person_name($r['nama_wali_kelas']?:'................................') ?></strong></div><div><div class="signature-heading">Diberikan di: <?= rapor_print_escape($r['tempat_terbit']?:'................') ?><br>Tanggal: <?= rapor_print_escape(rapor_print_date($r['tanggal_terbit'])) ?><br>Orang Tua/Wali Murid</div><div class="signature-space parent"></div><strong>................................</strong></div></div>
    <?php endif ?>
    </div>
    <footer class="page-footer"><span>RAPORT SMK JAYA BUANA | SEMESTER GANJIL 2026/2027</span><span>Halaman <?= $page ?> / 2</span></footer>
    </section>
    <?php endfor ?>
    </article>
    <?php
}
