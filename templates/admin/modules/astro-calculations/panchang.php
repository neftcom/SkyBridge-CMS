<h3><?=$t('panchang_search')?></h3><p><?=$t('panchang_search_help')?></p>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="panchang_search">
<label><?=$t('civil_date')?><input name="date" type="date" required></label>
<label><?=$t('zone')?><input name="zone" placeholder="Asia/Kolkata" required></label>
<label><?=$t('latitude')?><input name="latitude" inputmode="decimal" placeholder="28.6139" required></label>
<label><?=$t('longitude')?><input name="longitude" inputmode="decimal" placeholder="77.2090" required></label>
<label><?=$t('ayanamsa')?><select name="ayanamsa"><?php foreach(['lahiri','raman','krishnamurti'] as $v): ?><option value="<?=$h($v)?>"><?=$t('choice_'.$v)?></option><?php endforeach; ?></select></label>
<label><?=$t('sunrise_convention')?><select name="sunrise_convention"><?php foreach(['standard-upper-limb','geometric-centre'] as $v): ?><option value="<?=$h($v)?>"><?=$t('sunrise_'.$v)?></option><?php endforeach; ?></select></label>
<button><?=$t('panchang_search')?></button></form>
<?php if($panchang!==null): ?>
<p><?=$h($panchang['date'])?> · <?=$h($panchang['zone'])?> · <?=$t('sunrise_'.$panchang['sunrise_convention'])?></p>
<?php foreach([$panchang['day'],$panchang['next_day']] as $d): ?>
<h4><?=$h($d['date'])?> · <?=$t('solar_'.$d['state'])?></h4>
<p><?=$h($d['start_utc'])?> — <?=$h($d['end_utc'])?> (<?=$h($d['seconds'])?> s)</p>
<table><thead><tr><th><?=$t('lunar_kind')?></th><th><?=$t('bracket_from')?></th><th><?=$t('bracket_to')?></th></tr></thead><tbody>
<?php foreach($d['events'] as $r): ?><tr><th scope="row"><?=$t($r['kind'])?></th><td><?=$h($r['from_utc'])?></td><td><?=$h($r['to_utc'])?></td></tr><?php endforeach; ?></tbody></table>
<?php endforeach; ?>
<details open><summary><?=$t('panchang_receipt')?></summary><textarea rows="12" readonly aria-label="<?=$t('panchang_receipt')?>"><?=$h(json_encode($panchang,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?></textarea></details>
<?php endif; ?>
