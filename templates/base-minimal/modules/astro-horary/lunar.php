<?php
// SPDX-License-Identifier: MIT
// Each lane uses the same UTC scale. Event numbers link the figure to the table.
$ink=$palette['foreground'];
$left=86;$right=354;$height=179;
$objects=[cms_visualizer_chart_rect('paper',0,0,368,$height,$palette['background'])];
$lanes=[];
foreach($lunar['bodies'] as $i=>$body) {
    $y=20+22*$i;
    $lanes[$body]=$y;
    $objects[]=cms_visualizer_chart_text('label-'.$body,$left-7,$y+4,cms_t('visualizer_sky_'.$body),$ink,'end','12');
    $objects[]=cms_visualizer_chart_line('lane-'.$body,$left,$y,$right,$y,cms_visualizer_chart_style('none',$ink,'0.8','0.4'));
}
$duration=$lunar['end']-$lunar['start'];
foreach([0,0.5,1] as $i=>$fraction) {
    $x=$left+$fraction*($right-$left);
    $objects[]=cms_visualizer_chart_line('tick-'.$i,$x,9,$x,140,cms_visualizer_chart_style('none',$ink,'0.6','0.35'));
    $objects[]=cms_visualizer_chart_text('time-'.$i,$x,160,gmdate($duration<300?'H:i:s':'d/m H:i',$lunar['start']+(int)($duration*$fraction)),
        $ink,['start','middle','end'][$i],'11');
}
foreach($lunar['events'] as $i=>$event) {
    $color=cms_visualizer_astro_aspect_ink($event['aspect'],$palette);
    $mid=(strtotime($event['from_utc'])+strtotime($event['to_utc']))/2;
    $x=$left+($mid-$lunar['start'])*($right-$left)/$duration;
    $y=$lanes[$event['body']];
    $objects[]=cms_visualizer_astro_diagram_circle('contact-'.$i,[$x,$y],8,$color,$ink,'0.5');
    $objects[]=cms_visualizer_chart_text('number-'.$i,$x,$y+3.5,(string)($i+1),'#ffffff','middle','10');
}
$title=cms_mt('astro-horary','lunar_title');
$scene=['format'=>1,'title'=>$title,'description'=>'UTC','width'=>368,'height'=>$height,
    'layers'=>[['id'=>'moon-contacts','visible'=>true,'objects'=>$objects]]];
$bracket=static function(array $e)use($h): string {
    $from=$h($e['from_utc']);$to=$h($e['to_utc']);
    return $from.($from===$to?'':' – '.$to);
};
?>
<section data-horary-lunar><h4><?=$h($title)?></h4>
<figure><?=cms_visualizer_svg($scene)['svg']?><figcaption>
<?=$t('lunar_sign')?> <?=$h(cms_visualizer_astro_sign_glyph($lunar['sign']))?> <?=$h($lunar['sign'])?> · UTC<br>
<?php if($lunar['ingress']): ?><?=$t('lunar_ingress')?> · <?=$bracket($lunar['ingress'])?>
<?php else: ?><?=$t('lunar_window_end')?><?php endif; ?></figcaption></figure>
<?php if($lunar['events']): ?><table><thead><tr><th scope="col">№</th><th scope="col"><?=$t('lunar_partner')?></th>
<th scope="col"><?=$t('contact_angle')?></th><th scope="col"><?=$t('contact_utc')?></th></tr></thead><tbody>
<?php foreach($lunar['events'] as $i=>$event): ?><tr><th scope="row"><?=$i+1?></th><td><?=$planet($event['body'])?></td>
<td><?=$h($event['aspect'])?>°</td><td><?=$bracket($event)?><?php if($event['boundary_overlap']): ?> · <?=$t('lunar_overlap')?><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table>
<?php else: ?><p><?=$t('lunar_empty')?></p><?php endif; ?></section>
