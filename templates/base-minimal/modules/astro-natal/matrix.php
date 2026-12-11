<?php
$glyphs=['sun'=>'☉','moon'=>'☽','mercury'=>'☿','venus'=>'♀','mars'=>'♂','jupiter'=>'♃','saturn'=>'♄','uranus'=>'♅','neptune'=>'♆','pluto'=>'♇'];
$keys=[];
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
$ids=array_map(static fn($e): string=>'aspect-'.$keys[$e['a']][$e['b']],$pattern['edges']); ?>
<li data-wheel-config="pattern-<?=$i?>" data-wheel-edges="<?=cms_h(implode(' ',$ids))?>"><?=$t('pattern_'.$pattern['id'])?> · <?=implode(', ',array_map($planet,$pattern['bodies']))?></li>
<?php endforeach; ?></ul><?php endif; ?>
