<?php
// SPDX-License-Identifier: MIT
$account=isset($block['account_module']);
$base=$account?'/account.php?tab=module&module='.$module.'&':$m['path'].'?';
$url=static fn(string $tab,array $extra=[]): string=>cms_h(cms_ui_path($base.http_build_query([($account?'section':'natal_tab')=>$tab]+$extra)));
if($m['csrf']===null) {echo '<p>'.$t('chart_access').'</p>';return;}
?>
<?php if($m['private']&&!$account): ?>
<nav class="sps-tabs base-account-tabs" data-natal-tabs aria-label="<?=$t('title')?>">
<?php foreach(['chart','data','history','analysis'] as $tab): ?><a href="<?=$url($tab)?>" <?=$m['tab']===$tab?'aria-current="page"':''?>><?=$t('tab_'.$tab)?></a><?php endforeach; ?>
</nav><?php endif; ?>
<?php if($m['error']!==null): ?><p role="alert"><?=cms_h(cms_t($m['error']))?></p><?php endif; ?>
<?php if($m['saved']): ?><p role="status"><?=cms_h(cms_t('saved'))?></p><?php endif; ?>
<?php if(in_array($m['tab'],['chart','data'],true)):
$personal=$m['tab']==='data';$inputs=$personal?$m['personal']['inputs']:$m['inputs']; ?>
<form id="birth-chart-<?=cms_h($block['id'])?>" method="post" class="settings-fields" autocomplete="off" data-natal-form>
<input type="hidden" name="natal_block" value="<?=cms_h($block['id'])?>"><input type="hidden" name="csrf" value="<?=cms_h($m['csrf'])?>">
<?php if($personal): ?><input type="hidden" name="birth_revision" value="<?=cms_h($m['personal']['revision'])?>"><p><?=$t('private_help')?></p>
<?php elseif($m['private']): ?><button name="natal_mode" value="use" formnovalidate><?=$t('use')?></button><?php endif; ?>
<?php foreach(['birth_date'=>'date','birth_time'=>'time','place'=>'text','latitude'=>'number','longitude'=>'number','zone'=>'text','offset'=>'text'] as $key=>$type): ?>
<label><?=$t($key)?> <input type="<?=$type?>" name="<?=$key?>" value="<?=cms_h($inputs[$key])?>"
<?=$type==='time'?'step="1"':''?> <?=$key==='latitude'?'step="any" min="-90" max="90"':''?> <?=$key==='longitude'?'step="any" min="-180" max="180"':''?>
<?=$key==='zone'?'placeholder="Europe/Moscow"':''?> <?=$key==='offset'?'placeholder="+03:00"':''?>
<?=!$personal&&!in_array($key,['place','offset'],true)?'required':''?>></label>
<?php endforeach; ?>
<?php if($personal): ?><button name="natal_mode" value="store"><?=cms_h(cms_t('save'))?></button>
<?php else: ?><button name="natal_mode" value="chart"><?=$t('draw')?></button>
<?php if($m['private']): ?><button name="natal_mode" value="remember"><?=$t('remember')?></button><?php endif; ?>
<?php if($m['rules']): ?><button name="natal_mode" value="rules"><?=$t('rules')?></button><?php endif; ?>
<?php if($m['ai']): ?><button name="natal_mode" value="ai"><?=$t('ai')?></button>
<button name="natal_mode" value="extended"><?=cms_h(cms_t('reading_extended'))?></button><?php endif; endif; ?>
</form>
<?php endif; if($m['history']!==null) require $historyFile;
