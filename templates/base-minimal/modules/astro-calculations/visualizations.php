<?php
if (isset($block)&&($block['view']??null)==='ext-astro-calculations') {
    $m=$block['data'];if(empty($m['form']['allowed'])||$m['selected']===null||$m['facts']===null) return;
    $chart=$m['selected']['chart'];$facts=$m['facts'];
    $t=static fn(string $k)=>cms_h(cms_mt('astro-calculations',$k,$k));
}
$h='cms_h';
$traditional=$facts['traditional'];$isHorary=$traditional['horary']!==null;
// Template supplies the visual palette and localized captions only.
$chartStyle=json_decode(file_get_contents(dirname(__DIR__,3).'/admin/assets/astrology/chart-style.json'),true,512,JSON_THROW_ON_ERROR);
$diagramPalette=$chartStyle['diagram'];
foreach(['fire','earth','air','water'] as $element) $diagramPalette[$element]=$chartStyle['elements'][$element]['paper'];
$diagramTitle=static fn(string $key):string=>cms_mt('astro-calculations',$key,$key);
?>
<div class="astro-result">

<h3 data-astro-stage="context"><?=$t('result')?></h3>
<p><?=$t('local_time')?>: <?=$h($chart['input']['local_time'])?> · <?=$h($chart['input']['zone'])?></p>
<p><?=$t('latitude')?>: <?=$h($chart['input']['latitude'])?> · <?=$t('longitude')?>: <?=$h($chart['input']['longitude'])?> · <?=$t('nodes')?>: <?=$t('choice_'.$chart['profile']['nodes'])?></p>
<p><?=$h($chart['input']['utc'])?> · <?=$h($chart['input']['offset'])?> · <?=$h($chart['profile']['id'])?> · <?=$h($chart['profile']['houses'])?> · <?=$h($chart['profile']['ayanamsa'])?></p>
<p><?=$t('ascendant')?>: <?=$h($chart['ascendant'])?>° · <?=$t('midheaven')?>: <?=$h($chart['midheaven'])?>°</p>
<table><thead><tr><?php foreach(['body','longitude','latitude','speed','sign','house','navamsa','nakshatra','pada'] as $key): ?><th scope="col"><?=$t($key)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($chart['positions'] as $r): ?><tr><th scope="row"><?=$t('body_'.$r['body'])?><?php if($r['role']==='supplemental'): ?> <small><?=$t('supplemental')?></small><?php endif; ?></th>
<?php foreach(['longitude','latitude','speed','sign','house','navamsa','nakshatra','pada'] as $k): ?><td><?=$h($r[$k]??'—')?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table>
<?php $wheel=mod_astro_calculations__wheel($chart); ?>
<h3><?=$t('houses')?></h3><table><thead><tr><?php foreach(['house','longitude','house_width','house_kind'] as $key): ?><th scope="col"><?=$t($key)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($wheel['cusps'] as $row): ?><tr><th scope="row"><?=$h($row['house'])?></th><td><?=$h($row['longitude'])?>°</td><td><?=$h(number_format((float)$row['width'],3,'.',''))?>°</td><td><?=$t('house_kind_'.$row['kind'])?></td></tr><?php endforeach; ?></tbody></table>
<?php if($chart['lunar']['tithi']!==null): ?><p><?=$t('tithi')?>: <?=$h($chart['lunar']['tithi'])?> · <?=$t('karana_half')?>: <?=$h($chart['lunar']['karana_half'])?> · <?=$t('yoga')?>: <?=$h($chart['lunar']['yoga'])?></p><?php endif; ?>
<ul><?php foreach($chart['warnings'] as $warning): ?><li><?=$t($warning)?></li><?php endforeach; ?></ul>
<p><?=$h($chart['engine']['provider'])?> <?=$h($chart['engine']['version'])?> · TT <?=$h($chart['engine']['jd_tt'])?> · UT1 <?=$h($chart['engine']['jd_ut1'])?></p>

<h3 data-astro-stage="chart"><?=$t('wheel')?></h3>
<?php
$wheelScene=mod_astro_calculations__wheel_scene($chart,$facts,$diagramTitle('wheel'),$diagramPalette,$wheel);
$wheelSvg=function_exists('cms_visualizer_astro_wheel_inspect_svg')
    ?cms_visualizer_astro_wheel_inspect_svg($wheelScene,$chart,$facts['aspects'],$diagramPalette)
    :cms_visualizer_svg($wheelScene);
