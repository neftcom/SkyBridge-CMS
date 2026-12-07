<?php
// SPDX-License-Identifier: MIT
// Fixed owner controller under the common admin HTTPS/session/CSRF gate.
require_once __DIR__.'/terrain-region-preview.php';
require_once __DIR__.'/terrain-region-evidence.php';
$regionFields=['region_spec'=>'','region_tiles'=>'','region_stride'=>'0','region_latitude'=>'',
    'region_longitude'=>'','region_height_m'=>'','region_azimuth'=>'45','region_elevation'=>'40','region_scale'=>'1',
    'region_map_source'=>'','region_viewport'=>'','region_profile_mode'=>'','region_surface_metric'=>'','region_solar_utc'=>'','region_solar_end'=>'','region_solar_step'=>'1800','region_solar_distances'=>'10,25,50,100,250,500,1000,2500,5000','terrain_waypoints'=>'',
    'terrain_step'=>'100','terrain_half_width'=>'100','terrain_side'=>'8','terrain_section'=>'1'];
$regionModel=null;$regionEvidence=null;$regionEvidenceRows='';$regionEvidenceKind='profile';$regionError='';$mapInventory=['sha256'=>'','sources'=>[]];
try {$mapInventory=cms_geodata_site_map_inventory(cms_db(),time());}
catch(Throwable $e) {error_log('CMS: regional map catalogue unavailable: '.get_class($e));}
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    try {
        sps_admin_post();
        if(($_POST['visualizer_action']??null)!=='terrain-region-preview')
            throw new InvalidArgumentException('visualizer_region_action');
        foreach($regionFields as $key=>$v) {
            $raw=$_POST[$key]??null;
            if(is_string($raw)&&strlen($raw)<=match($key){'region_spec','terrain_waypoints'=>4096,'region_tiles'=>2048,'region_viewport'=>256,'region_solar_distances'=>512,default=>128})
                $regionFields[$key]=$raw;
        }
        $request=cms_visualizer_region_request($_POST);
        $regionFields['region_viewport']=$request['viewport']===null?'':json_encode($request['viewport'],JSON_THROW_ON_ERROR);
        $regionFields['region_stride']=(string)$request['stride'];
        $labels=['title'=>cms_t('visualizer_terrain_region'),'description'=>cms_t('visualizer_terrain_region_help'),
            'distance'=>cms_t('visualizer_terrain_distance'),'height'=>cms_t('visualizer_terrain_height'),
            'latitude'=>cms_t('visualizer_sky_latitude'),'longitude'=>cms_t('visualizer_sky_longitude'),
            'state'=>cms_t('visualizer_terrain_state'),'metric_title'=>cms_t(match($request['surface_metric']??'') {
                'aspect'=>'visualizer_terrain_region_aspect_map',
                'solar-incidence'=>'visualizer_terrain_solar_incidence_map',
                'solar-shadow'=>'visualizer_terrain_solar_shadow_map',
                'solar-duration'=>'visualizer_terrain_solar_duration_map',
                default=>'visualizer_terrain_region_slope_map'
            }),
            'metric_grid'=>cms_t('visualizer_terrain_region_metric_grid'),'metric_map'=>cms_t('visualizer_terrain_region_metric_map'),
            'profile_title'=>cms_t(($request['profile']['mode']??'route')==='cross'?
                'visualizer_terrain_cross':'visualizer_terrain_route')];
        $regionModel=cms_visualizer_region_owner_model(cms_db(),$request,$labels,time());
        if(isset($_POST['region_export'])||isset($_POST['region_surface_export'])) {
            if(isset($_POST['region_export'],$_POST['region_surface_export']))
                throw new InvalidArgumentException('visualizer_region_evidence_action');
            $regionEvidenceKind=isset($_POST['region_surface_export'])?'surface':'profile';
            $prefix=$regionEvidenceKind==='surface'?'region_surface':'region';
            $action=$_POST[$prefix.'_export'];$packetExpected=$_POST[$prefix.'_evidence_packet']??null;
            $actorExpected=$_POST[$prefix.'_evidence_actor']??null;
            if(!is_string($action)||!is_string($_POST[$prefix.'_evidence_expected']??null)||
                !is_string($_POST[$prefix.'_evidence_rows']??null)||
                ($packetExpected!==null&&!is_string($packetExpected))||($actorExpected!==null&&!is_string($actorExpected)))
                throw new InvalidArgumentException('visualizer_region_evidence_rows');
            $regionEvidenceRows=$_POST[$prefix.'_evidence_rows'];
            $regionEvidence=cms_visualizer_region_owner_evidence(cms_db(),$regionModel,
                $_POST[$prefix.'_evidence_expected'],$regionEvidenceRows,$action,$packetExpected,$actorExpected,$regionEvidenceKind);
        }
    } catch(Throwable $e) {
        $regionError=cms_t('request_rejected');error_log('CMS: regional terrain visualization failed: '.get_class($e));
    }
}
$rh='cms_h';$rt=static fn($k)=>cms_h(cms_t($k));
$placeholder=json_encode(['region'=>['latitude_south'=>'0','longitude_west'=>'0','latitude_step'=>'0.001',
    'longitude_step'=>'0.001','rows'=>5,'columns'=>9],'anchor_longitude'=>'0','window_rows'=>5,'window_columns'=>5],
    JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
?>
<section class="cms-visualizer-terrain-input" data-region-terrain>
<p><?=$rt('visualizer_terrain_region_help')?></p>
<?php if($regionError!==''): ?><p role="alert"><?=$rh($regionError)?></p><?php endif; ?>
<form id="cms-region-form" method="post" action="core.php?view=visualizer&amp;demo=terrain-region" class="settings-fields" autocomplete="off">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="visualizer_action" value="terrain-region-preview">
<label><?=$rt('visualizer_terrain_region_spec')?><textarea name="region_spec" rows="8" maxlength="4096" required placeholder="<?=$rh($placeholder)?>"><?=$rh($regionFields['region_spec'])?></textarea></label>
<label><?=$rt('visualizer_terrain_region_windows')?><textarea name="region_tiles" rows="5" maxlength="2048" required placeholder="0:<?=str_repeat('a',64)?>"><?=$rh($regionFields['region_tiles'])?></textarea></label>
<div class="settings-grid">
<label><?=$rt('visualizer_terrain_region_detail')?><select name="region_stride">
<?php foreach(['0','1','2','4','8','16','32','64','128','256'] as $v): ?>
<option value="<?=$v?>" <?=$regionFields['region_stride']===$v?'selected':''?>><?=$v==='0'?$rt('visualizer_terrain_region_auto'):$v?></option>
<?php endforeach; ?>
</select></label>
<?php foreach(['latitude'=>['visualizer_sky_latitude','-90','90'],'longitude'=>['visualizer_sky_longitude','-180','180'],
    'height_m'=>['visualizer_sky_height_m','-10000','100000'],'azimuth'=>['visualizer_azimuth','-360','360'],
    'elevation'=>['visualizer_elevation','0','90'],'scale'=>['visualizer_terrain_scale','0.1','50']] as $key=>[$label,$min,$max]): ?>
<label><?=$rt($label)?> <input type="number" step="any" min="<?=$rh($min)?>" max="<?=$rh($max)?>" name="region_<?=$rh($key)?>" value="<?=$rh($regionFields['region_'.$key])?>" required></label>
<?php endforeach; ?>
</div>
<?php require __DIR__.'/admin-terrain-region-controls.php'; ?>
<input type="hidden" name="region_map_catalogue" value="<?=$rh($mapInventory['sha256'])?>">
<label><?=$rt('visualizer_terrain_map_source')?> <select name="region_map_source">
<option value="">—</option>
<?php foreach($mapInventory['sources'] as $s): ?>
<option value="<?=$rh($s['id'])?>" <?=$regionFields['region_map_source']===$s['id']?'selected':''?>><?=$rh($s['id'].' — '.$s['provider'].' / '.$s['revision'].' (z='.$s['zoom'].')')?></option>
<?php endforeach; ?>
</select></label>
<?php if(!$mapInventory['sources']): ?><p><?=$rt('visualizer_terrain_map_unavailable')?></p><?php endif; ?>
<button><?=$rt('visualizer_preview')?></button>
</form>
<?php if($regionModel!==null): $mesh=$regionModel['mesh']; ?>
<p role="status"><?=$rt('visualizer_terrain_state')?>: <?=$rh($mesh['state'])?> —
<?=$rt('visualizer_terrain_region_detail')?>: <?=$rh((string)$mesh['stride'])?> —
<?=$rt('visualizer_terrain_region_selected')?>: <?=$rh($mesh['selected_windows'].' / '.$mesh['total_windows'])?>.</p>
<p><?=$rt('visualizer_terrain_region_cells')?>: <?=$rh($mesh['represented_cells'].' / '.$mesh['region_cells'])?> —
<?=$rt('visualizer_terrain_faces')?>: <?=$rh((string)$regionModel['display_faces'])?> —
<?=$rt('visualizer_terrain_region_omitted')?>: <?=$rh((string)$mesh['omitted_cells'])?>.</p>
<?php if(isset($mesh['viewport'])): ?>
<p><?=$rt('visualizer_terrain_region_viewport')?>: <?=$rh($mesh['represented_viewport_cells'].' / '.$mesh['viewport_cells'])?> —
<?=$rh($mesh['viewport_state'])?>.</p>
<?php endif; ?>
<?php if($regionModel['map']!==null): $map=$regionModel['map']; ?>
<p><?=$rt('visualizer_terrain_map')?>: <?=$rh($map['attribution'])?> — <?=$rh($map['license'])?>.
<?=$rt('visualizer_terrain_region_linked')?>: <?=$rh((string)$map['linked_faces'])?>.</p>
<?php if($regionModel['selection']===null): $visualizerPair=$map['pair'];require DR.'/templates/admin/components/visualizer-linked.php'; endif; ?>
<?php elseif($regionModel['browser']!==null): $visualizerModel=$regionModel['browser'];unset($visualizerSave);require DR.'/templates/admin/components/visualizer-panel.php'; endif; ?>
<?php if($regionModel['selection']!==null): $visualizerSelection=$regionModel['selection'];
    require DR.'/templates/admin/components/visualizer-selection.php'; endif; ?>
<?php if($regionModel['profile']!==null): $regionalProfile=$regionModel['profile'];require __DIR__.'/admin-terrain-region-profile.php'; endif; ?>
<?php if($regionModel['analysis']!==null): $regionalMetric=$regionModel['analysis'];require __DIR__.'/admin-terrain-region-metrics.php'; endif; ?>
<details><summary><?=$rt('visualizer_terrain_map_coverage')?></summary>
<table><thead><tr><th scope="col"><?=$rt('visualizer_terrain_region_index')?></th><th scope="col"><?=$rt('visualizer_sky_terrain_samples')?></th><th scope="col"><?=$rt('visualizer_terrain_region_cells')?></th><th scope="col"><?=$rt('visualizer_terrain_faces')?></th></tr></thead><tbody>
<?php foreach($mesh['windows'] as $w): ?>
<tr><th scope="row"><?=$rh((string)$w['index'])?></th><td><?=$rh($w['available_nodes'].' / '.$w['total_nodes'])?></td>
<td><?=$rh($w['represented_cells'].' / '.$w['total_cells'])?></td><td><?=$rh((string)$w['display_faces'])?></td></tr>
<?php endforeach; ?>
</tbody></table>
<p>SHA-256: <?=$rh($regionModel['result_sha256'])?></p></details>
<?php endif; ?>
</section>
