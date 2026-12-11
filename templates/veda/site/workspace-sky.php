<?php
// SPDX-License-Identifier: MIT
if(!defined('DR')||veda_workspace_mode($mode??null)===null) {http_response_code(404);return;}
if(!Module::enabled('veda')) {echo '<p role="status">'.veda_workspace_text('unavailable').'</p>';return;}
require_once DR.'/modules/veda/model.php';
require_once DR.'/modules/veda/section-solar-timeline.php';
require_once DR.'/modules/veda/terrain-evidence.php';
require_once __DIR__.'/workspace-evidence-actions.php';
require_once DR.'/system/admin-session.php';
require_once DR.'/system/core/form-values.php';
$actor=veda_workspace_sky_actor(cms_db(),$GLOBALS['User']);
if(!empty($viewportOnly)&&($actor===null||!$actor['owner'])){http_response_code(403);return;}
$h='cms_h';$tr=static fn(string $k):string=>cms_h(cms_t($k));
$t=static fn(string $k):string=>cms_h(cms_mt('veda',$k,$k));$ct=$tr;
// The help and observation form remain accessible without occupying the canvas.
if($actor===null) {
    echo '<p role="status">'.veda_workspace_text('sky_permission').'</p><p><a href="'.$h(cms_ui_path('/account.php')).'">'.$tr('login').'</a></p>';return;
}
if(cms_core_service_block_state('astronomy',cms_db())!=='ready') {echo '<p>'.veda_workspace_text('unavailable').'</p>';return;}
header('Cache-Control: private, no-store');header('Referrer-Policy: same-origin');
$fields=veda_observer_site_defaults(time());
$visualizerTimeline=null;$result=null;$error='';$reviewed=null;$sectionRows=[];$sectionResult=null;
$errorCode='';$stage='request';$solarMode='off';$sectionSolarDynamic=false;$vedaEvidence=null;$vedaEvidenceError=false;
$bodyLabels=[];foreach(cms_visualizer_sky_bodies() as $body) $bodyLabels[$body]=cms_t('visualizer_sky_'.$body);
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    try {
        if($actor['owner']) sps_admin_post();
        elseif(!sps_same_origin()||!cms_form_csrf_valid('veda-observation-v1',$_POST['csrf']??null)){
            http_response_code(403);throw new DomainException('Request denied.');
        }
        if(!$actor['rights']['calculate']){
            http_response_code(403);throw new DomainException('Calculation denied.');
        }
        // Preserve only bounded, display-safe input on a refused calculation.
        foreach($fields as $key=>$default) {
            $value=$_POST[$key]??null;
            if(is_string($default)&&is_string($value)&&strlen($value)<=128) $fields[$key]=$value;
        }
        if(is_array($_POST['sky_bodies']??null)) $fields['sky_bodies']=array_values(array_intersect(
            cms_visualizer_sky_bodies(),array_filter($_POST['sky_bodies'],'is_string')));
        if(($_POST['visualizer_action']??null)!=='veda-sky-preview')
            throw new InvalidArgumentException('Sky preview action required.');
        $post=$_POST;$request=veda_observer_site_request($post,$actor['owner']);
        if($actor['owner']){
            $solarMode=$post['sky_terrain_solar']??'off';
            if(!in_array($solarMode,['off','frames','duration','both'],true))throw new InvalidArgumentException('Solar analysis mode.');
            $sectionMode=$post['sky_section_solar_timeline']??'0';
            if(!in_array($sectionMode,['0','1'],true))throw new InvalidArgumentException('Section solar timeline mode.');
            $sectionSolarDynamic=$sectionMode==='1';
        }
        $heightMode=$request['height_mode'];$input=$request['input'];
        $radius=$post['sky_terrain_radius']??'5000';$offset=$post['sky_ground_offset']??'1.6';
        $angle=$post['sky_section']??'90';
        if(!is_string($radius)||!is_string($offset)||!is_string($angle)||!preg_match('/^(?:0|[1-9][0-9]{0,2})$/D',$angle)||
            (int)$angle>=180||(int)$angle%5!==0)throw new InvalidArgumentException('Observer fields.');
        if(!cms_rate_reserve('veda-workspace-sky',$actor['id'],6,60)||
            (!$actor['owner']&&!cms_rate_reserve('veda-workspace-sky-public','all',60,60))) {
            http_response_code(429);throw new DomainException('Rate limit.');
        }
        if(veda_workspace_sky_actor(cms_db(),$GLOBALS['User'])!==$actor) throw new DomainException('Grant changed.');
        $rawTime=$actor['owner']?($post['sky_section_time']??''):'';
        if(!is_string($rawTime)||strlen($rawTime)>19)throw new InvalidArgumentException('visualizer_section_time');
        $sectionEpoch=$request['allow_terrain']?cms_visualizer_sky_section_epoch($input,$rawTime):null;
        $stage='terrain';
        if($request['allow_terrain']) {
            $reviewed=cms_visualizer_sky_catalogue_observation(cms_db(),$input,$radius,
                $heightMode==='terrain'?$offset:null,time(),['azimuth'=>(int)$angle,'utc'=>$sectionEpoch],$post);
            if($reviewed!==null) {
                $sectionRows=$reviewed['section'];
                $fields['sky_section_time']=gmdate('Y-m-d\TH:i:s',$sectionEpoch);
            }
        }
        $input=veda_observer_site_resolve($request,$reviewed);
        $titles=['sky_title'=>cms_t('visualizer_sky'),'description'=>cms_tt('veda','veda_workspace_sky_help'),
            'altitude_title'=>cms_t('visualizer_sky_altitude'),'elapsed_seconds'=>cms_t('visualizer_sky_elapsed'),
            'cardinal_labels'=>explode('|',cms_t('visualizer_sky_cardinals'))];
        // All non-owner observations use the pure read context, even
        // for signed-in accounts. The live feature policy was checked above.
        $ctx=$actor['owner']?CmsCoreApiContext::owner(cms_db()):CmsCoreApiContext::anonymous(cms_current_origin());
        $stage='calculation';
        $result=veda_observation_projection($input,$titles,$bodyLabels,$ctx,$visualizerTimeline,
            $reviewed['profile']??null,$reviewed['terrain']??null,$sectionRows?:null,
            $actor['rights']['view'],$actor['rights']['astrology']);
        $result['astrology_allowed']=$actor['rights']['astrology'];
        $result['height_mode']=$heightMode;$result['solar_analysis_mode']=$solarMode;
        $result['section_solar_dynamic']=$sectionSolarDynamic;
        if($actor['owner']&&$reviewed!==null&&$result['model']!==null) {
            $metrics=veda_observer_native_metrics(cms_db(),$reviewed,$result['model'],$radius,time());
            if($metrics!==null){
                $result['model']['native_terrain_metrics']=$metrics;
                $solarPacket=veda_observer_solar(cms_db(),$reviewed,$result['model'],$radius,time(),$solarMode);
                if($solarPacket!==null)$result['model']['native_terrain_solar']=$solarPacket;
                $detail=veda_terrain_detail($reviewed,$result['model'],$radius,$solarMode);
                if($detail!==null)$result['model']['terrain_detail']=$detail;
            }
        }
        if($sectionSolarDynamic&&$actor['owner']&&$reviewed!==null&&$result['model']!==null){
            $sectionPacket=veda_observer_section_solar(cms_db(),$reviewed,$result['model'],$radius,time(),(int)$angle);
            if($sectionPacket!==null)$result['model']['section_solar_timeline']=$sectionPacket;
        }
        if($actor['owner']&&$reviewed!==null&&$result['model']!==null){
            $choices=veda_evidence_choices($reviewed,$result['model']);
            if($choices!==null)$result['model']['terrain_evidence']=$choices;
            if(empty($viewportOnly)&&isset($post['veda_evidence_action'])){
                try{$vedaEvidence=veda_workspace_evidence_action(cms_db(),$reviewed,$result['model'],$radius,$post);}
                catch(Throwable $e){$vedaEvidenceError=true;error_log('Veda selected evidence unavailable: '.get_class($e));}
            }
        }
        if(empty($viewportOnly)&&isset($post['veda_evidence_action'])&&$vedaEvidence===null)$vedaEvidenceError=true;
        $stage='section';
        if($sectionRows) {
            $labels=['title'=>cms_mt('veda','section_title'),'description'=>cms_t('visualizer_terrain_help'),
                'distance'=>cms_t('visualizer_terrain_distance'),'height'=>cms_t('visualizer_terrain_height'),
                'latitude'=>cms_t('visualizer_sky_latitude'),'longitude'=>cms_t('visualizer_sky_longitude'),'state'=>cms_t('visualizer_terrain_state')];
            $sectionResult=cms_visualizer_terrain_profile($sectionRows,$labels);
        }
        if(veda_workspace_sky_actor(cms_db(),$GLOBALS['User'])!==$actor) throw new DomainException('Grant changed.');
    } catch(Throwable $e) {
        $visualizerTimeline=null;$result=null;$reviewed=null;$sectionResult=null;
        // Only closed diagnostics may be displayed or logged. Never log
        // submitted coordinates, secrets, file paths or exception text.
        $safe=['observer_height_missing','observer_terrain_required','observer_terrain_mode','visualizer_section_time','visualizer_sky_sample_budget',
            'observer_track_budget','engine_missing','engine_integrity','engine_extension_missing','engine_conflict'];
        for($cause=$e,$i=0;$cause!==null&&$i<5;$cause=$cause->getPrevious(),++$i) {
            if(in_array($cause->getMessage(),$safe,true)) {$errorCode=$cause->getMessage();break;}
        }
        $error=match($errorCode) {
            'observer_height_missing'=>$t('location_no_height'),
            'observer_terrain_required'=>$t('height_terrain_required'),
            'observer_terrain_mode'=>$t('height_terrain_mode'),
            'visualizer_section_time'=>$t('section_solar_time_error'),
            'visualizer_sky_sample_budget','observer_track_budget'=>$t('observation_budget'),
            'engine_missing','engine_integrity','engine_extension_missing','engine_conflict'=>$t('observation_provider_unavailable'),
            default=>$tr($stage==='request'?'request_rejected':'visualizer_sky_unavailable')
        };
        if($errorCode==='')$errorCode='observer-'.$stage.'-failed';
        if($actor['owner'])error_log('Veda observer: '.$errorCode.' ('.get_class($e).')');
    }
}
if(!empty($viewportOnly))return;
$publicCsrf=$actor['owner']?'':cms_form_csrf_issue('veda-observation-v1');
$fields['veda_display_clock']=in_array($fields['veda_display_clock'],['utc','device','observer'],true)?$fields['veda_display_clock']:'utc';
require_once DR.'/templates/admin/components/icons.php';
ob_start();veda_workspace_astrology();$visualizerMethodMenu=ob_get_clean();
$timezones=DateTimeZone::listIdentifiers();
if(!in_array($fields['veda_display_zone'],$timezones,true))$fields['veda_display_zone']='UTC';
?>
<link rel="stylesheet" href="/templates/admin/modules/veda/workspace.css?build=<?=defined('BUILD_ID')?(int)BUILD_ID:0?>">
<link rel="stylesheet" href="/templates/admin/modules/veda/viewport-controls.css?build=<?=defined('BUILD_ID')?(int)BUILD_ID:0?>">
<div class="veda-observer-layout" data-veda-inline-observation data-region-terrain>
<?php ob_start(); ?>
<details class="veda-observer-settings" data-veda-observer-settings <?=$error!==''||!$actor['rights']['view']?'open':''?>>
<summary class="veda-navigation-icon" aria-label="<?=$t('observation_parameters')?>" title="<?=$t('observation_parameters')?>"><?=cms_admin_icon('setting')?></summary>
<div class="veda-popup-panel">
<p class="veda-observer-help"><?=$t('observer_help')?></p>
<form id="veda-observer-form" method="post" action="<?=$h(veda_workspace_url($mode))?>" class="veda-workspace-form" autocomplete="off"
    data-region-navigation-form data-veda-location data-auto-location="<?=($_SERVER['REQUEST_METHOD']??'GET')==='GET'?'1':'0'?>"
    data-can-calculate="<?=$actor['rights']['calculate']?'1':'0'?>" data-auto-observation="<?=($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&$actor['rights']['calculate']?'1':'0'?>"
    data-location-pending="<?=$t('location_pending')?>" data-location-ready="<?=$t('location_ready')?>"
    data-location-denied="<?=$t('location_denied')?>" data-location-unavailable="<?=$t('location_unavailable')?>"
    data-location-no-height="<?=$t('location_no_height')?>"
    data-request-failed="<?=$tr('request_rejected')?>" data-calculating="<?=$t('observation_calculating')?>" data-stale="<?=$t('observation_stale')?>">
