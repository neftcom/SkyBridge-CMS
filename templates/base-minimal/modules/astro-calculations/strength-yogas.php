<?php if($facts['strength']!==null): $strength=$facts['strength']; ?>
<h3><?=$t('partial_shadbala')?></h3><p><?=$t('partial_shadbala_help')?></p>
<p><?=cms_h($strength['convention'])?> · <?=$t('virupas')?></p>
<?php if($strength['rounded_boundary_disagreement']): ?><p role="status"><?=$t('varga_boundary')?></p><?php endif; ?>
<table><thead><tr><?php foreach(['body','bala_uchcha','bala_saptavargaja','bala_ojayugma','bala_kendradi','bala_drekkana','bala_sthana','bala_dig','bala_naisargika','bala_drig','bala_nathonatha','bala_paksha','bala_cheshta'] as $k): ?><th scope="col"><?=$t($k)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($strength['rows'] as $r): ?><tr><th scope="row"><?=$t('body_'.$r['body'])?></th>
<?php foreach(['uchcha','saptavargaja','ojayugma','kendradi','drekkana','sthana','dig','naisargika'] as $key): $v=$key==='saptavargaja'?$r[$key]['virupas']:$r[$key]; ?><td><?=cms_h(number_format((float)$v,2,'.',''))?></td><?php endforeach; ?>
<td><?=cms_h($r['drig']['virupas'])?></td><td><?=cms_h($r['kala_parts']['nathonatha'])?></td><td><?=cms_h($r['kala_parts']['paksha'])?></td><td><?=$r['cheshta']===null?$t('bala_unavailable'):cms_h($r['cheshta'])?></td></tr><?php endforeach; ?>
</tbody></table>
<?php foreach($strength['rows'] as $r): ?><details><summary><?=$t('bala_saptavargaja')?> · <?=$t('body_'.$r['body'])?></summary>
<table><thead><tr><th><?=$t('vargas_title')?></th><th><?=$t('sign')?></th><th><?=$t('ruler')?></th><th><?=$t('bala_condition')?></th><th><?=$t('virupas')?></th></tr></thead><tbody>
<?php foreach($r['saptavargaja']['divisions'] as $d): ?><tr><th scope="row">D<?=cms_h($d['division'])?></th><td><?=cms_h($d['sign'])?></td><td><?=$t('body_'.$d['ruler'])?></td><td><?=$t('bala_'.$d['condition'])?></td><td><?=cms_h($d['virupas'])?></td></tr><?php endforeach; ?>
</tbody></table></details><?php endforeach; ?>
<?php foreach($strength['rows'] as $r): ?><details><summary><?=$t('bala_drig_details')?> · <?=$t('body_'.$r['body'])?></summary>
<table><thead><tr><?php foreach(['body','bala_drig_angle','bala_drig_raw','bala_drig_term'] as $k): ?><th scope="col"><?=$t($k)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($r['drig']['terms'] as $d): ?><tr><th scope="row"><?=$t('body_'.$d['body'])?></th><td><?=cms_h($d['angle'])?>°</td><td><?=cms_h($d['aspect_virupas'])?></td><td><?=cms_h($d['virupas'])?></td></tr><?php endforeach; ?>
</tbody></table></details><?php endforeach; ?>
<?php endif; ?>
<?php if($facts['graha_drishti']!==null): ?>
<h3><?=$t('graha_drishti_title')?></h3><p><?=$t('graha_drishti_help')?></p>
<table><thead><tr><?php foreach(['body','graha_distance','sign','house','graha_targets'] as $k): ?><th scope="col"><?=$t($k)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($facts['graha_drishti']['rows'] as $d): ?><tr><th scope="row"><?=$t('body_'.$d['body'])?></th><td><?=cms_h($d['distance'])?></td><td><?=cms_h($d['sign'])?></td><td><?=cms_h($d['whole_sign_house'])?></td><td><?php foreach($d['targets'] as $i=>$target): ?><?=$i?', ':''?><?=$t('body_'.$target)?><?php endforeach; ?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?>
<?php if($facts['yoga_conditions']!==null): ?>
<h3><?=$t('yoga_conditions')?></h3><p><?=$t('yoga_conditions_help')?></p>
<table><thead><tr><th><?=$t('yoga_conditions')?></th><th><?=$t('yoga_base_match')?></th><th><?=$t('body')?></th></tr></thead><tbody>
<?php foreach($facts['yoga_conditions']['rows'] as $r): ?><tr><th scope="row"><?=$t('yoga_'.$r['id'])?></th><td><?=$t($r['matched']?'fact_yes':'fact_no')?></td>
<td><?php foreach($r['bodies'] as $i=>$body): ?><?=$i?', ':''?><?=$t('body_'.$body)?><?php endforeach; ?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?>
<?php if($facts['yogini']!==null): $y=$facts['yogini']; ?>
<h3><?=$t('yogini_title')?></h3><p><?=$t('yogini_help')?></p>
<?php if($y['state']!=='candidate'): ?><p role="status"><?=$t('yogini_boundary_uncertain')?></p><?php else: ?>
<p><?=$t('yogini_'.$y['first'])?> · <?=$t('birth_balance')?>: <?=cms_h($y['birth_balance_years'])?></p>
<details><summary><?=$t('yogini_periods')?></summary>
<?php foreach($y['periods'] as $r): ?><details><summary><?=$t('yogini_'.$r['yogini'])?> · <?=$t('body_'.$r['ruler'])?> · <?=cms_h($r['start_utc'])?> — <?=cms_h($r['end_utc'])?></summary>
<table><thead><tr><th><?=$t('ruler')?></th><th><?=$t('start_utc')?></th><th><?=$t('end_utc')?></th></tr></thead><tbody>
<?php foreach($r['subperiods'] as $s): ?><tr><td><?=$t('yogini_'.$s['yogini'])?> · <?=$t('body_'.$s['ruler'])?></td><td><?=cms_h($s['start_utc'])?></td><td><?=cms_h($s['end_utc'])?></td></tr><?php endforeach; ?>
</tbody></table></details><?php endforeach; ?>
</details><?php endif; endif; ?>

