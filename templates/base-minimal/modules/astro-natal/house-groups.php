<?php
// SPDX-License-Identifier: MIT
$groups=mod_astro_natal__house_groups($f);
$numbers=array_flip(array_column($wheelPositions,'body'));
?>
<table data-natal-house-groups><caption><?=$t('house_distribution')?></caption>
<thead><tr><th scope="col"><?=$t('house_type')?></th><th scope="col"><?=$t('count')?></th>
<th scope="col"><?=cms_h(cms_t('visualizer_sky_bodies'))?></th></tr></thead><tbody>
<?php foreach($groups as $kind=>$members):
    $key='house-'.$kind;
    $bodyNumbers=array_map(static fn($row):int=>$numbers[$row['body']]+1,$members);
    $occupied=array_unique(array_column($members,'house'));
?>
<tr data-wheel-group="<?=$key?>" data-wheel-members="<?=cms_h(implode(' ',$bodyNumbers))?>" data-wheel-houses="<?=cms_h(implode(' ',$occupied))?>">
<th scope="row"><span data-wheel-group-title><?=$t('type_'.$kind)?></span></th><td><?=count($members)?></td>
<td><?php if(!$members): ?>—<?php else: ?>
<span data-wheel-group-bodies><?=implode(' · ',array_map(static fn($row):string=>$planet($row['body']).' ('.(int)$row['house'].')',$members))?></span>
<button type="button" hidden aria-label="<?=$t('show_group')?> · <?=$t('type_'.$kind)?>" data-wheel-group-link="<?=$key?>"><?=$t('show_group')?></button>
<?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table>
