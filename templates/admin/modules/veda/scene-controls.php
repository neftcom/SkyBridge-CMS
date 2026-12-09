<?php
// SPDX-License-Identifier: MIT
// Shared presentation controls; no form submission or calculation input.
if(!is_callable($vw??null))throw new InvalidArgumentException('visualizer_scene_labels');
?>
<section class="wide veda-scene-controls" data-spatial-controls hidden>
    <div class="veda-scene-buttons" role="group" aria-label="<?=$vw('scene_view')?>">
        <?php foreach(['both'=>'scene_both','earth'=>'earth','local'=>'sky'] as $mode=>$label): ?>
        <button type="button" data-spatial-view="<?=$mode?>" aria-pressed="<?=$mode==='both'?'true':'false'?>"><?=$vw($label)?></button>
        <?php endforeach; ?>
    </div>
    <fieldset class="veda-scene-layers">
        <legend><?=$vw('scene_layers')?></legend>
        <?php foreach(['bodies'=>'scene_bodies','tracks'=>'scene_tracks','horizon'=>'scene_horizon','equator'=>'reference_equator','ecliptic'=>'reference_ecliptic','terrain'=>'scene_terrain'] as $layer=>$label): ?>
        <label><input type="checkbox" data-spatial-layer="<?=$layer?>" checked> <?=$vw($label)?></label>
        <?php endforeach; ?>
    </fieldset>
    <p><?=$vw('scene_layer_help')?></p>
</section>