<?php if($facts['ashtakavarga']!==null): $av=$facts['ashtakavarga']; ?>
<h3><?=$t('ashtakavarga_title')?></h3><p><?=$t('ashtakavarga_help')?></p>
<p><?=cms_h($av['convention'])?></p>
<svg xmlns="http://www.w3.org/2000/svg" width="100%" viewBox="0 0 480 210" role="img" aria-label="<?=$t('ashtakavarga_sarva')?>">
<?php foreach($av['sarva'] as $i=>$v): $x=12+$i*39;$height=150*$v/56; ?>
<rect x="<?=$x?>" y="<?=170-$height?>" width="28" height="<?=$height?>" rx="2" fill="#527a66"/>
<text x="<?=$x+14?>" y="<?=164-$height?>" text-anchor="middle" font-size="12" fill="currentColor"><?=cms_h($v)?></text>
<text x="<?=$x+14?>" y="188" text-anchor="middle" font-size="12" fill="currentColor"><?=cms_h($av['signs'][$i])?></text>
<?php endforeach; ?>
<path d="M8 170H478" stroke="currentColor" fill="none"/>
</svg>

<table><thead><tr><th scope="col"><?=$t('body')?></th><?php foreach($av['signs'] as $s): ?><th scope="col"><?=cms_h($s)?></th><?php endforeach; ?><th scope="col"><?=$t('koota_total')?></th></tr></thead><tbody>
<?php foreach($av['rows'] as $r): ?><tr><th scope="row"><?=$t('body_'.$r['body'])?></th><?php foreach($r['points'] as $v): ?><td><?=cms_h($v)?></td><?php endforeach; ?><td><?=cms_h($r['total'])?></td></tr><?php endforeach; ?>
<tr><th scope="row"><?=$t('ashtakavarga_sarva')?></th><?php foreach($av['sarva'] as $v): ?><td><?=cms_h($v)?></td><?php endforeach; ?><td><?=cms_h($av['total'])?></td></tr></tbody></table>
<?php foreach($av['rows'] as $r): ?><details><summary><?=$t('ashtakavarga_contributors')?> · <?=$t('body_'.$r['body'])?></summary>
<table><thead><tr><th scope="col"><?=$t('body')?></th><?php foreach($av['signs'] as $s): ?><th scope="col"><?=cms_h($s)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($r['contributors'] as $c): ?><tr><th scope="row"><?=$t($c['body']==='ascendant'?'ascendant':'body_'.$c['body'])?></th><?php foreach($c['points'] as $v): ?><td><?=cms_h($v)?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></details><?php endforeach; ?>
<?php endif; ?>

