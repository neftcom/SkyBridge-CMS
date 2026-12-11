<?php
$m=mod_astro_jyotish__submitted($block['data']);
$t=static fn(string $k): string=>cms_h(cms_mt('astro-jyotish',$k));
$planet=static fn(string $k): string=>cms_h(cms_mt('astro-jyotish','body_'.$k));
$module='astro-jyotish';
$historyFile=__DIR__.'/history.php';
require dirname(__DIR__,2).'/components/birth-chart-form.php';
$f=$m['figure'];if($f===null) return;
require_once dirname(__DIR__,4).'/system/core/visualizer/astrology-divisions.php';
$rawStyle=json_decode(file_get_contents(dirname(__DIR__,3).'/admin/assets/astrology/chart-style.json'),true,512,JSON_THROW_ON_ERROR);
$palette=cms_visualizer_astro_diagram_palette($rawStyle['diagram']+array_map(static fn(array $v):string=>$v['paper'],$rawStyle['elements']));
$chart=$f['chart'];$choices=array_column($chart['maps'][0]['signs'],'division');
$asSaved=$m['reference']!==null;$options=$asSaved?$_GET:$_POST;
$layout=($options['jy_layout']??'north')==='south'?'south':'north';
$var=filter_var($options['jy_varga']??9,FILTER_VALIDATE_INT);
if(!in_array($var,$choices,true)||$var===1) $var=9;
$sign=static fn(int $id):string=>cms_h(cms_visualizer_astro_sign_glyph($id).' '.$id);
?>
<p><?=$t('convention')?> · <time><?=cms_h($f['utc'])?></time> · <?=cms_h($f['provider'].' '.$f['version'])?></p>
<?php if($asSaved): ?><form method="get" class="settings-fields">
<?php foreach(['tab','module','section','natal_tab','natal_id','natal_other','natal_page'] as $k): if(!is_string($_GET[$k]??null))continue; ?>
<input type="hidden" name="<?=cms_h($k)?>" value="<?=cms_h($_GET[$k])?>"><?php endforeach; ?>
<?php endif; $binding=$asSaved?'':' form="birth-chart-'.cms_h($block['id']).'"'; ?>
<label><?=$t('layout')?> <select name="jy_layout"<?=$binding?>>
<?php foreach(['north','south'] as $v): ?><option value="<?=$v?>" <?=$v===$layout?'selected':''?>><?=$t($v)?></option><?php endforeach; ?></select></label>
<label><?=$t('division')?> <select name="jy_varga"<?=$binding?>>
<?php foreach($choices as $n): if($n===1)continue; ?><option value="<?=$n?>" <?=$n===$var?'selected':''?>>D<?=$n?></option><?php endforeach; ?></select></label>
<button type="submit"<?= $binding ?> <?=$asSaved?'':'name="natal_mode" value="chart"'?>><?=$t('show_maps')?></button><?php if($asSaved): ?></form><?php endif; ?>
<?php foreach([1,$var] as $n): $d=cms_visualizer_astro_varga($chart,$n);$title='D'.$n.' · '.cms_mt('astro-jyotish',$layout); ?>
<figure data-jyotish-map="<?=$n?>" data-layout="<?=$layout?>"><?=cms_visualizer_svg(cms_visualizer_astro_division_scene('D'.$n,$d,$layout,$title,$palette))['svg']?>
<figcaption><?=cms_h($title)?> · <?=$t('lagna')?> <?=$sign($d['asc_sign'])?></figcaption></figure>
<?php endforeach; ?>
<?php if($chart['rounded_boundary_disagreement']): ?><p role="status"><?=$t('boundary')?></p><?php endif; ?>
<table><thead><tr><th>№</th><th><?=$t('body')?></th><th>D1</th><th>D<?=$var?></th><th><?=$t('house')?></th></tr></thead><tbody>
<?php $maps=array_column($chart['maps'],'signs','body');foreach($chart['positions'] as $i=>$row): ?><tr>
<th scope="row"><?=$i+1?></th><td><?=$planet($row['body'])?></td><td><?=$sign($row['sign'])?></td>
<td><?=$sign(array_column($maps[$row['body']],'sign','division')[$var])?></td><td><?=$row['house']?></td></tr><?php endforeach; ?>
</tbody></table>
<?php require __DIR__.'/periods.php';require __DIR__.'/strength.php';require __DIR__.'/ashtakavarga.php'; ?>
<?php if($r=$m['reading']): ?><section data-jyotish-reading><h3><?=$t('rules')?></h3>
<p><?=$t('lagna_reading')?> · <?=$planet($r['lagna_lord'])?> · <?=$t('house')?> <?=$r['lagna_lord_house']?></p>
<p><?=$t('period_reading')?> · <?=$planet($r['birth_period_ruler'])?> · <?=$t('nakshatra')?> <?=$r['moon_nakshatra']?></p>
<p><?=$t('strength_reading')?> · <?=implode(', ',array_map($planet,$r['sthana_leaders']))?> · <?=cms_h($r['sthana_virupas'])?> <?=$t('virupas')?></p>
<p data-jyotish-sarva-reading><?=$t('sarva_high')?> · <?=implode(', ',array_map($sign,$r['sarva']['highest_signs']))?> (<?=cms_h($r['sarva']['highest_points'])?>)</p>
<p><?=$t('sarva_low')?> · <?=implode(', ',array_map($sign,$r['sarva']['lowest_signs']))?> (<?=cms_h($r['sarva']['lowest_points'])?>)</p>
</section><?php endif; if($m['explanation']!==null): ?><p class="cms-preserve"><?=cms_h($m['explanation'])?></p><?php endif; ?>
<?php require dirname(__DIR__,2).'/common/reading-report.php'; ?>
