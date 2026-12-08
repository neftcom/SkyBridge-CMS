<h3><?=$t('month_search')?></h3><p><?=$t('month_search_help')?></p>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="month_search">
<label><?=$t('month_anchor')?><input name="anchor_utc" placeholder="2026-06-01T12:00:00Z" required></label>
<label><?=$t('ayanamsa')?><select name="ayanamsa"><?php foreach(['lahiri','raman','krishnamurti'] as $v): ?><option value="<?=$h($v)?>"><?=$t('choice_'.$v)?></option><?php endforeach; ?></select></label>
<button><?=$t('month_search')?></button></form>
<?php if($months!==null): ?>
<p><?=$h($months['anchor_utc'])?> · <?=$h($months['ayanamsa'])?></p>
<table><thead><tr><th><?=$t('lunar_kind')?></th><th><?=$t('bracket_from')?></th><th><?=$t('bracket_to')?></th><th><?=$t('sign')?></th></tr></thead><tbody>
<?php foreach($months['phases'] as $r): ?><tr><th scope="row"><?=$t('phase_'.$r['kind'])?></th><td><?=$h($r['from_utc'])?></td><td><?=$h($r['to_utc'])?></td><td><?=$h($r['solar_sign_from'])?> / <?=$h($r['solar_sign_to'])?></td></tr><?php endforeach; ?>
</tbody></table>
<details><summary><?=$t('solar_ingresses')?></summary><table><thead><tr><th><?=$t('sign')?></th><th><?=$t('bracket_from')?></th><th><?=$t('bracket_to')?></th></tr></thead><tbody><?php foreach($months['solar_ingresses'] as $r): ?><tr><th scope="row"><?=$h($r['sign'])?></th><td><?=$h($r['from_utc'])?></td><td><?=$h($r['to_utc'])?></td></tr><?php endforeach; ?></tbody></table></details>
<details open><summary><?=$t('month_receipt')?></summary><textarea rows="12" readonly aria-label="<?=$t('month_receipt')?>"><?=$h(json_encode($months,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?></textarea></details>
<?php endif; ?>
