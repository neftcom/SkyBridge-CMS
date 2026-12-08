<?php
$m=$block['data'];$form=$m['form'];$t=static fn(string $k)=>cms_h(cms_mt('astro-calculations',$k,$k));
$h='cms_h';
?>
<?php if(!$form['allowed']): ?>
<?php if($m['login']!==null): ?><p><a href="<?=$h($m['login'])?>"><?=cms_h(cms_t('signin_required'))?></a></p><?php else: ?><p><?=$t('workspace_denied')?></p><?php endif; ?>
<?php else: ?>
<?php if(($m['notice']??'')!==''): ?><p role="status"><?=$h($m['notice'])?></p><?php endif; ?>
<p><?=$t('account_privacy')?></p>
<div class="astro-workspace-grid">
<section class="astro-archive">
<h3><?=$t('archive_title')?> (<?=$h($m['archive']['total'])?>)</h3>
<?php if($m['selected']!==null): ?><p><?=$t('comparison_choose')?></p><?php endif; ?>
<?php if($m['archive']['items']): ?><ul class="astro-chart-list">
<?php foreach($m['archive']['items'] as $row): ?><li><a href="<?=$h($row['href'])?>" <?=$m['selected']!==null&&$m['selected']['id']===$row['id']?'aria-current="true"':''?>><?=$row['label']===''?$t('unnamed_chart'):$h($row['label'])?></a><small><?=$h(gmdate('Y-m-d H:i:s',(int)$row['created_at']))?> UTC</small><?php if($row['compare_links']): ?><small><?php foreach($row['compare_links'] as $mode=>$href): ?> <a href="<?=$h($href)?>"><?=$t('compare_'.$mode)?></a><?php endforeach; ?></small><?php endif; ?></li><?php endforeach; ?>
</ul><?php else: ?><p><?=$t('archive_empty')?></p><?php endif; ?>
</section>
<section class="astro-create">
<h3><?=$t('create_chart')?></h3>
<?php if(!$m['candidate_allowed']): ?><p><?=$t('candidate_disabled')?></p>
<?php elseif(!$m['candidate_present']): ?><p><?=$t('engine_missing')?></p>
<?php else: ?><p><?=$t('account_candidate_help')?></p>
<form action="/block-action.php" method="post" class="base-form" autocomplete="off">
<?php require dirname(__DIR__,2).'/blocks/action-fields.php'; ?>
<input type="hidden" name="act" value="astro_create">
<label><?=$t('profile')?><select name="profile"><?php foreach($m['profiles'] as $v): ?><option value="<?=$h($v)?>"><?=$t('choice_'.$v)?></option><?php endforeach; ?></select></label>
<label><?=$t('local_time')?><input name="local_time" type="datetime-local" step="1" required></label>
<label><?=$t('zone')?><input name="zone" value="UTC" placeholder="Europe/Amsterdam" required></label>
<label><?=$t('offset')?><input name="offset" placeholder="+02:00"></label>
<label><?=$t('latitude')?><input name="latitude" inputmode="decimal" placeholder="52.370216" required></label>
<label><?=$t('longitude')?><input name="longitude" inputmode="decimal" placeholder="4.895168" required></label>
<?php foreach(['ayanamsa'=>['profile','none','lahiri','raman','krishnamurti'],'houses'=>['profile','whole-sign','equal','regiomontanus','placidus'],'nodes'=>['profile','mean','true']] as $name=>$values): ?>
<label><?=$t($name)?><select name="<?=$h($name)?>"><?php foreach($values as $v): ?><option value="<?=$h($v)?>"><?=$t('choice_'.$v)?></option><?php endforeach; ?></select></label>
<?php endforeach; ?>
<label><?=$t('archive_label')?><input name="label" maxlength="256" placeholder="<?=$t('label_example')?>"></label>
<label class="cms-check"><input type="checkbox" name="confirm_candidate" value="1" required><?=$t('confirm_candidate')?></label>
<label class="cms-check"><input type="checkbox" name="confirm_save" value="1" required><?=$t('account_save_privacy')?></label>
<button type="submit"><?=$t('calculate_save')?></button>
</form><?php endif; ?>
</section></div>
<?php if($m['missing']): ?><p role="alert"><?=$t('archive_unavailable')?></p><?php endif; ?>
<?php if($m['selected']!==null): $row=$m['selected']; ?>
<section class="astro-selected">
<h3><?=$row['label']===''?$t('unnamed_chart'):$h($row['label'])?></h3>
<div class="astro-archive-actions">
<form method="post" action="/block-action.php" class="base-form">
<?php require dirname(__DIR__,2).'/blocks/action-fields.php'; ?>
<input type="hidden" name="act" value="astro_rename"><input type="hidden" name="chart" value="<?=$h($row['id'])?>"><input type="hidden" name="revision" value="<?=$h($row['revision'])?>">
<label><?=$t('archive_label')?><input name="label" value="<?=$h($row['label'])?>" maxlength="256"></label><button><?=$t('rename_chart')?></button>
</form>
<form method="post" action="/block-action.php" class="base-form">
<?php require dirname(__DIR__,2).'/blocks/action-fields.php'; ?>
<input type="hidden" name="act" value="astro_delete"><input type="hidden" name="chart" value="<?=$h($row['id'])?>"><input type="hidden" name="revision" value="<?=$h($row['revision'])?>">
<label class="cms-check"><input type="checkbox" name="confirm_delete" value="1" required><?=$t('delete_privacy')?></label><button><?=$t('delete_chart')?></button>
</form>
</div>
<details><summary><?=$t('copy_interpretation_facts')?></summary><p><?=$t('facts_privacy')?></p><textarea rows="8" readonly aria-label="<?=$t('copy_interpretation_facts')?>"><?=$h($m['interpretation_json'])?></textarea></details>
<?php if(!empty($m['ai_evidence_json'])): ?><details><summary><?=$t('ai_evidence_receipt')?></summary><p><?=$t('ai_evidence_help')?></p><textarea rows="4" readonly aria-label="<?=$t('ai_evidence_receipt')?>"><?=$h($m['ai_evidence_json'])?></textarea></details><?php endif; ?>
<?php if(!empty($m['ai_visual_evidence'])): ?>
<details><summary><?=$t('ai_visual_evidence')?></summary><p><?=$t('ai_visual_help')?></p>
<?php require_once DR.'/system/core/visualizer/table.php';
foreach($m['ai_visual_evidence'] as $kind=>$selection): ?>
<h4><?=$t('ai_visual_'.$kind)?></h4>
<p><?=$h(implode(' · ',array_values($selection['conventions'])))?></p>
<?=cms_visualizer_table(['dataset'=>$selection['dataset'],'title'=>cms_mt('astro-calculations','ai_visual_'.$kind),
    'missing_label'=>'—','row_header'=>$kind==='positions'?'body':null])['html']?>
<label><?=$t('ai_evidence_receipt')?><textarea rows="4" readonly><?=$h($selection['receipt'])?></textarea></label>
<?php endforeach; ?></details>
<?php endif; ?>
<details><summary><?=$t('copy_json')?></summary><p><?=$t('export_privacy')?></p><textarea rows="8" readonly aria-label="<?=$t('receipt')?>"><?=$h($m['json'])?></textarea></details>
</section>
<?php endif; endif; ?>
