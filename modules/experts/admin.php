<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once __DIR__.'/model.php';
$notice='';$error=false;
$collection=filter_var($_GET['collection'] ?? $_POST['collection'] ?? 0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])?:0;
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '')==='POST') {
        sps_admin_post();
        if ($act==='save_collection') $collection=cms_profile_save_collection($_POST);
        elseif ($act==='save_field') cms_profile_save_field($_POST);
        elseif ($act==='save_profile') cms_profile_save($_POST);
        elseif ($act==='save_translation') {
            $profileId=cms_profile_save_translation($_POST);
            header('Location: module.php?module=experts&act=translation&collection='.$collection.'&profile='.$profileId.'&translation_locale='.rawurlencode(cms_language($_POST['translation_locale'])),true,303);exit;
        }
        elseif ($act==='delete_profile') cms_profile_delete(cms_profile_id($_POST['collection']??null),cms_profile_id($_POST['profile']??null),cms_profile_id($_POST['revision']??null));
        else throw new InvalidArgumentException('Unknown action.');
        header('Location: module.php?module=experts&collection='.$collection.($act==='save_field'?'&act=fields':''),true,303);exit;
    }
} catch(Throwable $e) {
    $error=true;$notice=$e instanceof PDOException?'Не удалось сохранить данные: проверьте уникальность значений.':$e->getMessage();
    http_response_code($e instanceof InvalidArgumentException?422:409);
}
try {
    $db=cms_profiles_db();$collections=cms_profile_collections();
    $selected=$collection?cms_profile_collection($db,$collection):null;
    if ($selected) {$selected['labels']=json_decode($selected['labels_json'],true,32,JSON_THROW_ON_ERROR);$selected['label']=cms_profile_label($selected['labels_json']);}
    $recordEditor=in_array($act,['profile','save_profile','translation','save_translation'],true);
    $fields=$selected&&in_array($act,['fields','save_field','profile','save_profile'],true)?cms_profile_fields($db,$collection,true):[];
    $number=filter_var($_GET['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    $page=$selected&&!$recordEditor&&!in_array($act,['fields','save_field'],true)?cms_profiles_page($db,$collection,$number,50):['items'=>[],'pages'=>1,'number'=>1,'total'=>0];
    $profileId=filter_var($_GET['profile']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])?:0;
    $profile=$selected&&$profileId?cms_profile_get($db,$collection,$profileId):null;
    $translationLocale=in_array($act,['translation','save_translation'],true)?cms_language($_GET['translation_locale']??$_POST['translation_locale']??cms_locale()):cms_locale();
    $translation=$profile&&in_array($act,['translation','save_translation'],true)?cms_profile_translation_model($db,$collection,$profileId,$translationLocale):null;
    $vm=['translation'=>$translation,'translation_locale'=>$translationLocale,'collections'=>$collections,'collection'=>$selected,'fields'=>$fields,'page'=>$page,'profile'=>$profile,
        'collection_id'=>$collection,'act'=>$act,'notice'=>$notice,'error'=>$error,'csrf'=>$_SESSION['csrf'],'types'=>cms_profile_types(),
        'languages'=>cms_languages(),'locale'=>cms_locale()];
} catch(Throwable $e) {
    http_response_code(503);$vm=['error'=>true,'notice'=>$e instanceof PDOException?'Хранилище профилей недоступно.':$e->getMessage(),'collections'=>[],'collection'=>null];
}
require DR.'/templates/admin/profiles.php';