<div class="veda-observer-location">
    <button type="button" data-location-request><?=$t('location_use_device')?></button>
    <output data-location-status aria-live="polite"></output>
    <small><?=$t('location_privacy')?></small>
</div>
<?php require dirname(__DIR__,2).'/admin/modules/veda/place-search.php'; ?>
<?php if($actor['owner']): echo sps_admin_csrf_input();else: ?><input type="hidden" name="csrf" value="<?=$h($publicCsrf)?>"><?php endif; ?>
<input type="hidden" name="visualizer_action" value="veda-sky-preview">
<label><?=$tr('visualizer_sky_start')?> <input type="datetime-local" name="sky_start" value="<?=$h($fields['sky_start'])?>" step="60" required></label>
<?php foreach(['latitude'=>['-90','90','52.0'],'longitude'=>['-180','180','5.0'],'height_m'=>['-10000','100000','0']] as $key=>[$min,$max,$placeholder]): ?>
<label><?=$tr('visualizer_sky_'.$key)?> <input type="number" step="any" min="<?=$h($min)?>" max="<?=$h($max)?>" name="sky_<?=$h($key)?>" placeholder="<?=$h($placeholder)?>" value="<?=$h($fields['sky_'.$key])?>" <?=$key!=='height_m'?'required':''?>></label>
<?php endforeach; ?>
<label><?=$t('height_source')?> <select name="sky_height_mode">
<option value="ellipsoid" <?=$fields['sky_height_mode']==='ellipsoid'?'selected':''?>><?=$t('height_ellipsoid')?></option>
<?php if($actor['owner']): ?><option value="terrain" <?=$fields['sky_height_mode']==='terrain'?'selected':''?>><?=$t('height_terrain')?></option><?php endif; ?>
<option value="absolute" <?=$fields['sky_height_mode']==='absolute'?'selected':''?>><?=$t('height_absolute')?></option>
</select></label>
<small data-observer-ellipsoid-help <?=$fields['sky_height_mode']==='ellipsoid'?'':'hidden'?>><?=$t('height_ellipsoid_help')?></small>
<?php if($actor['rights']['calculate']): ?><button class="veda-observer-submit" type="submit"><?=$t('observation_calculate')?></button>
<?php else: ?><p role="status"><?=$tr('access_denied')?></p><?php endif; ?>
<details class="veda-observer-parameters" <?=$error!==''?'open':''?>>
<summary><?=$tr('settings')?></summary><div class="veda-observer-fields">
<label><?=$t('time_display')?> <select name="veda_display_clock" data-veda-clock-mode>
<?php foreach(['utc'=>'time_utc','device'=>'time_device','observer'=>'time_observer'] as $value=>$label): ?>
<option value="<?=$h($value)?>" <?=$fields['veda_display_clock']===$value?'selected':''?>><?=$t($label)?></option>
<?php endforeach; ?>
</select></label>
<label><?=$t('time_observer_zone')?> <select name="veda_display_zone" data-veda-clock-zone>
<?php foreach($timezones as $zone): ?><option value="<?=$h($zone)?>" <?=$fields['veda_display_zone']===$zone?'selected':''?>><?=$h($zone)?></option><?php endforeach; ?>
</select></label>
<small><?=$t('time_display_help')?></small>
<?php foreach(['hours'=>['2','6','12','24'],'minutes'=>['10','15','30','60']] as $key=>$choices): ?>
<label><?=$tr('visualizer_sky_'.$key)?> <select name="sky_<?=$h($key)?>">
<?php foreach($choices as $v): ?><option value="<?=$h($v)?>" <?=$fields['sky_'.$key]===$v?'selected':''?>><?=$h($v)?></option><?php endforeach; ?>
</select></label>
<?php endforeach; ?>
<?php if($actor['owner']): ?>
<label><?=$t('ground_offset')?> (m) <input name="sky_ground_offset" type="number" step="0.1" min="0" max="100" value="<?=$h($fields['sky_ground_offset'])?>" required></label>
<label><?=$tr('visualizer_sky_terrain_radius')?> <select name="sky_terrain_radius">
<?php foreach(['1000','5000','10000','20000'] as $v): ?><option value="<?=$v?>" <?=$fields['sky_terrain_radius']===$v?'selected':''?>><?=$v?> m</option><?php endforeach; ?>
</select></label>
<label><?=$t('solar_analysis')?> <select name="sky_terrain_solar">
<?php foreach(['off'=>cms_t('no'),'frames'=>cms_t('visualizer_terrain_solar_shadow_map'),'duration'=>cms_t('visualizer_terrain_solar_duration_map'),'both'=>cms_mt('veda','solar_analysis_both')] as $value=>$label): ?>
<option value="<?=$h($value)?>" <?=$solarMode===$value?'selected':''?>><?=$h($label)?></option><?php endforeach; ?>
</select></label><small><?=$t('solar_analysis_limit')?></small>
<label><?=$t('section_title')?> <select name="sky_section">
<?php foreach(range(0,175,5) as $v): ?><option value="<?=$v?>" <?=(string)$v===$fields['sky_section']?'selected':''?>><?=$v?>° / <?=$v+180?>°</option><?php endforeach; ?>
</select></label>
<label><?=$t('section_solar_time')?> <input type="datetime-local" step="1" name="sky_section_time" value="<?=$h($fields['sky_section_time'])?>"></label>
<label><input type="checkbox" name="sky_section_solar_timeline" value="1" <?=$sectionSolarDynamic?'checked':''?>> <?=$t('section_solar_dynamic')?></label>
<small><?=$t('section_solar_dynamic_limit')?></small>
<?php endif; ?>
<label><?=$tr('visualizer_sky_mode')?> <select name="sky_mode">
<?php foreach(['topocentric-geometric'=>'visualizer_sky_topocentric','geocentric'=>'visualizer_sky_geocentric'] as $key=>$label): ?>
<option value="<?=$h($key)?>" <?=$fields['sky_mode']===$key?'selected':''?>><?=$tr($label)?></option><?php endforeach; ?>
</select></label>
<fieldset><legend><?=$tr('visualizer_sky_bodies')?></legend>
<?php foreach($bodyLabels as $body=>$label): ?><label><input type="checkbox" name="sky_bodies[]" value="<?=$h($body)?>" <?=in_array($body,$fields['sky_bodies'],true)?'checked':''?>> <?=$h($label)?></label><?php endforeach; ?>
</fieldset>
</div></details>
<?php if($reviewed!==null&&$actor['owner'])require __DIR__.'/workspace-region.php'; ?>
</form></div></details>
<?php $visualizerObserverSettings=ob_get_clean();ob_start(); ?>
<button type="button" class="veda-navigation-icon" data-observer-position aria-label="<?=$t('location_use_device')?>" title="<?=$t('location_use_device')?>"><?=cms_admin_icon('target')?></button>
<?php $visualizerPositionButton=ob_get_clean(); ?>
<script type="module" src="/templates/admin/modules/veda/observer-location.js?build=<?=defined('BUILD_ID')?(int)BUILD_ID:0?>"></script>
<section class="veda-observer-stage" data-observer-stage aria-label="<?=$t('observer_help')?>">
<p data-observer-progress role="status" hidden></p>
<?php if($error!==''): ?><p class="veda-observer-error" role="alert" data-observer-error="<?=$h($errorCode)?>"><?=$error?>
<?php if($actor['owner']): ?><small> · <?=$h($errorCode)?></small><?php endif; ?></p><?php endif; ?>
<?php if($result===null): require __DIR__.'/workspace-location.php';
else: require __DIR__.'/workspace-result.php'; endif; ?>
</section></div>
