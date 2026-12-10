<?php
// Common administration view; $visualizerModel is produced by the core.
require_once __DIR__.'/icons.php';
$vh='cms_h';$vt=static fn($k)=>cms_h(cms_t($k));$m=$visualizerModel;
$visualizerLayerNames=['sky-grid'=>'visualizer_layer_sky_grid','terrain-horizon'=>'visualizer_layer_terrain_horizon',
    'sky-legend'=>'visualizer_layer_sky_legend','axes'=>'visualizer_layer_chart_axes','categories'=>'visualizer_layer_categories'];
$visualizerLayerText=static fn(array $layer):string=>$layer['label']??(isset($visualizerLayerNames[$layer['id']])?
    cms_t($visualizerLayerNames[$layer['id']]):$layer['id']);
?>
<section class="cms-visualizer" data-visualizer-panel data-initial-view="<?=$vh(json_encode($m['view'],JSON_THROW_ON_ERROR))?>" data-default-view="<?=$vh(json_encode($m['default_view'],JSON_THROW_ON_ERROR))?>" data-width="<?=$vh($m['width'])?>" data-height="<?=$vh($m['height'])?>" data-scene-sha256="<?=$vh($m['scene_sha256'])?>" aria-label="<?=$vh($m['title'])?>">
    <div class="cms-visualizer-toolbar">
        <?php foreach(['zoom-in'=>['plus','visualizer_zoom_in'],'zoom-out'=>['minus','visualizer_zoom_out'],
            'left'=>['left','visualizer_left'],'right'=>['right','visualizer_right'],
            'up'=>['up','visualizer_up'],'down'=>['down','visualizer_down'],
            'reset'=>['refresh','visualizer_reset']] as $action=>[$symbol,$key]): ?>
        <button type="button" data-visualizer-action="<?=$vh($action)?>" aria-label="<?=$vt($key)?>" title="<?=$vt($key)?>"><?=cms_admin_icon($symbol)?></button>
        <?php endforeach; ?>
    </div>
    <?php if($m['layers']): ?>
    <details class="cms-visualizer-layer-menu" data-visualizer-layer-menu>
        <summary aria-label="<?=$vt('visualizer_layers')?>" title="<?=$vt('visualizer_layers')?>"><?=cms_admin_icon('layers')?></summary>
        <div class="cms-visualizer-layers" role="group" aria-label="<?=$vt('visualizer_layers')?>">
            <?php foreach($m['layers'] as $layer): ?>
            <label><input type="checkbox" data-visualizer-layer="<?=$vh($layer['id'])?>" <?=$layer['visible']?'checked':''?>> <span><?=$vh($visualizerLayerText($layer))?></span></label>
            <?php endforeach; ?>
        </div>
    </details>
    <?php endif; ?>
    <div class="cms-visualizer-canvas" data-visualizer-canvas tabindex="0" aria-label="<?=$vt('visualizer_keyboard_help')?>"><?=$m['svg']?></div>
    <label><?=$vt('visualizer_selected')?> <select data-visualizer-selection><option value=""><?=$vt('visualizer_no_selection')?></option>
        <?php foreach($m['objects'] as $object): ?><option value="<?=$vh($object['id'])?>" data-layer="<?=$vh($object['layer'])?>"><?=$vh($object['id'])?></option><?php endforeach; ?>
    </select></label>
    <output data-visualizer-scale aria-live="polite"><?=round(100*(float)$m['width']/(float)$m['view']['width'])?>%</output>
    <?php if(isset($visualizerSave)): ?>
    <form method="post" action="<?=$vh($visualizerSave['url'])?>" data-visualizer-save>
        <?=sps_admin_csrf_input()?>
        <input type="hidden" name="visualizer_revision" value="<?=$vh($visualizerSave['revision'])?>">
        <input type="hidden" name="visualizer_entry" data-visualizer-entry value="<?=$vh(json_encode(['scene_sha256'=>$m['scene_sha256'],'view'=>$m['view']],JSON_THROW_ON_ERROR))?>">
        <button name="visualizer_action" value="save"><?=$vt('save')?></button>
        <?php if($visualizerSave['has_saved']): ?><button name="visualizer_action" value="clear"><?=$vt('visualizer_reset')?></button><?php endif; ?>
    </form>
    <?php endif; ?>
</section>
<link rel="stylesheet" href="/templates/admin/assets/core/visualizer.css?build=<?=defined('BUILD_ID')?(int)BUILD_ID:0?>">
<script type="module" src="/templates/admin/assets/core/visualizer.js"></script>
