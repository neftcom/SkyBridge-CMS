<?php
$m=mod_astro_natal__submitted($block['data']);
$t=static fn(string $k): string=>cms_h(cms_mt('astro-natal',$k));
$planet=static fn(string $k): string=>cms_h(cms_t('visualizer_sky_'.$k));
$module='astro-natal';
$historyFile=__DIR__.'/history.php';
require dirname(__DIR__,2).'/components/birth-chart-form.php';
$f=$m['figure'];if($f===null) return;
require_once dirname(__DIR__,4).'/system/core/visualizer/astrology-wheel.php';
$style=json_decode(file_get_contents(dirname(__DIR__,3).'/admin/assets/astrology/chart-style.json'),true,512,JSON_THROW_ON_ERROR);
$palette=$style['diagram']+array_map(static fn(array $v): string=>$v['paper'],$style['elements']);
$wheelPositions=$f['chart']['positions'];$wheelPairs=array_merge($f['aspects'],$f['natal']['minor_aspects']);
$wheel=cms_visualizer_astro_wheel($f['chart'],$f['frame']);
$scene=cms_visualizer_astro_wheel_scene($f['chart'],$wheelPairs,cms_mt('astro-natal','title'),$palette,$wheel);
?>
<div data-astro-wheel><figure data-natal-chart><?=cms_visualizer_astro_wheel_inspect_svg($scene,$f['chart'],$wheelPairs,$palette)['svg']?>
<figcaption><?=$t('convention')?> · <?=cms_h($f['utc'])?> · <?=cms_h($f['provider'].' '.$f['version'])?></figcaption></figure>
<?php $wheelBody=$planet;$wheelRulers=null;$wheelHasSeparateTable=false;
$component='components/astrology-aspect-picker.php';
require (isset($block['theme_root'])?cms_theme_file($block['theme_root'],$component):null)??dirname(__DIR__,4).'/templates/base-minimal/'.$component;
require __DIR__.'/matrix.php';
require __DIR__.'/house-groups.php'; ?>
<?php if($r=$m['reading']): ?><section data-natal-rules><h3><?=$t('rules')?></h3>
<?php foreach(['elements'=>'element_count','modalities'=>'modality_count'] as $group=>$count): foreach($r[$group] as $key): ?>
<p><?=$t('rule_'.$key)?> (<?=cms_h($r[$count].'/'.$r['body_count'])?>)</p>
<?php endforeach; endforeach; ?>
<?php foreach([['upper','lower'],['east','west']] as [$first,$second]):
    $a=$r['hemisphere_counts'][$first];$b=$r['hemisphere_counts'][$second]; ?>
<p data-natal-hemisphere-rule><?=$a===$b?$t('hemisphere_even').' · '.$t('hemisphere_'.$first).' / '.$t('hemisphere_'.$second):$t('hemisphere_rule').' · '.$t('hemisphere_'.($a>$b?$first:$second))?>
(<?=max($a,$b)?> : <?=min($a,$b)?>)</p>
<?php endforeach; ?>
<?php foreach($r['house_types'] as $kind): ?><p data-natal-house-rule="<?=$kind?>">
<?=$t('rule_'.$kind)?> (<?=cms_h($r['house_counts'][$kind].'/'.$r['body_count'])?>)
<button type="button" hidden aria-label="<?=$t('show_group')?> · <?=$t('type_'.$kind)?>" data-wheel-group-link="house-<?=$kind?>"><?=$t('show_group')?></button></p>
<?php endforeach; ?>
<?php foreach($r['patterns'] as $i=>$pattern): ?><p data-natal-pattern-rule="pattern-<?=$i?>">
<strong><?=$t('pattern_'.$pattern['id'])?></strong> · <?=implode(', ',array_map($planet,$pattern['bodies']))?>.
<?=$t('rule_'.$pattern['id'])?>
<?php if($pattern['focal']!==null): ?><?=$t('focal_body')?> · <?=$planet($pattern['focal'])?>.<?php endif; ?>
<button type="button" hidden data-wheel-config-link="pattern-<?=$i?>"><?=$t('show_group')?></button></p>
<?php endforeach; ?></section><?php endif; ?></div>
<?php if($m['explanation']!==null): ?><p class="cms-preserve" data-natal-ai><?=cms_h($m['explanation'])?></p><?php endif; ?>
<?php require dirname(__DIR__,2).'/common/reading-report.php'; ?>