?>
<div data-astro-wheel><?=$wheelSvg['svg']?>
<?php
$wheelPositions=$chart['positions'];$wheelPairs=$facts['aspects'];$wheelBody=static fn(string $id): string=>$t('body_'.$id);$wheelRulers=null;
$wheelHasSeparateTable=true;
$component='components/astrology-aspect-picker.php';
$picker=(isset($block['theme_root'])?cms_theme_file($block['theme_root'],$component):null)??dirname(__DIR__,4).'/templates/base-minimal/'.$component;
if(is_file($picker)) require $picker;
?></div>
<p><?=$t('wheel_help')?></p>
<ol><?php foreach($chart['positions'] as $r): ?><li><?=$t('body_'.$r['body'])?> · <?=cms_h($r['longitude'])?>°</li><?php endforeach; ?></ol>
<?php if($chart['profile']['zodiac']==='sidereal'): ?>
<p><?=$t('sign_maps_help')?></p>
<?php foreach($facts['divisions'] as $divisionName=>$division): if($division===null) continue; ?>
<h3><?=cms_h($divisionName)?> · <?=$t('north_chart')?></h3>
<?php $divisionScene=mod_astro_calculations__division_scene($divisionName,$division,'north',
    $divisionName.' · '.$diagramTitle('north_chart'),$diagramPalette); ?>
<?=cms_visualizer_svg($divisionScene)['svg']?>
<h3><?=cms_h($divisionName)?> · <?=$t('south_chart')?></h3>
<?php $divisionScene=mod_astro_calculations__division_scene($divisionName,$division,'south',
    $divisionName.' · '.$diagramTitle('south_chart'),$diagramPalette); ?>
