<?php
// SPDX-License-Identifier: MIT
$rows=$f['strength']['rows'];$title=cms_mt('astro-jyotish','bala_sthana');
$max=max(100,ceil(max(array_map('floatval',array_column($rows,'sthana')))/100)*100);
$ink=$palette['foreground'];$objects=[cms_visualizer_chart_rect('paper',0,0,410,202,$palette['background'])];
foreach([0,0.5,1] as $i=>$fraction) {
    $x=96+248*$fraction;
    $objects[]=cms_visualizer_chart_line('tick-'.$i,$x,8,$x,175,cms_visualizer_chart_style('none',$ink,'0.8','0.35'));
    $objects[]=cms_visualizer_chart_text('scale-'.$i,$x,193,(string)($fraction*$max),$ink);
}
foreach($rows as $i=>$r) {
    $y=12+24*$i;$value=(float)$r['sthana'];
    $objects[]=cms_visualizer_chart_text('body-'.$i,90,$y+10,cms_mt('astro-jyotish','body_'.$r['body']),$ink,'end','12');
    $objects[]=cms_visualizer_chart_rect('strength-'.$i,96,$y,248*$value/$max,13,cms_visualizer_astro_sign_ink($chart['positions'][$i]['sign'],$palette));
    $objects[]=cms_visualizer_chart_text('value-'.$i,402,$y+11,number_format($value,1,'.',''),$ink,'end','12');
}
$scene=['format'=>1,'title'=>$title,'description'=>cms_mt('astro-jyotish','virupas'),'width'=>410,'height'=>202,
    'layers'=>[['id'=>'strength','visible'=>true,'objects'=>$objects]]]; ?>
<section data-jyotish-strength><h3><?=cms_h($title)?></h3><figure><?=cms_visualizer_svg($scene)['svg']?><figcaption><?=$t('strength_scale')?></figcaption></figure>
<details><summary><?=$t('strength_parts')?></summary><table><thead><tr>
<th><?=$t('body')?></th><?php foreach(['sthana','dig','naisargika','drig'] as $key): ?><th><?=$t('bala_'.$key)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($rows as $r): ?><tr><th scope="row"><?=$planet($r['body'])?></th>
<?php foreach([$r['sthana'],$r['dig'],$r['naisargika'],$r['drig']['virupas']] as $v): ?><td><?=cms_h($v)?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></details></section>
