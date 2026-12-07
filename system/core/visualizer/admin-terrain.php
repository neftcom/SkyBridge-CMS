<?php
// SPDX-License-Identifier: MIT
// Fixed owner controller, included only after the common admin gate.
require_once __DIR__.'/terrain-preview.php';
$terrainFields=['terrain_mode'=>'route','terrain_sha256'=>'','terrain_waypoints'=>'','terrain_step'=>'100',
    'terrain_half_width'=>'100','terrain_side'=>'8','terrain_section'=>'1','terrain_latitude'=>'',
    'terrain_longitude'=>'','terrain_height_m'=>'','terrain_azimuth'=>'45','terrain_elevation'=>'40','terrain_scale'=>'1',
    'terrain_map_source'=>'','terrain_map_relief'=>'','terrain_map_levels'=>''];
$terrainModel=null;$terrainError='';$mapInventory=['sha256'=>'','sources'=>[]];
try {$mapInventory=cms_geodata_site_map_inventory(cms_db(),time());}
catch(Throwable $e) {error_log('CMS: reviewed map catalogue unavailable: '.get_class($e));}
$terrainModes=['route'=>'visualizer_terrain_route','cross'=>'visualizer_terrain_cross','mesh'=>'visualizer_terrain_mesh'];
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    try {
        sps_admin_post();
        if(($_POST['visualizer_action']??null)!=='terrain-preview') throw new InvalidArgumentException('visualizer_terrain_action');
        $request=cms_visualizer_terrain_request($_POST);
        foreach($terrainFields as $key=>$default) {
            if(is_string($_POST[$key]??null)&&strlen($_POST[$key])<=match($key){'terrain_waypoints'=>4096,'terrain_map_levels'=>512,default=>128})
                $terrainFields[$key]=$_POST[$key];
        }
        $labels=['title'=>cms_t($terrainModes[$request['mode']]),'description'=>cms_t('visualizer_terrain_help'),
            'distance'=>cms_t('visualizer_terrain_distance'),'height'=>cms_t('visualizer_terrain_height'),
            'latitude'=>cms_t('visualizer_sky_latitude'),'longitude'=>cms_t('visualizer_sky_longitude'),
            'state'=>cms_t('visualizer_terrain_state')];
        $terrainModel=cms_visualizer_terrain_owner_model(cms_db(),$request,$labels);
    } catch(Throwable $e) {
        $terrainError=cms_t('request_rejected');error_log('CMS: terrain visualization failed: '.get_class($e));
    }
}
$th='cms_h';$tt=static fn($k)=>cms_h(cms_t($k));
?>
<section class="cms-visualizer-terrain-input">
<p><?=$tt('visualizer_terrain_help')?></p>
<?php if($terrainError!==''): ?><p role="alert"><?=$th($terrainError)?></p><?php endif; ?>
<form method="post" action="core.php?view=visualizer&amp;demo=terrain" class="settings-fields" autocomplete="off">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="visualizer_action" value="terrain-preview">
<label><?=$tt('visualizer_demo_kind')?> <select name="terrain_mode">
<?php foreach($terrainModes as $mode=>$label): ?><option value="<?=$th($mode)?>" <?=$terrainFields['terrain_mode']===$mode?'selected':''?>><?=$tt($label)?></option><?php endforeach; ?>
</select></label>
<label><?=$tt('visualizer_sky_terrain_digest')?> <input type="text" name="terrain_sha256" maxlength="64" pattern="[a-f0-9]{64}" value="<?=$th($terrainFields['terrain_sha256'])?>" required></label>
<details <?=$terrainFields['terrain_mode']!=='mesh'?'open':''?>>
<summary><?=$tt('visualizer_terrain_route')?> / <?=$tt('visualizer_terrain_cross')?></summary>
<label><?=$tt('visualizer_terrain_waypoints')?> <textarea name="terrain_waypoints" rows="5" maxlength="4096" placeholder="0,0&#10;0,0.01"><?=$th($terrainFields['terrain_waypoints'])?></textarea></label>
<div class="settings-grid">
<?php foreach(['step'=>['visualizer_terrain_step','1','500000','any'],'half_width'=>['visualizer_terrain_half_width','1','50000','any'],
    'side'=>['visualizer_terrain_side','1','128','1'],'section'=>['visualizer_terrain_section','1','32','1']] as $key=>[$label,$min,$max,$step]): ?>
<label><?=$tt($label)?> <input type="number" step="<?=$th($step)?>" min="<?=$th($min)?>" max="<?=$th($max)?>" name="terrain_<?=$th($key)?>" value="<?=$th($terrainFields['terrain_'.$key])?>"></label>
<?php endforeach; ?>
</div></details>
<details <?=$terrainFields['terrain_mode']==='mesh'?'open':''?>>
<summary><?=$tt('visualizer_terrain_mesh')?> — <?=$tt('visualizer_terrain_origin')?></summary>
<div class="settings-grid">
<?php foreach(['latitude'=>['visualizer_sky_latitude','-90','90'],'longitude'=>['visualizer_sky_longitude','-180','180'],
    'height_m'=>['visualizer_sky_height_m','-10000','100000'],'azimuth'=>['visualizer_azimuth','-360','360'],
    'elevation'=>['visualizer_elevation','0','90'],'scale'=>['visualizer_terrain_scale','0.1','50']] as $key=>[$label,$min,$max]): ?>