<?php if($facts['western_natal']!==null): $wn=$facts['western_natal']; ?>
<h3><?=$t('western_natal_title')?></h3><p><?=$t('western_natal_help')?></p>
<?php foreach(['elements'=>'element_','modalities'=>'modality_'] as $group=>$prefix): ?>
<h4><?=$t('western_'.$group)?></h4><dl><?php foreach($wn[$group] as $key=>$v): ?><dt><?=$t($prefix.$key)?></dt><dd><meter min="0" max="<?=max(1,(int)$wn['body_count'])?>" value="<?=cms_h($v)?>"><?=cms_h($v)?></meter> <?=cms_h($v)?></dd><?php endforeach; ?></dl>
<?php endforeach; ?>
<?php foreach(['minor_aspects'=>'western_minor','angle_aspects'=>'western_angles'] as $key=>$label): ?>
<h4><?=$t($label)?></h4>
<table><thead><tr><?php foreach(['body','body','aspect_angle','orb','phase'] as $col): ?><th scope="col"><?=$t($col)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($wn[$key] as $row): ?><tr><td><?=$t('body_'.$row['a'])?></td><td><?=$t(in_array($row['b'],['ascendant','midheaven'],true)?$row['b']:'body_'.$row['b'])?></td><td><?=cms_h($row['aspect'])?>°</td><td><?=cms_h($row['orb'])?>°</td><td><?=$t('phase_'.$row['phase'])?></td></tr><?php endforeach; ?>
</tbody></table><?php endforeach; ?>
<h4><?=$t('western_patterns')?></h4><p><?=$t('western_patterns_help')?></p>
<?php if(!$wn['patterns']): ?><p><?=$t('none_found')?></p><?php endif; ?>
<?php $longitudeByBody=array_column($chart['positions'],'longitude','body'); ?>
<?php foreach($wn['patterns'] as $pattern): ?>
<details>
<summary><?=$t('pattern_'.$pattern['id'])?> · <?php foreach($pattern['bodies'] as $i=>$body): ?><?=$i?', ':''?><?=$t('body_'.$body)?><?php endforeach; ?></summary>
<p><?=$t('pattern_max_orb')?>: <?=cms_h($pattern['max_orb'])?>°<?php if($pattern['focal']!==null): ?> · <?=$t('pattern_focal')?>: <?=$t('body_'.$pattern['focal'])?><?php endif; ?></p>
<svg xmlns="http://www.w3.org/2000/svg" width="100%" viewBox="0 0 420 420" role="img" aria-label="<?=$t('pattern_'.$pattern['id'])?>">
<circle cx="210" cy="210" r="155" stroke="currentColor" fill="none"/>
<?php foreach($pattern['edges'] as $e):
$p1=mod_astro_calculations__wheel_point((float)$longitudeByBody[$e['a']],(float)$chart['ascendant'],155);
$p2=mod_astro_calculations__wheel_point((float)$longitudeByBody[$e['b']],(float)$chart['ascendant'],155);
$color=match($e['aspect']){90,180=>'#a64c38',60,120=>'#36788a',default=>'#777777'};
?>
<line x1="<?=$p1[0]?>" y1="<?=$p1[1]?>" x2="<?=$p2[0]?>" y2="<?=$p2[1]?>" stroke="<?=$color?>" stroke-width="2"/>
<?php endforeach; ?>
<?php foreach($pattern['bodies'] as $i=>$body): $p=mod_astro_calculations__wheel_point((float)$longitudeByBody[$body],(float)$chart['ascendant'],155); ?>
<circle cx="<?=$p[0]?>" cy="<?=$p[1]?>" r="11" fill="#ffffff" stroke="#685021"/>
<text x="<?=$p[0]?>" y="<?=$p[1]?>" font-size="12" text-anchor="middle" dominant-baseline="middle" fill="#263531"><?=$i+1?></text>
<?php endforeach; ?>
</svg>
<ol><?php foreach($pattern['bodies'] as $body): ?><li><?=$t('body_'.$body)?> · <?=cms_h($longitudeByBody[$body])?>°</li><?php endforeach; ?></ol>
<table><thead><tr><?php foreach(['body','body','aspect_angle','orb'] as $col): ?><th scope="col"><?=$t($col)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($pattern['edges'] as $e): ?><tr><td><?=$t('body_'.$e['a'])?></td><td><?=$t('body_'.$e['b'])?></td><td><?=cms_h($e['aspect'])?>°</td><td><?=cms_h($e['orb'])?>°</td></tr><?php endforeach; ?>
</tbody></table>
</details>
<?php endforeach; endif; ?>
