<?php
$m=mod_astro_natal__submitted($block['data']);
$t=static fn(string $k): string=>cms_h(cms_mt('astro-natal',$k));
$planet=static fn(string $k): string=>cms_h(cms_t('visualizer_sky_'.$k));
$account=isset($block['account_module']);
$base=$account?'/account.php?tab=module&module=astro-natal&':$m['path'].'?';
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
<form method="post" class="settings-fields" autocomplete="off" data-natal-form>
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
<?php if($m['ai']): ?><button name="natal_mode" value="ai"><?=$t('ai')?></button><?php endif; endif; ?>
</form>
<?php endif; if($m['history']!==null) require __DIR__.'/history.php';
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
require __DIR__.'/matrix.php'; ?></div>
<ol><?php foreach($wheelPositions as $p): ?><li><?=$planet($p['body'])?> · <?=cms_h(cms_visualizer_astro_sign_glyph($p['sign']))?> · <?=cms_h($p['longitude'])?>° · <?=$t('house')?> <?=cms_h($p['house'])?></li><?php endforeach; ?></ol>
<?php if($r=$m['reading']): ?><section data-natal-rules><h3><?=$t('rules')?></h3>
<?php foreach(['elements'=>'element_count','modalities'=>'modality_count'] as $group=>$count): foreach($r[$group] as $key): ?>
<p><?=$t('rule_'.$key)?> (<?=cms_h($r[$count].'/'.$r['body_count'])?>)</p>
<?php endforeach; endforeach; ?></section><?php endif; ?>
<?php if($m['explanation']!==null): ?><p class="cms-preserve" data-natal-ai><?=cms_h($m['explanation'])?></p><?php endif; ?>
