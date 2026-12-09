<?php
require_once __DIR__.'/core/vendor-catalog-intake.php';
require_once __DIR__.'/private-storage.php';

function sps_admin_vendor_upload(): string {
    $file=$_FILES['package']??null;
    if(!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||
        !is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name']))
        throw new DomainException('mt_upload_error');
    $path=realpath($file['tmp_name']);
    if($path===false)throw new DomainException('mt_upload_error');
    cms_vendor_archive_size($path);
    return $path;
}
function sps_admin_vendor_preparation(string $method): array {
    $vm=['review'=>null,'offer'=>null,'error'=>'','notice'=>null,'prepared'=>['rows'=>[],'issues'=>[]]];
    if($method==='POST') {
        sps_admin_post();
        try {
            $action=$_POST['vendor_action']??null;
            if($action==='review') {
                unset($_SESSION['vendor_prepare_offer']);
                $review=cms_vendor_zip_review(sps_admin_vendor_upload());
                $vm['review']=$review;
                $offer=cms_vendor_preparation_offer($review);
                if($offer!==null&&cms_vendor_preparation_pinned($offer)) {
                    $_SESSION['vendor_prepare_offer']=$offer;$vm['offer']=$offer;
                }
            } elseif(in_array($action,['prepare','prepare_catalog','discard'],true)) {
                if(!sps_admin_password_verify($_POST['password']??null,$GLOBALS['Config']->adminPassword))
                    throw new DomainException('mt_denied');
                if($action==='prepare') {
                    $offer=$_SESSION['vendor_prepare_offer']??null;
                    if(!is_array($offer)||!is_string($_POST['sha256']??null)||$_POST['sha256']!==($offer['sha256']??null))
                        throw new DomainException('mt_stale');
                    $receipt=cms_vendor_prepare_archive(sps_private_area('vendor-packages'),sps_admin_vendor_upload(),$offer);
                    unset($_SESSION['vendor_prepare_offer']);
                    $_SESSION['vendor_prepare_notice']=['id'=>$receipt['id'],'key'=>'up_vendor_prepared'];
                } elseif($action==='prepare_catalog') {
                    $row=cms_vendor_catalog_selection($_POST['id']??null,$_POST['version']??null,$_POST['sha256']??null);
                    $receipt=cms_vendor_prepare_catalog_archive(sps_private_area('vendor-packages'),$row);
                    unset($_SESSION['vendor_prepare_offer']);
                    $_SESSION['vendor_prepare_notice']=['id'=>$receipt['id'],'key'=>'up_vendor_prepared'];
                } else {
                    $id=$_POST['id']??null;$sha=$_POST['sha256']??null;
                    if(!is_string($id)||!is_string($sha))throw new DomainException('mt_stale');
                    cms_vendor_prepare_discard(sps_private_area('vendor-packages'),$id,$sha);
                    $_SESSION['vendor_prepare_notice']=['id'=>$id,'key'=>'up_vendor_discarded'];
                }
                header('Location: /vid/update.php?kind=vendor#vendor-preparation',true,303);exit;
            } else throw new DomainException('mt_stale');
        } catch(Throwable $e) {
            $vm['error']=in_array($e->getMessage(),['mt_denied','mt_stale','mt_upload_error','mt_wrong_sha','up_offline'],true)?
                $e->getMessage():($e->getMessage()==='up_existing'?'up_vendor_prepared_exists':'up_vendor_review_error');
            error_log('Vendor package request rejected: '.get_class($e));
            http_response_code(409);
        }
    }
    if($method==='GET') {
        $vm['notice']=$_SESSION['vendor_prepare_notice']??null;
        unset($_SESSION['vendor_prepare_notice']);
    }
    try {$vm['prepared']=cms_vendor_preparation_list(sps_data_path('private/vendor-packages'));}
    catch(Throwable $e) {$vm['error']='up_vendor_prepared_error';}
    return $vm;
}
