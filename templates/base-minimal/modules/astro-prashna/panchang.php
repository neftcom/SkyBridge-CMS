<?php
// SPDX-License-Identifier: MIT
$timeline=$m['timeline'];
?>
<section data-prashna-panchang><h3><?=$t('panchang')?></h3>
<dl><?php foreach($f['initial'] as $key=>$value): ?><dt><?=$t($key)?></dt><dd><?=$value?></dd><?php endforeach; ?></dl>
<?php if($timeline!==null):
$colors=['tithi'=>'fire','karana-half'=>'earth','nakshatra'=>'air','yoga'=>'water'];
$ink=$palette['foreground'];$objects=[cms_visualizer_chart_rect('paper',0,0,400,141,$palette['background'])];$lanes=[];
foreach(array_keys($colors) as $i=>$kind) {
    $lanes[$kind]=$y=18+$i*28;
    $objects[]=cms_visualizer_chart_text('label-'.$kind,4,$y+4,cms_mt('astro-prashna',str_replace('-','_',$kind)),$ink,'start','12');
    $objects[]=cms_visualizer_chart_line('lane-'.$kind,156,$y,388,$y,cms_visualizer_chart_style('none',$palette[$colors[$kind]],'2','0.65'));
}
foreach([0,12,24] as $i=>$hours) $objects[]=cms_visualizer_chart_text('clock-'.$i,156+116*$i,130,
    gmdate('H:i',$f['epoch']+$hours*3600),$ink,['start','middle','end'][$i],'11');
foreach($timeline['events'] as $i=>$event) {
    $x=156+232*((strtotime($event['from_utc'])+strtotime($event['to_utc']))/2-$f['epoch'])/86400;
    $objects[]=cms_visualizer_astro_diagram_circle('boundary-'.$i,[$x,$lanes[$event['kind']]],5,$palette[$colors[$event['kind']]],$ink);
}
$scene=['format'=>1,'title'=>cms_mt('astro-prashna','panchang'),'description'=>'UTC','width'=>400,'height'=>141,
    'layers'=>[['id'=>'panchang','visible'=>true,'objects'=>$objects]]]; ?>
<figure><?=cms_visualizer_svg($scene)['svg']?><figcaption><?=cms_h($f['utc'].' – '.$timeline['end'])?></figcaption></figure>
<table><thead><tr><th scope="col"><?=$t('element')?></th><th scope="col">№</th><th scope="col">UTC</th></tr></thead><tbody>
<?php foreach($timeline['events'] as $event): ?><tr><th scope="row"><?=$t(str_replace('-','_',$event['kind']))?></th><td><?=$event['index']?></td>
<td><?=cms_h($event['from_utc'])?><?php if($event['from_utc']!==$event['to_utc']): ?> – <?=cms_h($event['to_utc'])?><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?></section>
