<?php
// The server supplies a validated timeline over a pair of authorized panels.
// No client data is accepted as scene content or authorization.
$tvh='cms_h';$tvt=static fn($key)=>cms_h(cms_t($key));
$tm=$visualizerTimeline['timeline'];$visualizerPair=$visualizerTimeline['pair'];
?>
<section class="cms-visualizer-timeline" data-visualizer-timeline data-timeline="<?=$tvh(json_encode($tm,JSON_THROW_ON_ERROR))?>">
    <div class="cms-visualizer-time-controls">
        <button type="button" data-time-step="-1" aria-label="<?=$tvt('previous')?>">−</button>
        <label>UTC <input type="range" min="0" max="<?=count($tm['frames'])-1?>" value="0" step="1" data-time-index></label>
        <button type="button" data-time-step="1" aria-label="<?=$tvt('next')?>">+</button>
        <output data-time-label title="<?=$tvh(gmdate('Y-m-d\TH:i:s\Z',$tm['frames'][0]['epoch']))?>" aria-live="polite"><?=$tvh(gmdate('Y-m-d H:i:s',$tm['frames'][0]['epoch']))?> UTC</output>
    </div>
    <?php require __DIR__.'/visualizer-linked.php'; ?>
</section>
