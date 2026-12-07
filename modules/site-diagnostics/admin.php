<?php
if (!defined('DR')||($status??'')!=='admin'||!Module::enabled('site-diagnostics')) {http_response_code(403);return;}
require_once DR.'/system/core/diagnostics/crawl.php';
require_once __DIR__.'/report.php';
$h='cms_h';$t=static fn(string $key): string=>cms_mt('site-diagnostics',$key,$key);
$method=$_SERVER['REQUEST_METHOD']??'GET';$views=['index','crawl','sources','history','settings'];
$view=$method==='POST'?($_POST['return_view']??'index'):($act??'index');
if (!is_string($view)||!in_array($view,$views,true)) $view='index';
$secure=sps_admin_transport_allowed(HTTPS,$_SERVER);$db=cms_db();$notice='';$failure=false;$report=null;$profile=null;$sources=null;$ids=[];
$origins=cms_transaction($db,static fn(PDO $db)=>cms_diag_crawl_hosts($db));
if ($view==='history') foreach(cms_diag_crawl_profiles() as $retained=>$unused) $origins[$retained]??=[];
$origin=$method==='POST'?($_POST['origin']??null):($_GET['origin']??array_key_first($origins));
if (!is_string($origin)||!isset($origins[$origin])) {http_response_code(400);echo '<p role="alert">'.$h($t('origin_unavailable')).'</p>';return;}
$base=sps_admin_module_url('site-diagnostics',$view).'&origin='.rawurlencode($origin);
$actionUrl=static fn(string $name): string=>sps_admin_module_url('site-diagnostics',$name);
$sourcePage=max(1,filter_var($_GET['source_page']??1,FILTER_VALIDATE_INT)?:1);
$reportLanguage=cms_ui_locale();if(!in_array($reportLanguage,['en','ru','de','fr','it','be'],true)) $reportLanguage=cms_diag_language();
$translatedId=null;$feedback=null;$feedbackRefs=[];$id=null;
try {
    if ($method==='POST') {
        sps_admin_post();if (!$secure||!cms_module_owner_session($db)) throw new DomainException('Owner HTTPS required.');
        if ($act==='translate_import') {
            $candidate=$_POST['snapshot']??null;
            if(!is_string($candidate)) throw new InvalidArgumentException('Invalid browser snapshot.');
            $saved=cms_diag_snapshot($candidate);
            if(cms_diag_snapshot_kind($saved)!=='browser'||cms_diag_snapshot_origin($saved)!==$origin) throw new DomainException('Browser snapshot origin mismatch.');
            $translatedId=$candidate;$view='history';
            $translation=cms_diag_browser_translate($reportLanguage);
            $notice=$t('translation.'.$translation['state']);$failure=!in_array($translation['state'],['ok','source'],true);
        }
        elseif ($act==='run_kernel') {cms_diag_run(true);$notice=cms_t('saved');}
        else {
            $revision=$_POST['revision']??null;if (!is_string($revision)) throw new InvalidArgumentException('Invalid profile revision.');
            if ($act==='step') cms_diag_crawl_poll($db,$origin,$revision);
            else cms_diag_crawl_change($db,$origin,$act==='save_profile'?'settings':$act,$revision,$_POST);
            $notice=cms_t('saved');
        }
    }
    $profile=cms_diag_crawl_profile($origin);$ids=mod_site_diagnostics_history($origin,$view==='crawl'?'crawl':null);
    $id=$_GET['snapshot']??($view==='history'?($ids[0]??null):(($profile['last_snapshot']!==null&&in_array($profile['last_snapshot'],$ids,true))?$profile['last_snapshot']:($ids[0]??null)));
    if ($method==='POST') $id=$translatedId??($act==='run_kernel'&&$view!=='crawl'?cms_diag_latest_monitor_id():((isset($profile['last_snapshot'])&&in_array($profile['last_snapshot'],$ids,true))?$profile['last_snapshot']:($ids[0]??null)));
    if ($id!==null) {
        if (!is_string($id)||!in_array($id,$ids,true)) throw new InvalidArgumentException('Invalid diagnostic snapshot.');
        $report=cms_diag_snapshot($id);
    }
    if ($method==='GET'&&($_GET['feedback_preview']??null)==='1') {
        if (!$secure||!cms_module_owner_session($db)||!in_array($view,['index','crawl','history'],true)||$report===null||$id===null)
            throw new DomainException('Owner feedback preview unavailable.');
        $feedbackRefs=mod_site_diagnostics_feedback_refs($_GET['findings']??null);
        $feedback=mod_site_diagnostics_feedback_body($id,$origin,$report,$feedbackRefs);
    }
    if ($view==='sources') $sources=cms_diag_module_observations($db,$origin,$sourcePage,25);
} catch(Throwable $e) {
    if ($method==='POST') http_response_code($e instanceof InvalidArgumentException?422:($e instanceof DomainException?409:503));
    $failure=true;$notice=$t('operation_unavailable');$feedback=null;$feedbackRefs=[];
    error_log('CMS: diagnostics module operation unavailable: '.get_class($e));
    try {$profile=cms_diag_crawl_profile($origin);}catch(Throwable){}
}
$stateLabels=[];foreach(['ok','warning','error','unavailable','disabled'] as $state) $stateLabels[$state]=$t($state);
$labels=['php_syntax'=>cms_mt('diagnostics','php_syntax'),'js_syntax'=>cms_mt('diagnostics','js_syntax'),'browser_source_candidates'=>cms_mt('diagnostics','browser_candidates'),
    'http_csp'=>cms_mt('diagnostics','http_csp'),'browser_trusted_types'=>cms_mt('diagnostics','browser_trusted_types'),'http_probe'=>$t('http_probe'),
    'php_version'=>'PHP','sqlite_version'=>'SQLite','db_version'=>cms_t('schema_installed'),'db_schema'=>cms_t('schema_status'),
    'db_bytes'=>cms_t('db_size_bytes'),'db_reusable_bytes'=>cms_t('db_reusable_bytes'),'db_full_check'=>cms_t('db_check_full'),'db_foreign_keys'=>cms_t('db_check_relations')];
$scalar=static function($v): string {return $v===null?'—':(is_bool($v)?cms_t($v?'yes':'no'):(is_scalar($v)?(string)$v:json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)));};
$controls=static function(string $action,string $label) use($h,$actionUrl,$origin,$profile,$secure,$view): void {
    if ($profile===null) return;
    echo '<form method="post" action="'.$h($actionUrl($action)).'">'.sps_admin_csrf_input().'<input type="hidden" name="origin" value="'.$h($origin).'">'.
        '<input type="hidden" name="revision" value="'.$h($profile['revision']).'"><input type="hidden" name="return_view" value="'.$h($view).'">'.
        '<button'.($secure?'':' disabled').'>'.$h($label).'</button></form>';
};
$crawl=$report['facts']['site_crawl']['value']??null;$browser=$report['facts']['site_browser']['value']??null;
$browserText=$browser===null?null:cms_diag_browser_translation_projection($browser,$reportLanguage);
require DR.'/templates/admin/modules/site-diagnostics/panel.php';
