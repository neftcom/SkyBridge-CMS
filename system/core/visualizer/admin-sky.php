<?php
// SPDX-License-Identifier: MIT
// Called only by the fixed owner visualizer controller after authorization.
require_once __DIR__.'/sky-request.php';
require_once __DIR__.'/sky-map.php';
$skyFields=['sky_start'=>gmdate('Y-m-d\TH:i'),'sky_hours'=>'24','sky_minutes'=>'60',
    'sky_latitude'=>'','sky_longitude'=>'','sky_height_m'=>'','sky_mode'=>'topocentric-geometric',
    'sky_bodies'=>['sun','moon'],'sky_terrain_sha256'=>'','sky_terrain_radius'=>'5000','sky_map_source'=>''];
$skyError='';$visualizerTimeline=null;$skyProfile=null;$skyMap=null;$skyMapError='';
$skyMapInventory=['sha256'=>'','sources'=>[]];
try {$skyMapInventory=cms_geodata_site_map_inventory(cms_db(),time());}
catch(Throwable $e){error_log('CMS: observation map inventory unavailable: '.get_class($e));}
$bodyLabels=[];foreach(cms_visualizer_sky_bodies() as $body) $bodyLabels[$body]=cms_t('visualizer_sky_'.$body);
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    try {
        sps_admin_post();
        if(($_POST['visualizer_action']??null)!=='sky-preview') throw new InvalidArgumentException('visualizer_sky_action');
        $input=cms_visualizer_sky_request($_POST);
        $selection=cms_visualizer_sky_terrain_request($_POST,$input);
        $mapSelection=cms_visualizer_sky_map_request($_POST);
        // Keep only successfully validated values in the form. Never put
        // location/time in a URL, durable record, or exception log.
        $skyFields=array_replace($skyFields,array_intersect_key($_POST,$skyFields));
        $titles=['sky_title'=>cms_t('visualizer_sky'),'description'=>cms_t('visualizer_sky_help'),
            'altitude_title'=>cms_t('visualizer_sky_altitude'),'elapsed_seconds'=>cms_t('visualizer_sky_elapsed'),
            'cardinal_labels'=>explode('|',cms_t('visualizer_sky_cardinals'))];
        if($mapSelection!==null) {
            // Map preview uses the same validated observer and, when selected,
            // the same installed horizon dataset. It never acquires imagery.
            try {
                $surface=$selection===null?null:cms_visualizer_sky_installed_surface(cms_db(),$input,$selection);
                $skyMap=cms_visualizer_sky_map(cms_db(),$input['observer'],$mapSelection,$surface,time());
            } catch(Throwable $e) {
                $skyMapError=cms_t('visualizer_terrain_map_unavailable');
                error_log('CMS: observation map unavailable: '.get_class($e));
            }
        }
        if($selection!==null) $skyProfile=cms_visualizer_sky_installed_horizon(cms_db(),$input,$selection);
        $visualizerTimeline=cms_visualizer_sky_owner_model($input,$titles,$bodyLabels,null,$skyProfile);
    } catch(Throwable $e) {
        $skyError=cms_t($e instanceof RuntimeException?'visualizer_sky_unavailable':'request_rejected');
        error_log('CMS: observer visualization failed: '.get_class($e));
    }
}
$skyH='cms_h';$skyT=static fn($k)=>cms_h(cms_t($k));
?>
<section class="cms-visualizer-sky-input">
    <p><?=$skyT('visualizer_sky_help')?></p>
    <?php if($skyError!==''): ?><p role="alert"><?=$skyH($skyError)?></p><?php endif; ?>
    <form method="post" action="core.php?view=visualizer&amp;demo=sky" class="settings-fields" autocomplete="off">
        <?=sps_admin_csrf_input()?>
        <input type="hidden" name="visualizer_action" value="sky-preview">
        <label><?=$skyT('visualizer_sky_start')?> <input type="datetime-local" name="sky_start" value="<?=$skyH($skyFields['sky_start'])?>" step="60" required></label>
        <div class="settings-grid">
            <?php foreach(['latitude'=>['-90','90'],'longitude'=>['-180','180'],'height_m'=>['-10000','100000']] as $key=>[$min,$max]): ?>
            <label><?=$skyT('visualizer_sky_'.$key)?> <input type="number" step="any" min="<?=$skyH($min)?>" max="<?=$skyH($max)?>" name="sky_<?=$skyH($key)?>" value="<?=$skyH($skyFields['sky_'.$key])?>" required></label>
            <?php endforeach; ?>
            <?php foreach(['hours'=>['2','6','12','24'],'minutes'=>['10','15','30','60']] as $key=>$choices): ?>
            <label><?=$skyT('visualizer_sky_'.$key)?> <select name="sky_<?=$skyH($key)?>">
                <?php foreach($choices as $v): ?><option value="<?=$skyH($v)?>" <?=$skyFields['sky_'.$key]===$v?'selected':''?>><?=$skyH($v)?></option><?php endforeach; ?>
            </select></label>
            <?php endforeach; ?>
            <label><?=$skyT('visualizer_sky_mode')?> <select name="sky_mode">
                <?php foreach(['topocentric-geometric'=>'visualizer_sky_topocentric','geocentric'=>'visualizer_sky_geocentric'] as $mode=>$label): ?>
                <option value="<?=$skyH($mode)?>" <?=$skyFields['sky_mode']===$mode?'selected':''?>><?=$skyT($label)?></option>
                <?php endforeach; ?>
            </select></label>
        </div>
        <fieldset><legend><?=$skyT('visualizer_sky_bodies')?></legend>
            <?php foreach($bodyLabels as $body=>$label): ?>
            <label><input type="checkbox" name="sky_bodies[]" value="<?=$skyH($body)?>" <?=in_array($body,$skyFields['sky_bodies'],true)?'checked':''?>> <?=$skyH($label)?></label>
            <?php endforeach; ?>
        </fieldset>
        <div class="settings-grid">
            <label><?=$skyT('visualizer_sky_terrain_digest')?> <input type="text" name="sky_terrain_sha256" maxlength="64" pattern="[a-f0-9]{64}" value="<?=$skyH($skyFields['sky_terrain_sha256'])?>" autocomplete="off"></label>
            <label><?=$skyT('visualizer_sky_terrain_radius')?> <select name="sky_terrain_radius">
                <?php foreach(['1000','5000','10000','20000'] as $radius): ?>
                <option value="<?=$skyH($radius)?>" <?=$skyFields['sky_terrain_radius']===$radius?'selected':''?>><?=$skyH($radius)?></option>
                <?php endforeach; ?>
            </select></label>
        </div>
        <p><?=$skyT('visualizer_sky_terrain_help')?></p>
        <details <?=$skyFields['sky_map_source']!==''?'open':''?>>
            <summary><?=$skyT('visualizer_terrain_map')?></summary>
            <input type="hidden" name="sky_map_catalogue" value="<?=$skyH($skyMapInventory['sha256'])?>">
            <label><?=$skyT('visualizer_terrain_map_source')?> <select name="sky_map_source"><option value="">—</option>
            <?php foreach($skyMapInventory['sources'] as $source): ?>
            <option value="<?=$skyH($source['id'])?>" <?=$skyFields['sky_map_source']===$source['id']?'selected':''?>><?=$skyH($source['id'].' — '.$source['provider'].' / '.$source['revision'].' (z='.$source['zoom'].')')?></option>
            <?php endforeach; ?>
            </select></label>
            <?php if(!$skyMapInventory['sources']): ?><p><?=$skyT('visualizer_terrain_map_unavailable')?></p><?php endif; ?>
        </details>
        <button><?=$skyT('visualizer_preview')?></button>
    </form>
    <?php if($visualizerTimeline!==null): ?>
    <p><?=$skyH($visualizerTimeline['engine']['provider'])?> <?=$skyH($visualizerTimeline['engine']['version'])?></p>
    <?php if($skyProfile!==null):
        $terrainLabel=match($skyProfile['state']) {
            'sampled-complete'=>'visualizer_sky_terrain_complete',
            'sampled-partial'=>'visualizer_sky_terrain_partial',
            'observer-below-sampled-surface'=>'visualizer_sky_terrain_below',
            default=>'visualizer_sky_terrain_unavailable'
        }; ?>
    <p role="status"><?=$skyT($terrainLabel)?> —
        <?=$skyH($skyProfile['reference']['model_id'])?> / <?=$skyH($skyProfile['reference']['revision'])?>.
        <?=$skyT('visualizer_sky_terrain_samples')?>:
        <?=$skyH((string)$skyProfile['available_samples'])?> / <?=$skyH((string)$skyProfile['requested_samples'])?>.
        <?=$skyT('visualizer_sky_terrain_points')?>: <?=$skyH((string)$visualizerTimeline['sky']['horizon_points_drawn'])?>.
    </p>
    <?php endif; ?>
    <?php require DR.'/templates/admin/components/visualizer-timeline.php'; endif; ?>
    <?php if($skyMapError!==''): ?><p role="alert"><?=$skyH($skyMapError)?></p><?php endif; ?>
    <?php if($skyMap!==null): ?>
    <p><?=$skyT('visualizer_terrain_map')?>: <?=$skyH($skyMap['attribution'])?> — <?=$skyH($skyMap['license'])?>.</p>
    <p><?=$skyT('visualizer_terrain_faces')?>: <?=$skyH((string)$skyMap['drawn_faces'])?> —
        <?=$skyT('visualizer_terrain_map_coverage')?>: <?=$skyH($skyMap['terrain_state'])?>.</p>
    <?php $visualizerModel=$skyMap['browser'];unset($visualizerSave);require DR.'/templates/admin/components/visualizer-panel.php'; ?>
    <?php endif; ?>
</section>
