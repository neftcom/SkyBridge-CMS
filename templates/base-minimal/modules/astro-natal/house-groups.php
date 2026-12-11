<?php
// SPDX-License-Identifier: MIT
$numbers=array_flip(array_column($wheelPositions,'body'));
$tables=[
    ['house','house_distribution','house_type','type_',mod_astro_natal__house_groups($f)],
    ['half','hemisphere_distribution','hemisphere_distribution','hemisphere_',mod_astro_natal__hemispheres($wheelPositions)],
];
foreach($tables as [$prefix,$caption,$heading,$label,$groups]): ?>
<table <?=$prefix==='house'?'data-natal-house-groups':'data-natal-hemispheres'?>><caption><?=$t($caption)?></caption>
<thead><tr><th scope="col"><?=$t($heading)?></th><th scope="col"><?=$t('count')?></th>
<th scope="col"><?=cms_h(cms_t('visualizer_sky_bodies'))?></th></tr></thead><tbody>
<?php foreach($groups as $kind=>$members):
    $key=$prefix.'-'.$kind;
    $bodyNumbers=array_map(static fn($row):int=>$numbers[$row['body']]+1,$members);
    $occupied=array_unique(array_column($members,'house'));
?>
<tr data-wheel-group="<?=$key?>" data-wheel-members="<?=cms_h(implode(' ',$bodyNumbers))?>" data-wheel-houses="<?=cms_h(implode(' ',$occupied))?>">
<th scope="row"><span data-wheel-group-title><?=$t($label.$kind)?></span></th><td><?=count($members)?> <meter aria-hidden="true" min="0" max="<?=count($wheelPositions)?>" value="<?=count($members)?>"></meter></td>
<td><?php if(!$members): ?>—<?php else: ?>
<span data-wheel-group-bodies><?=implode(' · ',array_map(static fn($row):string=>$planet($row['body']).' ('.(int)$row['house'].')',$members))?></span>
<button type="button" hidden aria-label="<?=$t('show_group')?> · <?=$t($label.$kind)?>" data-wheel-group-link="<?=$key?>"><?=$t('show_group')?></button>
<?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table>
<?php endforeach; ?>
<small><a href="https://www.astro.com/astrowiki/en/Axis" lang="en">AstroWiki · Axis</a> · <a href="https://www.astro.com/astrowiki/en/Eastern_Hemisphere" lang="en">AstroWiki · Eastern Hemisphere</a></small>
