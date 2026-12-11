<?php
$glyphs=['sun'=>'☉','moon'=>'☽','mercury'=>'☿','venus'=>'♀','mars'=>'♂','jupiter'=>'♃','saturn'=>'♄','uranus'=>'♅','neptune'=>'♆','pluto'=>'♇'];
$keys=[];
$numberByBody=array_flip(array_column($wheelPositions,'body'));
foreach($wheelPairs as $i=>$pair) $keys[$pair['a']][$pair['b']]=$keys[$pair['b']][$pair['a']]=$i;
?>
<table class="astro-natal-matrix" data-natal-matrix><caption><?=$t('matrix')?></caption><thead><tr><td></td>
<?php foreach($wheelPositions as $p): ?><th scope="col" aria-label="<?=$planet($p['body'])?>"><abbr title="<?=$planet($p['body'])?>"><?=$glyphs[$p['body']]?></abbr></th><?php endforeach; ?>
</tr></thead><tbody>
<?php foreach($wheelPositions as $i=>$p): $a=$p['body']; ?><tr><th scope="row" aria-label="<?=$planet($a)?>"><abbr title="<?=$planet($a)?>"><?=$glyphs[$a]?></abbr></th>
<?php foreach($wheelPositions as $j=>$q): $b=$q['body'];$key=$keys[$a][$b]??null; ?>
<td><?php if($j<$i&&$key!==null): $angle=$wheelPairs[$key]['aspect']; ?>
<button type="button" disabled data-wheel-choice="aspect-<?=$key?>" data-kind="<?=in_array($angle,[90,180],true)?'hard':(in_array($angle,[60,120],true)?'soft':'other')?>"
aria-label="<?=$planet($a)?> · <?=$planet($b)?> · <?=$angle?>°"><?=$angle?>°</button>
<?php elseif($i===$j): ?>·<?php endif; ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table>
<?php if($f['natal']['patterns']): ?><h3><?=$t('patterns')?></h3><ul>
<?php foreach($f['natal']['patterns'] as $i=>$pattern):
    $facts=mod_astro_natal__pattern_facts($pattern);
    $ids=array_map(static fn(array $edge): string=>'aspect-'.$keys[$edge['a']][$edge['b']],$pattern['edges']); ?>
<li data-wheel-config="pattern-<?=$i?>" data-wheel-edges="<?=cms_h(implode(' ',$ids))?>"
    <?php if($facts['focal']!==null): ?>data-wheel-focal="<?=$numberByBody[$facts['focal']]+1?>"<?php endif; ?>>
<span data-wheel-config-title><?=$t('pattern_'.$facts['id'])?> · <?=implode(', ',array_map($planet,$facts['bodies']))?></span>
<button type="button" hidden data-wheel-config-link="pattern-<?=$i?>"><?=$t('show_group')?></button>
<?php if($facts['focal']!==null): ?><div><?=$t('focal_body')?> · <?=$planet($facts['focal'])?></div><?php endif; ?>
<div><?=$t('closest_aspects')?><?php foreach($facts['closest'] as $edge):
    $key=$keys[$edge['a']][$edge['b']]; ?>
<button type="button" disabled data-wheel-choice="aspect-<?=$key?>"><?=$planet($edge['a'])?> – <?=$planet($edge['b'])?> · <?=(int)$edge['aspect']?>° · <?=cms_h(cms_t('visualizer_wheel_orb'))?> <?=cms_h($edge['orb'])?>°</button>
<?php endforeach; ?></div></li>
<?php endforeach; ?></ul><?php endif; ?>
