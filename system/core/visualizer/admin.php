<?php
// SPDX-License-Identifier: MIT
// Owner preview and revision-bound presentation preferences.
if(!defined('DR')||($GLOBALS['status']??null)!=='admin') {http_response_code(403);return;}
require_once dirname(__DIR__).'/module-api.php';
if(!defined('HTTPS')||!HTTPS||!cms_module_owner_session(cms_db())) {http_response_code(403);return;}
header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');
require_once __DIR__.'/browser-panel.php';
require_once __DIR__.'/admin-preview.php';
require_once __DIR__.'/saved-views.php';
require_once dirname(__DIR__,2).'/content-backup.php';
$demo=$_GET['demo']??'chart';
$choices=['chart'=>'visualizer_demo_chart','map'=>'visualizer_demo_map','linked'=>'visualizer_demo_linked'];
if(cms_core_service_block_state('geometry',cms_db())==='ready') $choices['camera']='visualizer_demo_camera';
if(is_file(__DIR__.'/admin-sky.php')&&cms_core_service_block_state('astronomy',cms_db())==='ready')
    $choices['sky']='visualizer_sky';
if(is_file(__DIR__.'/admin-terrain.php')&&cms_core_service_block_state('position',cms_db())==='ready')
    $choices['terrain']='visualizer_terrain';
if(is_file(__DIR__.'/admin-terrain-region.php')&&cms_core_service_block_state('position',cms_db())==='ready')
    $choices['terrain-region']='visualizer_terrain_region';
if(!is_string($demo)||!isset($choices[$demo])) {http_response_code(400);return;}
$h='cms_h';$tr=static fn($k)=>cms_h(cms_t($k));$az='45';$el='40';
if($demo==='camera') {
    foreach(['azimuth'=>['45',360],'elevation'=>['40',90]] as $key=>[$default,$max]) {
        $raw=$_GET[$key]??$default;
        if(!is_string($raw)||!preg_match('/^(?:0|[1-9][0-9]{0,2})$/D',$raw)||(int)$raw>$max) {
            http_response_code(400);return;
        }
        if($key==='azimuth') $az=$raw;else $el=$raw;
    }
}
echo '<section class="content">'.(in_array($demo,['sky','terrain','terrain-region'],true)?'':'<p>'.$tr('visualizer_demo_help').'</p>').'<form method="get" class="core-inline">'.
    '<input type="hidden" name="view" value="visualizer"><label>'.$tr('visualizer_demo_kind').'<select name="demo">';
foreach($choices as $key=>$label) echo '<option value="'.$h($key).'"'.($demo===$key?' selected':'').'>'.$tr($label).'</option>';
echo '</select></label>';
if($demo==='camera') foreach(['azimuth'=>['visualizer_azimuth',$az,360],'elevation'=>['visualizer_elevation',$el,90]] as $key=>[$label,$value,$max])
    echo '<label>'.$tr($label).'<input type="number" name="'.$h($key).'" min="0" max="'.$max.'" value="'.$h($value).'" required></label>';
echo '<button>'.$tr('visualizer_preview').'</button></form>';
try {
    if($demo==='sky') {
        require __DIR__.'/admin-sky.php';echo '</section>';return;
    }
    if($demo==='terrain') {
        require __DIR__.'/admin-terrain.php';echo '</section>';return;
    }
    if($demo==='terrain-region') {
        require __DIR__.'/admin-terrain-region.php';echo '</section>';return;
    }
    if($demo==='linked') {
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {sps_admin_post();throw new InvalidArgumentException('visualizer_linked_read_only');}
        $visualizerPair=cms_visualizer_admin_linked_preview(cms_t('visualizer_demo_chart'),cms_t('visualizer_demo_map'),cms_t('visualizer_demo_help'));
        require DR.'/templates/admin/components/visualizer-linked.php';
        echo '</section>';return;
    }
    $r=cms_visualizer_admin_preview($demo,cms_t($choices[$demo]),cms_t('visualizer_demo_help'),$az,$el);
    $scene=$r['scene'];$db=cms_db();
    $slot='demo-'.$demo;$notice='';$error=false;
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
        try {
            sps_admin_post();
            $action=$_POST['visualizer_action']??null;$rev=$_POST['visualizer_revision']??null;
            if(!in_array($action,['save','clear'],true)||!is_string($rev)||
                !preg_match('/^(?:0|[1-9][0-9]{0,17})$/D',$rev))
                throw new InvalidArgumentException('visualizer_saved_action');
            $entry=null;
            if($action==='save') {
                $raw=$_POST['visualizer_entry']??null;
                if(!is_string($raw)||strlen($raw)>16384) throw new InvalidArgumentException('visualizer_saved_entry');
                $entry=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
                if(!is_array($entry)) throw new InvalidArgumentException('visualizer_saved_entry');
            }
            $lock=sps_backup_lock(false);
            try {cms_transaction($db,static fn(PDO $db)=>cms_visualizer_saved_write_inside($db,$slot,(int)$rev,$scene,$entry));}
            finally {fclose($lock);}
            $notice=cms_t('settings_saved_notice');
        } catch(Throwable $e) {$error=true;$notice=cms_t('request_rejected');error_log('CMS: visualizer settings failed: '.get_class($e));}
    }
    $saved=cms_transaction($db,'cms_visualizer_saved_snapshot');
    $restored=cms_visualizer_saved_restore($scene,$saved['slots'][$slot]??null);
    if($notice!=='') echo '<p role="'.($error?'alert':'status').'">'.$h($notice).'</p>';
    $visualizerModel=cms_visualizer_browser_model($scene,array_column($scene['layers'],'id'),$restored['view']);
    $visualizerSave=['url'=>'core.php?'.http_build_query(['view'=>'visualizer','demo'=>$demo,
        'azimuth'=>$az,'elevation'=>$el],'','&',PHP_QUERY_RFC3986),'revision'=>$saved['revision'],
        'has_saved'=>isset($saved['slots'][$slot])];
    require DR.'/templates/admin/components/visualizer-panel.php';
} catch(Throwable $e) {echo '<p role="alert">'.$tr('request_rejected').'</p>';error_log('CMS: visualizer preview failed: '.get_class($e));}
echo '</section>';
