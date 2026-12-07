<?php
// SPDX-License-Identifier: MIT
// Only server-validated authorized panel models and selection groups.
$sh='cms_h';
?>
<section class="cms-visualizer-linked" data-visualizer-selection-group data-binding="<?=$sh(json_encode($visualizerSelection['binding'],JSON_THROW_ON_ERROR))?>">
<?php foreach($visualizerSelection['panels'] as $visualizerModel): ?>
<div><h3><?=$sh($visualizerModel['title'])?></h3>
<?php unset($visualizerSave);require __DIR__.'/visualizer-panel.php'; ?>
</div>
<?php endforeach; ?>
</section>