<label><?=$tt($label)?> <input type="number" step="any" min="<?=$th($min)?>" max="<?=$th($max)?>" name="terrain_<?=$th($key)?>" value="<?=$th($terrainFields['terrain_'.$key])?>"></label>
<?php endforeach; ?>
</div></details>
<details <?=$terrainFields['terrain_map_source']!==''?'open':''?>>
<summary><?=$tt('visualizer_terrain_map')?></summary>
<p><?=$tt('visualizer_terrain_map_help')?></p>
<input type="hidden" name="terrain_map_catalogue" value="<?=$th($mapInventory['sha256'])?>">
<label><?=$tt('visualizer_terrain_map_source')?> <select name="terrain_map_source">
<option value="">—</option>
<?php foreach($mapInventory['sources'] as $source): ?>
<option value="<?=$th($source['id'])?>" <?=$terrainFields['terrain_map_source']===$source['id']?'selected':''?>><?=$th($source['id'].' — '.$source['provider'].' / '.$source['revision'].' (z='.$source['zoom'].')')?></option>
<?php endforeach; ?>
</select></label>
<?php if(!$mapInventory['sources']): ?><p><?=$tt('visualizer_terrain_map_unavailable')?></p><?php endif; ?>
<label class="cms-check"><input type="checkbox" name="terrain_map_relief" value="1" <?=$terrainFields['terrain_map_relief']==='1'?'checked':''?>> <?=$tt('visualizer_terrain_map_relief')?></label>
<label><?=$tt('visualizer_terrain_map_levels')?> <input type="text" name="terrain_map_levels" maxlength="512" placeholder="0,10,20" value="<?=$th($terrainFields['terrain_map_levels'])?>"></label>
</details>
<button><?=$tt('visualizer_preview')?></button>
</form>
<?php if($terrainModel!==null): $ref=$terrainModel['reference']; ?>
<p role="status"><?=$tt('visualizer_terrain_state')?>: <?=$th($terrainModel['state'])?> —
<?=$th($ref['model_id'])?> / <?=$th($ref['revision'])?> — <?=$th($ref['vertical_datum'])?>.</p>
<?php if($terrainModel['section_count']!==null): ?>
<p><?=$tt('visualizer_terrain_section')?>: <?=$th($terrainFields['terrain_section'])?> / <?=$th((string)$terrainModel['section_count'])?> —
<?=$tt('visualizer_terrain_station')?>: <?=$th($terrainModel['station_m'])?> m.</p>
<?php endif; ?>
<?php if($terrainModel['profile']!==null): $profile=$terrainModel['profile']; ?>
<p><?=$tt('visualizer_sky_terrain_samples')?>: <?=$th((string)$profile['available'])?> / <?=$th((string)$profile['total'])?>.</p>
<?php else: $surface=$terrainModel['surface']; ?>
<p><?=$tt('visualizer_terrain_faces')?>: <?=$th((string)$surface['drawn'])?> —
<?=$tt('visualizer_terrain_missing')?>: <?=$th((string)$terrainModel['missing_cells'])?>.</p>
<?php endif; ?>
<?php if($terrainModel['map']!==null): $map=$terrainModel['map']; ?>
<p><?=$tt('visualizer_terrain_map')?>: <?=$th($map['attribution'])?> — <?=$th($map['license'])?>.</p>
<p><?=$tt('visualizer_terrain_map_linked')?>: <?=$th((string)$map['coverage']['linked_points'])?> —
<?=$tt('visualizer_terrain_map_outside')?>: <?=$th((string)$map['coverage']['outside_points'])?>.</p>
<?php if($map['coverage']['drawn_faces']!==null): ?><p><?=$tt('visualizer_terrain_faces')?>: <?=$th((string)$map['coverage']['drawn_faces'])?> —
<?=$tt('visualizer_terrain_missing')?>: <?=$th((string)$map['coverage']['missing_cells'])?>.</p><?php endif; ?>
<?php if($map['pair']!==null): $visualizerPair=$map['pair'];require DR.'/templates/admin/components/visualizer-linked.php';
elseif($map['browser']!==null): $visualizerModel=$map['browser'];unset($visualizerSave);require DR.'/templates/admin/components/visualizer-panel.php'; endif; ?>
<details><summary><?=$tt('visualizer_terrain_map_coverage')?></summary><pre><?=$th(json_encode($map['coverage'],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT))?></pre></details>
<?php elseif($terrainModel['browser']!==null): $visualizerModel=$terrainModel['browser'];unset($visualizerSave);require DR.'/templates/admin/components/visualizer-panel.php'; endif; ?>
<?php if($terrainModel['profile']!==null): ?><details><summary><?=$tt('visualizer_terrain_samples')?></summary><?=$profile['table']?></details><?php endif; ?>
<details><summary>SHA-256</summary>
<p><?=$tt('visualizer_sky_terrain_digest')?>: <?=$th($terrainModel['dataset']['sha256'])?></p>
<p><?=$th($terrainModel['result_sha256'])?></p></details>
<?php endif; ?>
</section>
