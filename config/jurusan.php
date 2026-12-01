<?php
// Shared official master, previously defined only in admin/kelas.php.
function school_jurusan(): array {
    return [
        'TKJ'=>'Teknik Komputer dan Jaringan',
        'DTF'=>'Desain Teknik Furniture',
        'TSM'=>'Teknik Sepeda Motor',
        'TP'=>'Teknik Pengelasan',
        'TPTU'=>'Teknik Pendingin Tata Udara',
        'DPB'=>'Desain Produksi Busana',
        'TPM'=>'Teknik Pemesinan',
        'TKMI'=>'Teknik Kimia Industri',
        'TBKR'=>'Teknik Bodi Kendaraan Ringan',
        'TITL'=>'Teknik Instalasi Tenaga Listrik'
    ];
}
function school_jurusan_name(string $value): string {
    $value=trim($value);
    foreach(school_jurusan() as $code=>$name)if(mb_strtoupper($value)===mb_strtoupper($code)||mb_strtoupper($value)===mb_strtoupper($name))return $name;
    return $value; // Keep historical text until it is explicitly replaced.
}
