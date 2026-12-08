<?php
$utcFields=static function()use($t): void { ?>
<label><?=$t('event_start')?><input name="start_utc" placeholder="2026-01-01T00:00:00Z" required></label>
<label><?=$t('event_end')?><input name="end_utc" placeholder="2026-01-02T00:00:00Z" required></label>
<?php };
?>
<h3><?=$t('event_search')?></h3><p><?=$t('event_search_help')?></p>
<?php if($selected!==null&&$selected['chart']['profile']['id']==='jyotish-natal'): ?>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="transit_search"><input type="hidden" name="chart" value="<?=$h($selected['id'])?>"><input type="hidden" name="revision" value="<?=$h($selected['revision'])?>">
<?php $utcFields(); foreach(['body'=>'transit_body','natal_body'=>'reference_body'] as $key=>$label): ?>
<label><?=$t($label)?><select name="<?=$h($key)?>"><?php foreach(array_slice(mod_astro_calculations__bodies(),0,10) as $v): ?><option value="<?=$h($v)?>"><?=$t('body_'.$v)?></option><?php endforeach; ?></select></label>
<?php endforeach; ?><label><?=$t('aspect_angle')?><select name="aspect"><?php foreach([0,60,90,120,180] as $n): ?><option value="<?=$n?>"><?=$n?>°</option><?php endforeach; ?></select></label>
<button><?=$t('search_transits')?></button></form>
<?php else: ?><p><?=$t('select_natal')?></p><?php endif; ?>
<?php if($events!==null): ?>
<h4><?=$t('search_transits')?></h4><p><?=$t('transit_body')?> <?=$t('body_'.$events['body'])?> · <?=$t('reference_body')?> <?=$t('body_'.$events['natal_body'])?> · <?=$h($events['aspect'])?>°</p>
<p><?=$h($events['start_utc'])?> — <?=$h($events['end_utc'])?></p>
<?php if(!$events['scan']['events']): ?><p><?=$t('no_crossings')?></p><?php else: ?><table><thead><tr><th><?=$t('aspect_angle')?></th><th><?=$t('bracket_from')?></th><th><?=$t('bracket_to')?></th><th><?=$t('direction')?></th></tr></thead><tbody>
<?php foreach($events['scan']['events'] as $r): ?><tr><td><?=$h($r['angle'])?>°</td><td><?=$h($r['from_utc'])?></td><td><?=$h($r['to_utc'])?></td><td><?=$t('direction_'.$r['direction'])?></td></tr><?php endforeach; ?></tbody></table><?php endif; endif; ?>
<h3><?=$t('lunar_search')?></h3><p><?=$t('lunar_search_help')?></p>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="lunar_search"><?php $utcFields(); ?>
<label><?=$t('ayanamsa')?><select name="ayanamsa"><?php foreach(['lahiri','raman','krishnamurti'] as $v): ?><option value="<?=$h($v)?>"><?=$t('choice_'.$v)?></option><?php endforeach; ?></select></label><button><?=$t('lunar_search')?></button></form>
<?php if($lunar!==null): ?><p><?=$h($lunar['start_utc'])?> — <?=$h($lunar['end_utc'])?> · <?=$h($lunar['ayanamsa'])?></p>
<table><thead><tr><th><?=$t('lunar_kind')?></th><th><?=$t('lunar_index')?></th><th><?=$t('bracket_from')?></th><th><?=$t('bracket_to')?></th></tr></thead><tbody>
<?php foreach($lunar['events'] as $r): ?><tr><th scope="row"><?=$t(str_replace('-','_',$r['kind']))?></th><td><?=$h($r['index'])?></td><td><?=$h($r['from_utc'])?></td><td><?=$h($r['to_utc'])?></td></tr><?php endforeach; ?></tbody></table>
<details><summary><?=$t('receipt')?></summary><textarea rows="12" readonly aria-label="<?=$t('receipt')?>"><?=$h(json_encode($lunar,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?></textarea></details><?php endif; ?>
