<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require DR.'/modules/publication/covers.php';
require DR.'/system/public-routes.php';
function sps_site_file_url($url) {return str_starts_with($url,'/files/')?$url:'';}
function check_neutral($ok,$label): void {if (!$ok) throw new LogicException($label);}
foreach (['newstape','jobs','scientific','events'] as $module) {
    check_neutral(sps_pub_cover_auto($module,'Новости')==='','no automatic image '.$module);
    check_neutral(sps_pub_cover_url($module,'','Новости')==='','no public fallback '.$module);
    check_neutral(sps_pub_cover_draft($module,'/files/previews/preview_001.png','Example')==='/files/previews/preview_001.png','own image preserved '.$module);
    check_neutral(sps_pub_cover_url($module,'/files/photo.jpg','Example')==='/files/photo.jpg','public own image '.$module);
    $form=sps_pub_cover_form($module,'photo','','Example');
    check_neutral(!str_contains($form,'src=""') && str_contains($form,'data-cover-preview hidden'),'empty preview hidden '.$module);
    check_neutral(!str_contains($form,'data-cover-theme'),'no corporate choices '.$module);
}
foreach(sps_job_topics() as $topic) check_neutral($topic['image']==='','no built-in job images');
check_neutral(sps_job_picture(['','Example'])['url']==='','no built-in fallback');
foreach(sps_public_asset_aliases() as $target) check_neutral(!str_contains($target,'templates/sps-expert/'),'no old theme alias');
$registry=require DR.'/system/module-registry.php';
check_neutral(array_keys(array_filter($registry,static fn($r)=>isset($r['theme'])))===['base-minimal'],'only neutral theme registered');
echo "PASS: neutral publication covers, owned media, preview and registry.\n";
