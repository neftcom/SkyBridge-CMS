<?php
// The server supplies two authorized browser models and a validated link set.
$vlh='cms_h';
?>
<div class="cms-visualizer-linked" data-visualizer-linked data-binding="<?=$vlh(json_encode($visualizerPair['binding'],JSON_THROW_ON_ERROR))?>">
    <div data-visualizer-side="source">
        <h3><?=$vlh($visualizerPair['source']['title'])?></h3>
        <?php $visualizerModel=$visualizerPair['source'];unset($visualizerSave);require __DIR__.'/visualizer-panel.php'; ?>
    </div>
    <div data-visualizer-side="target">
        <h3><?=$vlh($visualizerPair['target']['title'])?></h3>
        <?php $visualizerModel=$visualizerPair['target'];unset($visualizerSave);require __DIR__.'/visualizer-panel.php'; ?>
    </div>
</div>
