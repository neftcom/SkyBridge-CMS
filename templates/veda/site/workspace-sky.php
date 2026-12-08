<?php
// SPDX-License-Identifier: MIT
if(!defined('DR')||($mode??null)!=='astronomy') {http_response_code(404);return;}
require_once DR.'/system/core/visualizer/sky-request.php';
$actor=veda_workspace_sky_actor(cms_db(),$GLOBALS['User']);
$h='cms_h';$tr=static fn(string $k):string=>cms_h(cms_t($k));
echo '<p>'.veda_workspace_text('sky_help').'</p>';
if($actor===null) {
    echo '<p role="status">'.veda_workspace_text('sky_permission').'</p><p><a href="'.$h(cms_ui_path('/account.php')).'">'.$tr('login').'</a></p>';return;
}
if(cms_core_service_block_state('astronomy',cms_db())!=='ready') {echo '<p>'.veda_workspace_text('unavailable').'</p>';return;}
header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');
$fields=['sky_start'=>gmdate('Y-m-d\TH:i'),'sky_hours'=>'24','sky_minutes'=>'60',
    'sky_latitude'=>'','sky_longitude'=>'','sky_height_m'=>'','sky_mode'=>'topocentric-geometric',
    'sky_bodies'=>['sun','moon']];
$visualizerTimeline=null;$error='';
$bodyLabels=[];foreach(cms_visualizer_sky_bodies() as $body) $bodyLabels[$body]=cms_t('visualizer_sky_'.$body);
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    try {
        if($actor['owner']) sps_admin_post();else cms_user_require_post();
        if(($_POST['visualizer_action']??null)!=='veda-sky-preview'||($_POST['confirm_candidate']??null)!=='1')
            throw new InvalidArgumentException('Explicit sky preview required.');
        // Shared validator: exact time, bounded sample grid, known bodies.
        // Never allow an arbitrary terrain dataset in this account view.
        $input=cms_visualizer_sky_request($_POST);
        if(!cms_rate_reserve('veda-workspace-sky',$actor['id'],6,60)) {http_response_code(429);throw new DomainException('Rate limit.');}
        if(veda_workspace_sky_actor(cms_db(),$GLOBALS['User'])!==$actor) throw new DomainException('Grant changed.');
        $titles=['sky_title'=>cms_t('visualizer_sky'),'description'=>cms_tt('veda','veda_workspace_sky_help'),
            'altitude_title'=>cms_t('visualizer_sky_altitude'),'elapsed_seconds'=>cms_t('visualizer_sky_elapsed'),
            'cardinal_labels'=>explode('|',cms_t('visualizer_sky_cardinals'))];
        $visualizerTimeline=cms_visualizer_sky_owner_model($input,$titles,$bodyLabels);
        if(veda_workspace_sky_actor(cms_db(),$GLOBALS['User'])!==$actor) {$visualizerTimeline=null;throw new DomainException('Grant changed.');}
        $fields=array_replace($fields,array_intersect_key($_POST,$fields));
    } catch(Throwable $e) {$visualizerTimeline=null;$error=$tr($e instanceof RuntimeException?'visualizer_sky_unavailable':'request_rejected');}
}
?>
<?php if($error!==''): ?><p role="alert"><?=$error?></p><?php endif; ?>
<form method="post" action="<?=$h(veda_workspace_url('astronomy'))?>" class="veda-workspace-form" autocomplete="off">
<?php if($actor['owner']): echo sps_admin_csrf_input();else: ?><input type="hidden" name="csrf" value="<?=$h(cms_user_csrf())?>"><?php endif; ?>
<input type="hidden" name="visualizer_action" value="veda-sky-preview">
<label><?=$tr('visualizer_sky_start')?> <input type="datetime-local" name="sky_start" value="<?=$h($fields['sky_start'])?>" step="60" required></label>
<?php foreach(['latitude'=>['-90','90','52.0'],'longitude'=>['-180','180','5.0'],'height_m'=>['-10000','100000','0']] as $key=>[$min,$max,$placeholder]): ?>
<label><?=$tr('visualizer_sky_'.$key)?> <input type="number" step="any" min="<?=$h($min)?>" max="<?=$h($max)?>" name="sky_<?=$h($key)?>" placeholder="<?=$h($placeholder)?>" value="<?=$h($fields['sky_'.$key])?>" required></label>
<?php endforeach; ?>
<?php foreach(['hours'=>['2','6','12','24'],'minutes'=>['10','15','30','60']] as $key=>$choices): ?>
<label><?=$tr('visualizer_sky_'.$key)?> <select name="sky_<?=$h($key)?>">
<?php foreach($choices as $v): ?><option value="<?=$h($v)?>" <?=$fields['sky_'.$key]===$v?'selected':''?>><?=$h($v)?></option><?php endforeach; ?>
</select></label>
<?php endforeach; ?>
<label><?=$tr('visualizer_sky_mode')?> <select name="sky_mode">
<?php foreach(['topocentric-geometric'=>'visualizer_sky_topocentric','geocentric'=>'visualizer_sky_geocentric'] as $key=>$label): ?>
<option value="<?=$h($key)?>" <?=$fields['sky_mode']===$key?'selected':''?>><?=$tr($label)?></option><?php endforeach; ?>
</select></label>
<fieldset><legend><?=$tr('visualizer_sky_bodies')?></legend>
<?php foreach($bodyLabels as $body=>$label): ?><label><input type="checkbox" name="sky_bodies[]" value="<?=$h($body)?>" <?=in_array($body,$fields['sky_bodies'],true)?'checked':''?>> <?=$h($label)?></label><?php endforeach; ?>
</fieldset>
<label><input type="checkbox" name="confirm_candidate" value="1" required> <?=veda_workspace_text('candidate')?></label>
<button type="submit"><?=$tr('visualizer_preview')?></button>
</form>
<?php if($visualizerTimeline!==null): ?>
<p><?=$h($visualizerTimeline['engine']['provider'])?> <?=$h($visualizerTimeline['engine']['version'])?></p>
<?php require DR.'/templates/admin/components/visualizer-timeline.php'; ?>
<?php endif; ?>
