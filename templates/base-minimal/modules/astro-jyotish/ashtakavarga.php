<?php
// SPDX-License-Identifier: MIT
$worksheet=mod_astro_jyotish__ashtakavarga($chart);
$title=cms_mt('astro-jyotish','sarva_title');
$description=cms_mt('astro-jyotish','sarva_scale');
$ink=$palette['foreground'];
$objects=[cms_visualizer_chart_rect('paper',0,0,490,180,$palette['background'])];
foreach ([0,28,56] as $tick) {
    $y=145-2*$tick;
    $objects[]=cms_visualizer_chart_line('grid-'.$tick,25,$y,486,$y,cms_visualizer_chart_style('none',$ink,'0.8','0.35'));
    $objects[]=cms_visualizer_chart_text('label-'.$tick,22,$y+4,(string)$tick,$ink,'end');
}
foreach ($worksheet['signs'] as $index=>$zodiacSign) {
    $value=$worksheet['sarva'][$index];$x=44+38*$index;$height=2*$value;
    if ($height>0) $objects[]=cms_visualizer_chart_rect('sign-'.$zodiacSign,$x-10,145-$height,20,$height,
        cms_visualizer_astro_sign_ink($zodiacSign,$palette));
    $objects[]=cms_visualizer_chart_text('points-'.$zodiacSign,$x,139-$height,(string)$value,$ink);
    $objects[]=cms_visualizer_chart_text('zodiac-'.$zodiacSign,$x,168,cms_visualizer_astro_sign_glyph($zodiacSign),$ink,'middle','16');
}
$scene=['format'=>1,'title'=>$title,'description'=>$description,'width'=>490,'height'=>180,
    'layers'=>[['id'=>'sarva','visible'=>true,'objects'=>$objects]]]; ?>
<section data-jyotish-ashtakavarga><h3><?=cms_h($title)?></h3>
<figure><?=cms_visualizer_svg($scene)['svg']?><figcaption><?=cms_h($description)?></figcaption></figure>
<details><summary><?=$t('sarva_table')?></summary><table><thead><tr>
<th scope="col"><?=$t('body')?></th><?php foreach($worksheet['signs'] as $n): ?><th scope="col"><?=$sign($n)?></th><?php endforeach; ?>
<th scope="col"><?=$t('sarva_total')?></th></tr></thead><tbody>
<?php foreach($worksheet['rows'] as $row): ?><tr><th scope="row"><?=$planet($row['body'])?></th>
<?php foreach($row['points'] as $v): ?><td><?=cms_h($v)?></td><?php endforeach; ?><td><?=cms_h($row['total'])?></td></tr><?php endforeach; ?>
</tbody><tfoot><tr><th scope="row"><?=$t('sarva_total')?></th><?php foreach($worksheet['sarva'] as $v): ?><td><?=cms_h($v)?></td><?php endforeach; ?>
<td><?=cms_h($worksheet['total'])?></td></tr></tfoot></table></details></section>
