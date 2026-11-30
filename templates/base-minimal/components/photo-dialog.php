<?php require_once __DIR__.'/field-control.php';$photoLocale=cms_locale();$photoLabel=static fn($key)=>cms_h(cms_t($key,$photoLocale)); ?>
<template id="cms-photo-dialog">
      <h2><?=$photoLabel('photo')?></h2>
      <label><?=$photoLabel('photo_device')?> <?=cms_file_input(['mode'=>'local','accept'=>'image/jpeg,image/png,image/webp,image/gif'])?></label>
      <button type="button" data-library><?=$photoLabel('photo_library')?></button>
      <fieldset hidden><legend><?=$photoLabel('photo_processing')?></legend>
      <label><?=$photoLabel('photo_mode')?> <select data-mode>
        <option value="original"><?=$photoLabel('photo_original')?></option><option value="crop"><?=$photoLabel('photo_crop')?></option>
        <option value="fit"><?=$photoLabel('photo_fit')?></option><option value="stretch"><?=$photoLabel('photo_stretch')?></option>
      </select></label>
      <div data-settings><label><?=$photoLabel('photo_width')?> <input data-width type="number" min="1" step="1" style="width:6em"></label>
        <label><?=$photoLabel('photo_height')?> <input data-height type="number" min="1" step="1" style="width:6em"></label>
        <label><?=$photoLabel('photo_format')?> <select data-format><option value="image/jpeg">JPEG</option><option value="image/webp">WebP</option><option value="image/png">PNG</option></select></label>
        <label data-quality-label><?=$photoLabel('photo_quality')?> <input type="range" min="1" max="100" value="85" data-quality><output data-percent>85%</output></label>
      </div>
      <div><label data-x-label><?=$photoLabel('photo_horizontal')?> <input data-x type="range" min="0" max="100" value="50"></label>
        <label data-y-label><?=$photoLabel('photo_vertical')?> <input data-y type="range" min="0" max="100" value="50"></label></div>
      <canvas aria-label="<?=$photoLabel('photo_preview')?>" style="display:block;max-width:100%;height:auto;margin:.5em 0"></canvas>
      <output data-info></output></fieldset><p role="status"></p>
      <button type="button" data-apply disabled><?=$photoLabel('photo_apply')?></button> <button type="button" data-cancel><?=$photoLabel('editor_cancel')?></button>
</template>
