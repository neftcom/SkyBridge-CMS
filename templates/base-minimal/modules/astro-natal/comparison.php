<?php
// SPDX-License-Identifier: MIT
if($guide['id']==='elements-modes'):
    foreach(['elements'=>'element_count','modalities'=>'modality_count'] as $group=>$count):
        foreach($facts[$group] as $key): ?>
<p><?=$t('rule_'.$key)?> (<?=cms_h($facts[$count].'/'.$facts['body_count'])?>)</p>
<?php endforeach; endforeach;
elseif($guide['id']==='house-groups'): foreach($facts['house_counts'] as $key=>$count): ?>
<p><?=$t('type_'.$key)?> · <?=cms_h($count)?></p>
<?php endforeach;
elseif($guide['id']==='natal-hemispheres'): foreach($facts['hemisphere_counts'] as $side=>$count): ?>
<p><?=$t('hemisphere_'.$side)?> · <?=cms_h($count)?></p>
<?php endforeach; endif; ?>
