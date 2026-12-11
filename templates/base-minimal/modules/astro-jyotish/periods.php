<?php
// SPDX-License-Identifier: MIT
foreach(['vimshottari','yogini'] as $system):
$model=$f[$system];$periods=$model['periods'];$title=cms_mt('astro-jyotish',$system);
?>
<section data-jyotish-periods="<?=$system?>"><h3><?=cms_h($title)?></h3>
<?php if(!$periods): ?><p><?=$t('yogini_boundary_uncertain')?></p></section><?php continue;endif;
$first=strtotime($periods[0]['start_utc']);$last=strtotime(end($periods)['end_utc']);
$ink=$palette['foreground'];$objects=[cms_visualizer_chart_rect('paper',0,0,410,67,$palette['background'])];
$x=static fn(string $utc):float=>12+386*(strtotime($utc)-$first)/($last-$first);
$colors=[$palette['fire'],$palette['earth'],$palette['air'],$palette['water'],$palette['mc'],$palette['soft_aspect'],$palette['other_aspect']];
foreach($periods as $i=>$p) {
    $start=$x($p['start_utc']);$width=$x($p['end_utc'])-$start;
    $objects[]=cms_visualizer_chart_rect('period-'.$i,$start,12,$width,23,$colors[$i%count($colors)]);
    if($width>17) $objects[]=cms_visualizer_chart_text('index-'.$i,$start+$width/2,28,(string)($i+1),'#ffffff','middle','11');
}
$objects[]=cms_visualizer_chart_text('start',12,53,gmdate('Y-m-d',$first),$ink,'start','12');
$objects[]=cms_visualizer_chart_text('end',398,53,gmdate('Y-m-d',$last),$ink,'end','12');
$scene=['format'=>1,'title'=>$title,'description'=>'UTC','width'=>410,'height'=>67,
    'layers'=>[['id'=>'periods','visible'=>true,'objects'=>$objects]]]; ?>
<figure><?=cms_visualizer_svg($scene)['svg']?><figcaption><?=$t('birth_balance')?> · <?=cms_h($model['birth_balance_years'])?></figcaption></figure>
<details><summary><?=$t('period_table')?></summary><ol>
<?php foreach($periods as $p): ?><li><details><summary><?=$planet($p['ruler'])?><?php if(isset($p['yogini'])): ?> · <?=$t('yogini_'.$p['yogini'])?><?php endif; ?>
 · <?=cms_h($p['start_utc'].' – '.$p['end_utc'])?></summary>
<ul><?php foreach($p['subperiods'] as $sub): ?><li><?=$planet($sub['ruler'])?> · <?=cms_h($sub['start_utc'].' – '.$sub['end_utc'])?></li><?php endforeach; ?></ul>
</details></li><?php endforeach; ?></ol></details></section>
<?php endforeach; ?>
