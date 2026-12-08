<h3><?=$t('month_title')?></h3><p><?=$t('month_help')?></p>
<form method="post" action="<?=$h($url)?>" class="core-field-form" autocomplete="off"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="render_month">
<label><?=$t('zone')?><input name="month_zone" value="<?=$h($monthZone)?>" placeholder="Asia/Kolkata" required></label>
<label><?=$t('month_json')?><textarea name="month_json" rows="10" required><?=$h($monthRaw)?></textarea></label>
<button><?=$t('render_month')?></button></form>
<?php if($month!==null): ?>
<p><?=$t('manual_provenance')?> · <?=$local($month['anchor_local'])?> · <?=$h($month['ayanamsa'])?></p><p><?=$t('month_limits')?></p>
<?php foreach(['amanta','purnimanta'] as $system): $r=$month[$system]; ?>
<h4><?=$t($system)?> · <?=$t('month_state_'.$r['state'])?></h4><p><?=$r['name']!==''?$h($r['name']):'—'?> · <?=$t($r['paksha']==='unknown'?'limb_uncertain':$r['paksha'])?></p>
<?php if($r['bounds']): $bounds=$r['bounds'][0]; ?>
<table><thead><tr><th><?=$t('quantity')?></th><th><?=$t('lower_bound')?></th><th><?=$t('upper_bound')?></th></tr></thead><tbody>
<?php foreach(['opening','closing'] as $key): $event=$bounds[$key]; ?><tr><th scope="row"><?=$t('month_'.$key)?></th><td><?=$local($event['from_local'])?></td><td><?=$local($event['to_local'])?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?>
<?php if($system==='amanta'&&$r['bounds']): ?><p><?=$t('ingress_count')?>: <?=$h($r['ingress_count'])?></p><?php endif; ?>
<?php endforeach; ?>
<details><summary><?=$t('receipt')?></summary><textarea rows="12" readonly aria-label="<?=$t('receipt')?>"><?=$h(json_encode($month,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?></textarea></details>
<?php endif; ?>
