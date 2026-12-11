<?php
$m=mod_astro_horary__submitted($block['data']);
$t=static fn(string $k): string=>cms_h(cms_mt('astro-horary',$k));
$planet=static fn(string $k): string=>cms_h(cms_t('visualizer_sky_'.$k));
$h='cms_h';
if($m['csrf']===null) {echo '<p>'.$t('chart_access').'</p>';return;}
?>
<form method="post" autocomplete="off" class="settings-fields" data-horary-form>
<input type="hidden" name="horary_block" value="<?=$h($block['id'])?>">
<input type="hidden" name="csrf" value="<?=$h($m['csrf'])?>">
<label><?=$t('moment')?> <input type="datetime-local" step="1" name="local_time" required value="<?=$h($m['inputs']['local_time'])?>"></label>
<label><?=$t('zone')?> <input name="zone" required value="<?=$h($m['inputs']['zone'])?>"></label>
<label><?=$t('offset')?> <input name="offset" placeholder="+03:00" value="<?=$h($m['inputs']['offset'])?>"></label>
<?php foreach(['latitude'=>90,'longitude'=>180] as $key=>$bound): ?>
<label><?=$h(cms_t('visualizer_sky_'.$key))?> <input type="number" step="any" min="<?=-$bound?>" max="<?=$bound?>" name="<?=$key?>" required value="<?=$h($m['inputs'][$key])?>"></label>
<?php endforeach; ?>
<button name="horary_mode" value="chart"><?=$t('draw')?></button>
<?php if($m['topics']): ?>
<label><?=$t('topic')?> <select name="horary_topic"><?php foreach($m['topics'] as $topic): ?>
<option value="<?=$h($topic)?>" <?=$m['topic']===$topic?'selected':''?>><?=$t('topic_'.$topic)?></option>
<?php endforeach; ?></select></label>
<label><?=$t('interval')?> <select name="horary_days"><?php foreach([1,7,30] as $days): ?>
<option value="<?=$days?>" <?=$m['days']===$days?'selected':''?>><?=$days?></option>
<?php endforeach; ?></select></label>
<button name="horary_mode" value="rules"><?=$t('rules')?></button>
<?php if($m['ai']): ?><button name="horary_mode" value="ai"><?=$t('ai')?></button><?php endif; ?>
<?php endif; ?>
</form>
<?php if($m['error']!==null): ?><p role="status"><?=$h(cms_t($m['error']))?></p><?php endif;
$f=$m['figure'];if($f===null) return;
require_once dirname(__DIR__,4).'/system/core/visualizer/astrology-wheel.php';
$style=json_decode(file_get_contents(dirname(__DIR__,3).'/admin/assets/astrology/chart-style.json'),true,512,JSON_THROW_ON_ERROR);
$palette=$style['diagram']+array_map(static fn(array $v): string=>$v['paper'],$style['elements']);
$wheel=cms_visualizer_astro_wheel($f['chart'],$f['frame']);
$scene=cms_visualizer_astro_wheel_scene($f['chart'],$f['aspects'],cms_mt('astro-horary','title'),$palette,$wheel);
$wheelSvg=function_exists('cms_visualizer_astro_wheel_inspect_svg')
    ?cms_visualizer_astro_wheel_inspect_svg($scene,$f['chart'],$f['aspects'],$palette)
    :cms_visualizer_svg($scene);
?>
<div data-astro-wheel><figure data-horary-chart><?=$wheelSvg['svg']?>
<figcaption><?=$t('convention')?> · <?=$h($f['instant']['utc'])?> · <?=$h($f['provider'])?> <?=$h($f['version'])?></figcaption></figure>
<?php
$wheelPositions=$f['chart']['positions'];$wheelPairs=$f['aspects'];$wheelBody=$planet;
$wheelRulers=$m['judgment']?[$m['judgment']['querent'],$m['judgment']['subject']]:null;
$wheelHasSeparateTable=false;
$component='components/astrology-aspect-picker.php';
$picker=(isset($block['theme_root'])?cms_theme_file($block['theme_root'],$component):null)??dirname(__DIR__,4).'/templates/base-minimal/'.$component;
if(is_file($picker)) require $picker;
?></div>
<ol><?php foreach($f['chart']['positions'] as $p): ?><li><?=$planet($p['body'])?> · <?=$h($p['longitude'])?>° · <?=$t('house')?> <?=$h($p['house'])?></li><?php endforeach; ?></ol>
<?php if($r=$m['judgment']): ?>
<section data-horary-rules><h3><?=$t('topic_'.$r['topic'])?></h3>
<p><?=$t('querent')?> · <?=$planet($r['querent'])?><br><?=$t('subject')?> · <?=$planet($r['subject'])?> (<?=$t('house')?> <?=$h($r['house'])?>)</p>
<p><?=$t('phase_'.$r['phase'])?><?php if($r['aspect']!==null): ?> · <?=$h($r['aspect'])?>° (<?=$t('orb')?> <?=$h($r['orb'])?>°)<?php endif; ?></p>
<?php if($r['mutual_domicile']): ?><p><?=$t('reception')?></p><?php endif; ?>
<?php if($m['timing_error']): ?><p role="status"><?=$t('timing_unavailable')?></p><?php endif; ?>
<?php if(($timing=$m['timing'])!==null&&!$timing['shared']): ?>
<section data-horary-timing><h4><?=$t('contacts')?></h4>
<p><?=$h(gmdate('Y-m-d H:i:s',$timing['start']))?> — <?=$h(gmdate('Y-m-d H:i:s',$timing['end']))?> UTC</p>
<?php if(!$timing['events']): ?><p><?=$t('no_contacts')?></p><?php else: ?>
<table><thead><tr><th scope="col"><?=$t('contact_angle')?></th><th scope="col"><?=$t('contact_utc')?></th></tr></thead>
<tbody><?php foreach($timing['events'] as $event): ?><tr><td><?=$h($event['aspect'])?>°</td>
<td><time><?=$h($event['from_utc'])?></time><?php if($event['to_utc']!==$event['from_utc']): ?> – <time><?=$h($event['to_utc'])?></time><?php endif; ?></td></tr><?php endforeach; ?></tbody></table>
<?php endif; ?></section>
<?php endif; if($m['lunar_error']): ?><p role="status"><?=$t('lunar_unavailable')?></p><?php endif;
if(($lunar=$m['lunar'])!==null) require __DIR__.'/lunar.php'; ?>
<?php if($lunar!==null||($timing!==null&&!$timing['shared'])): ?><p><?=$t('sample_limit')?></p><?php endif; ?></section>
<?php endif; if($m['explanation']!==null): ?><p class="cms-preserve" data-horary-ai><?=$h($m['explanation'])?></p><?php endif; ?>
