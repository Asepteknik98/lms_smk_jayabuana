<?php
require_once __DIR__.'/../config/auth.php';
require_once __DIR__.'/rapor_autosave.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
try{
    if(!auth_refresh_session()){http_response_code(401);echo json_encode(['ok'=>false,'message'=>'Sesi login berakhir. Masuk kembali sebelum menyimpan.']);exit;}
    if((int)$_SESSION['role_id']!==$autosaveRole){http_response_code(403);echo json_encode(['ok'=>false,'message'=>'Akses simpan rapor tidak diizinkan.']);exit;}
    if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');echo json_encode(['ok'=>false,'message'=>'Gunakan permintaan POST.']);exit;}
    if(!is_string($_POST['csrf_token']??null)||!verify_csrf($_POST['csrf_token'])){http_response_code(403);echo json_encode(['ok'=>false,'message'=>'Sesi formulir tidak valid. Muat ulang halaman.']);exit;}
    echo json_encode(rapor_autosave(Database::getInstance(),$_POST,(int)$_SESSION['user_id']),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}catch(RaporAccessDenied $e){http_response_code(403);echo json_encode(['ok'=>false,'message'=>$e->getMessage()]);}
catch(Throwable $e){$conflict=str_contains($e->getMessage(),'telah diubah')||str_contains($e->getMessage(),'sudah berubah');http_response_code($conflict?409:422);if($e instanceof PDOException)error_log('Autosave rapor: '.$e->getMessage());echo json_encode(['ok'=>false,'message'=>$e instanceof PDOException?'Penyimpanan gagal. Isian tetap ada; silakan coba kembali.':$e->getMessage()]);}