<?=cms_visualizer_svg($divisionScene)['svg']?>
<details><summary><?=$t('sign_groups')?></summary><table><thead><tr><th><?=$t('sign')?></th><th><?=$t('body')?></th></tr></thead><tbody>
<?php foreach($division['groups'] as $sign=>$bodies): ?><tr><th scope="row"><?=cms_h((string)$sign)?></th><td><?php foreach($bodies as $i=>$body): ?><?=$i?', ':''?><?=$t('body_'.$body['body'])?><?php endforeach; ?></td></tr><?php endforeach; ?>
</tbody></table></details>
<?php endforeach; endif; ?>
<?php if($traditional['horary']!==null): $hr=$traditional['horary']; ?>
<h3 data-astro-stage="asc-moon"><?=$t('horary_geometry')?></h3><p><?=$t('horary_geometry_help')?></p>
<p><?=$t('ascendant')?>: <?=cms_h($hr['asc_sign'])?> · <?=cms_h($hr['asc_degree'])?>° · <?=$t('body_'.$hr['asc_ruler'])?>; <?=$t('body_moon')?>: <?=$t('sign')?> <?=cms_h($hr['moon_sign'])?>, <?=$t('house')?> <?=cms_h($hr['moon_house'])?>; <?=$t('elongation')?> <?=cms_h($hr['moon_sun_elongation'])?>°</p>
<table><thead><tr><th><?=$t('body')?></th><th><?=$t('solar_proximity')?></th></tr></thead><tbody><?php foreach($hr['solar_proximity'] as $r): ?><tr><th scope="row"><?=$t('body_'.$r['body'])?></th><td><?=cms_h($r['separation'])?>°</td></tr><?php endforeach; ?></tbody></table>
<?php endif; ?>
<h3><?=$t('traditional_title')?></h3><p><?=$t('traditional_help')?></p>
<?php if($traditional['vargas']!==null): $vargas=$traditional['vargas']; ?>
<details><summary><?=$t('vargas_title')?> (<?=count($vargas['divisions'])?>)</summary>
<p><?=$t('vargas_help')?></p>
<?php if($vargas['rounded_boundary_disagreement']): ?><p role="status"><?=$t('varga_boundary')?></p><?php endif; ?>
<table><thead><tr><th scope="col"><?=$t('body')?></th><?php foreach($vargas['divisions'] as $n): ?><th scope="col">D<?=cms_h($n)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($vargas['rows'] as $r): ?><tr><th scope="row"><?=$r['body']==='ascendant'?$t('ascendant'):$t('body_'.$r['body'])?></th><?php foreach($r['signs'] as $s): ?><td><?=cms_h($s['sign'])?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></details><?php endif; ?>
<details data-astro-stage="house-rulers" <?=$isHorary?'open':''?>><summary><?=$t('house_rulers')?></summary><table><thead><tr><?php foreach(['house','sign','ruler','ruler_house','ruler_sign'] as $key): ?><th scope="col"><?=$t($key)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($traditional['house_rulers'] as $r): ?><tr><th scope="row"><?=cms_h($r['house'])?></th><td><?=cms_h($r['cusp_sign'])?></td><td><?=$t('body_'.$r['ruler'])?></td><td><?=cms_h($r['ruler_house'])?></td><td><?=cms_h($r['ruler_sign'])?></td></tr><?php endforeach; ?></tbody></table></details>
<details data-astro-stage="dignities" open><summary><?=$t('dignities_title')?></summary><table><thead><tr><?php foreach(['body','sign','dispositor','dignity_domicile','dignity_exaltation','dignity_fall','dignity_detriment'] as $key): ?><th scope="col"><?=$t($key)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($traditional['positions'] as $r): ?><tr><th scope="row"><?=$t('body_'.$r['body'])?></th><td><?=cms_h($r['sign'])?></td><td><?=$t('body_'.$r['dispositor'])?></td>
<?php foreach(['domicile','exaltation','fall','detriment'] as $key): $v=$r['conditions'][$key]??null; ?><td><?=$v===null?'—':$t($v?'fact_yes':'fact_no')?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></details>
<?php if($isHorary&&$chart['profile']['zodiac']==='sidereal'): require __DIR__.'/strength-yogas.php'; endif; ?>
<h3 data-astro-stage="aspects"><?=$t('aspects')?></h3><p><?=$t('aspect_help')?></p>
<?php
$groups=[$facts['aspects']];
if($isHorary) {
    $classical=array_column(array_filter($traditional['positions'],static fn($r)=>$r['conditions']!==null),'body');
    $primary=static fn($a)=>in_array($a['a'],$classical,true)&&in_array($a['b'],$classical,true);
    $groups=[array_values(array_filter($facts['aspects'],$primary)),array_values(array_filter($facts['aspects'],static fn($a)=>!$primary($a)))];
}
foreach($groups as $i=>$aspectRows): if($i): ?><details data-astro-stage="supplemental-aspects"><summary><?=$t('supplemental')?></summary><?php endif; ?>
<?php if(!$aspectRows): ?><p><?=$t('no_aspects')?></p><?php else: ?><table><thead><tr><?php foreach(['body','body','aspect_angle','separation','orb','phase'] as $key): ?><th scope="col"><?=$t($key)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($aspectRows as $a): ?><tr><td><?=$t('body_'.$a['a'])?></td><td><?=$t('body_'.$a['b'])?></td><td><?=cms_h($a['aspect'])?>°</td><td><?=cms_h($a['separation'])?>°</td><td><?=cms_h($a['orb'])?>°</td><td><?=$t('phase_'.$a['phase'])?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?>
<?php if($i): ?></details><?php endif; endforeach; ?>
<?php if($chart['profile']['zodiac']==='tropical'): ?><h4 data-astro-stage="receptions"><?=$t('mutual_domicile')?></h4>
<?php if(!$traditional['mutual_domicile']): ?><p><?=$t('none_found')?></p><?php else: ?><ul><?php foreach($traditional['mutual_domicile'] as $r): ?><li><?=$t('body_'.$r['a'])?> ↔ <?=$t('body_'.$r['b'])?></li><?php endforeach; ?></ul><?php endif; endif; ?>
<?php if($facts['vimshottari']!==null): $dasha=$facts['vimshottari']; ?>
<h3><?=$t('vimshottari')?></h3><p><?=$t('dasha_help')?> · <?=$t('birth_balance')?>: <?=cms_h($dasha['birth_balance_years'])?></p>
<?php foreach($dasha['periods'] as $period): ?><details><summary><?=$t('body_'.$period['ruler'])?> · <?=cms_h($period['start_utc'])?> — <?=cms_h($period['end_utc'])?></summary>
<table><thead><tr><th><?=$t('ruler')?></th><th><?=$t('start_utc')?></th><th><?=$t('end_utc')?></th></tr></thead><tbody>
<?php foreach($period['subperiods'] as $sub): ?><tr><td><?=$t('body_'.$sub['ruler'])?></td><td><?=cms_h($sub['start_utc'])?></td><td><?=cms_h($sub['end_utc'])?></td></tr><?php endforeach; ?>
</tbody></table></details><?php endforeach; endif; ?>

<?php if(!$isHorary||$chart['profile']['zodiac']!=='sidereal') require __DIR__.'/strength-yogas.php'; ?>
</div>
