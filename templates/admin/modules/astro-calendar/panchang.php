<h3><?=$t('panchang_title')?></h3><p><?=$t('panchang_help')?></p>
<form method="post" action="<?=$h($url)?>" class="core-field-form" autocomplete="off"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="render_panchang">
<label><?=$t('day_json')?><textarea name="day_json" rows="10" required><?=$h($dayRaw)?></textarea></label>
<button><?=$t('render_panchang')?></button></form>
<?php if($panchang!==null): ?>
<p><?=$t('manual_provenance')?> · <?=$h($panchang['date'])?> · <?=$h($panchang['zone'])?> · <?=$h($panchang['ayanamsa'])?> · <?=$t('sunrise_'.$panchang['sunrise_convention'])?></p>
<p><?=$t('solar_limits')?></p>
<?php foreach([$panchang['day'],$panchang['next_day']] as $d): ?>
<h4><?=$h($d['date'])?> · <?=$t('solar_'.$d['state'])?> · <?=$h($d['seconds'])?> s</h4>
<table><thead><tr><th><?=$t('quantity')?></th><th><?=$t('lower_bound')?></th><th><?=$t('upper_bound')?></th></tr></thead><tbody>
<?php foreach($d['events'] as $r): ?><tr><th scope="row"><?=$t($r['kind'])?></th><td><?=$local($r['from_local'])?></td><td><?=$local($r['to_local'])?></td></tr><?php endforeach; ?>
</tbody></table>
<?php endforeach; ?>
<?php if($panchang['traditional_day']): $d=$panchang['traditional_day'][0]; ?>
<h4><?=$t('traditional_day')?></h4><p><?=$local($d['start']['from_local'])?> — <?=$local($d['start']['to_local'])?> → <?=$local($d['end']['from_local'])?> — <?=$local($d['end']['to_local'])?></p>
<?php else: ?><p><?=$t('no_traditional_day')?></p><?php endif; ?>
<h4><?=$t('five_limbs')?></h4>
<?php if(!$panchang['limbs']): ?><p><?=$t('no_unique_sunrise')?></p><?php else: ?>
<table><thead><tr><th><?=$t('quantity')?></th><th><?=$t('name')?></th><th><?=$t('limb_status')?></th></tr></thead><tbody>
<tr><th scope="row"><?=$t('vara')?></th><td><?=$panchang['vara']?$h($panchang['vara'][0]['name']):'—'?></td><td><?=$t($panchang['vara']?'limb_known':'limb_uncertain')?></td></tr>
<?php foreach($panchang['limbs'] as $r): ?><tr><th scope="row"><?=$t(str_replace('-','_',$r['kind']))?></th><td><?=$name($r['from'])?><?php if($r['from']['index']!==$r['to']['index']): ?> / <?=$name($r['to'])?><?php endif; ?></td><td><?=$t($r['state']==='known'?'limb_known':'limb_uncertain')?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?>
<?php if($panchang['traditional_day']): ?>
<h4><?=$t('day_transitions')?></h4><table><thead><tr><th><?=$t('quantity')?></th><th><?=$t('name')?></th><th><?=$t('lower_bound')?></th><th><?=$t('upper_bound')?></th><th><?=$t('limb_status')?></th></tr></thead><tbody>
<?php foreach($panchang['transitions'] as $r): ?><tr><th scope="row"><?=$t(str_replace('-','_',$r['kind']))?></th><td><?=$name($r)?></td><td><?=$local($r['from_local'])?></td><td><?=$local($r['to_local'])?></td><td><?=$t($r['membership']==='inside'?'inside_day':'limb_uncertain')?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?>
<?php if($panchang['daylight_eighths']): ?>
<h4><?=$t('daylight_slots')?></h4><p><?=$t('slots_help')?></p>
<?php $renderSlot=static function(array $s)use($h,$local): void {echo '<tr><th scope="row">'.$h($s['number']).'</th><td>'.$local($s['start']['from_local']).' — '.$local($s['start']['to_local']).'</td><td>'.$local($s['end']['from_local']).' — '.$local($s['end']['to_local']).'</td></tr>';}; ?>
<?php if($panchang['rahu_kala']): ?><h5><?=$t('rahu_kala')?></h5><table><thead><tr><th><?=$t('index')?></th><th><?=$t('slot_start')?></th><th><?=$t('slot_end')?></th></tr></thead><tbody><?php $renderSlot($panchang['rahu_kala'][0]); ?></tbody></table><?php endif; ?>
<?php foreach(['daylight_eighths','daylight_fifteenths'] as $k): ?><details><summary><?=$t($k)?></summary><table><thead><tr><th><?=$t('index')?></th><th><?=$t('slot_start')?></th><th><?=$t('slot_end')?></th></tr></thead><tbody><?php foreach($panchang[$k] as $s) $renderSlot($s); ?></tbody></table></details><?php endforeach; ?>
<?php else: ?><p><?=$t('no_daylight_slots')?></p><?php endif; ?>
<details><summary><?=$t('receipt')?></summary><textarea rows="12" readonly aria-label="<?=$t('receipt')?>"><?=$h(json_encode($panchang,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?></textarea></details>
<?php endif; ?>
