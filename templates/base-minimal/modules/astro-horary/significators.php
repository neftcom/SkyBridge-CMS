<?php
// SPDX-License-Identifier: MIT
$bodyNumbers=array_flip(array_column($wheelPositions,'body'));
?>
<section data-horary-rules><h3><?=$t('topic_'.$r['topic'])?></h3>
<table data-horary-roles><caption><?=$t('significators')?></caption>
<thead><tr><th scope="col"><?=$t('role')?></th><th scope="col"><?=$t('ruled_house')?></th>
<th scope="col"><?=$t('placement')?></th></tr></thead><tbody>
<?php foreach($r['roles'] as $role=>$point):
    $key='role-'.$role;
?>
<tr data-wheel-group="<?=$key?>" data-wheel-members="<?=$bodyNumbers[$point['body']]+1?>" data-wheel-houses="<?=(int)$point['ruled_house']?>">
<th scope="row"><span data-wheel-group-title><?=$t('role_'.$role)?></span></th>
<td><?=$t('house')?> <?=(int)$point['ruled_house']?> · <?=cms_visualizer_astro_sign_glyph($point['cusp_sign'])?></td>
<td><span data-wheel-group-bodies><?=$planet($point['body'])?> · <?=cms_visualizer_astro_sign_glyph($point['sign'])?> · <?=$t('house')?> <?=(int)$point['occupied_house']?><br>
<?=$t('sign_ruler')?> · <?=$planet($point['sign_ruler'])?></span>
<button type="button" hidden aria-label="<?=$t('show_ruler')?> · <?=$t('role_'.$role)?>" data-wheel-group-link="<?=$key?>"><?=$t('show_ruler')?></button></td></tr>
<?php endforeach; ?></tbody></table>
<p><?=$t('phase_'.$r['phase'])?><?php if($r['aspect']!==null): ?> · <?=(int)$r['aspect']?>° (<?=$t('orb')?> <?=$h($r['orb'])?>°)
<button type="button" hidden data-wheel-preferred-link><?=$t('show_aspect')?></button><?php endif; ?></p>
<?php if($r['mutual_domicile']): ?><p><?=$t('reception')?></p><?php endif; ?></section>
