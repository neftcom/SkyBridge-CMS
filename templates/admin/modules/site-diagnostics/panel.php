<?php
// Presentation only; the owner controller supplies authorized measurements.
if (!defined('DR')||($status??'')!=='admin') {http_response_code(403);return;}
?>
<section class="content">
<p><?=$h($t('description'))?></p>
<form method="get" action="module.php" class="settings-fields">
<input type="hidden" name="module" value="site-diagnostics"><input type="hidden" name="act" value="<?=$h($view)?>">
<label><?=$h(cms_t('origin'))?> <select name="origin"><?php foreach($origins as $url=>$host): ?><option value="<?=$h($url)?>" <?=$url===$origin?'selected':''?>><?=$h($url)?></option><?php endforeach; ?></select></label>
<button><?=cms_h(cms_t('material_filter_apply'))?></button></form>
<?php if($notice!==''): ?><p role="<?=$failure?'alert':'status'?>"><?=$h($notice)?></p><?php endif; ?>
<?php if(in_array($view,['index','crawl'],true)&&$profile!==null): ?>
<h3><?=$h($t('technical.crawl'))?></h3>
<p><?=$h($t('scope'))?>: <code><?=$h($profile['scope'])?></code> · <?=$h($t('external'))?>: <?=$h(cms_t($profile['external']?'yes':'no'))?></p>
<?php $run=$profile['run'];if($run!==null): ?>
<p><strong><?=$h($t($run['paused']?'paused':'running'))?></strong> · <?=$h(gmdate('c',$run['started']))?></p>
<p><?=$h($t('documents'))?>: <?=$h($run['page_done'])?> / <?=$h($run['page_total'])?> · <?=$h($t('links'))?>: <?=$h($run['link_done'])?> / <?=$h($run['link_total'])?></p>
<progress max="<?=max(1,$run['page_total']+$run['link_total'])?>" value="<?=$run['page_done']+$run['link_done']?>"></progress>
<div class="page-editor-toolbar"><?php if($run['paused']) $controls('resume',$t('resume'));else {$controls('step',$t('step'));$controls('pause',$t('pause'));}$controls('cancel',$t('cancel')); ?></div>
<?php else: ?>
<div class="page-editor-toolbar"><?php $controls('start',$t('start')); ?></div>
<?php endif; ?>
<p><?=$h($t('scheduler_help'))?> <code>php system/cli/scheduler.php run 30</code></p>
<p><?=$h($t('coverage_help'))?></p>
<?php if(($profile['browser_mode']??'off')!=='off'): ?><p><?=$h($t('browser_mode'))?>: <?=$h($t('browser.mode.'.$profile['browser_mode']))?><?php if(isset($profile['browser_job'])): ?> · <?=$h($t('browser_progress'))?>: <?=$h($profile['browser_job']['cursor'])?> / <?=$h($profile['browser_job']['total'])?><?php if(($profile['browser_job']['not_before']??0)>time()): ?> · <?=$h($t('browser_backoff'))?>: <?=$h(gmdate('c',$profile['browser_job']['not_before']))?><?php endif; ?><?php endif; ?></p><?php endif; ?>
<?php endif; ?>
<?php if($view==='settings'&&$profile!==null): ?>
<h3><?=$h($t('technical.settings'))?></h3>
<form method="post" action="<?=$h($actionUrl('save_profile'))?>" class="settings-fields">
<?=sps_admin_csrf_input()?><input type="hidden" name="origin" value="<?=$h($origin)?>"><input type="hidden" name="revision" value="<?=$h($profile['revision'])?>"><input type="hidden" name="return_view" value="settings">
<label><?=$h($t('scope'))?> <input name="scope" value="<?=$h($profile['scope'])?>" placeholder="/news" required></label>
<label><?=$h($t('interval'))?> <input name="interval" type="number" min="0" value="<?=$h($profile['interval'])?>" required></label>
<label><input name="external" type="checkbox" value="1" <?=$profile['external']?'checked':''?>> <?=$h($t('external'))?></label>
<p><?=$h($t('external_help'))?></p>
<label><input name="alerts" type="checkbox" value="1" <?=!empty($profile['alerts'])?'checked':''?>> <?=$h($t('alerts'))?></label><p><?=$h($t('alerts_help'))?></p>
<label><?=$h($t('browser_mode'))?> <select name="browser_mode"><?php foreach(['off','mobile','desktop','both'] as $mode): ?><option value="<?=$h($mode)?>" <?=($profile['browser_mode']??'off')===$mode?'selected':''?>><?=$h($t('browser.mode.'.$mode))?></option><?php endforeach; ?></select></label><p><?=$h($t('browser_auto_help'))?></p><button <?=$secure&&$profile['run']===null?'':'disabled'?>><?=cms_h(cms_t('save'))?></button></form>
<p><a href="core.php?view=diagnostics"><?=$h($t('kernel_monitor'))?></a></p>
<p><?=cms_h(cms_mt('diagnostics','source_checks_help'))?> <code>php system/cli/diagnostics.php source-checks</code></p>
<?php endif; ?>
<?php if($view==='sources'): ?>
<h3><?=$h($t('technical.sources'))?></h3><p><?=$h($t('sources_help'))?></p>
<?php if($id!==null&&$report!==null): ?><p><?php foreach(['json','csv'] as $format): ?><a href="<?=$h($base.'&snapshot='.rawurlencode($id).'&download='.$format.'&source_page='.$sourcePage.'&report_language='.rawurlencode($reportLanguage??'en'))?>"><?=$h($t('download_report').' '.strtoupper($format))?></a> <?php endforeach; ?></p><?php endif; ?>
<?php if(!$sources||!$sources['sources']): ?><p><?=$h($stateLabels['unavailable'])?></p><?php else: $maxPages=1; ?>
<p><?=$h(gmdate('c',$sources['read_at']))?></p>
<?php foreach($sources['sources'] as $source): $data=$source['data']; ?>
<fieldset><legend><?=$h($source['source'].' · '.$source['name'])?> v<?=$h($source['version'])?></legend><p><?=$h($stateLabels[$source['state']]??$source['state'])?></p>
<?php if($data!==null&&$source['paged']): $maxPages=max($maxPages,$data['pages']); ?>
<p><?=$h($data['number'])?> / <?=$h($data['pages'])?> · <?=$h(cms_t('all'))?>: <?=$h($data['total'])?></p>
<?php foreach($data['items'] as $row): ?>
<details><summary><?=$h(($row['provider']??'').' '.$scalar($row['action']??null).' · '.$scalar($row['observation']??$row['execution_state']??null).' · '.(is_int($row['completed_at']??null)?gmdate('c',$row['completed_at']):'—'))?></summary>
<div class="table-scroll"><table class="tables"><tbody><?php foreach($row as $k=>$v): ?><tr><th><?=$h($k)?></th><td><?=$h($scalar($v))?></td></tr><?php endforeach; ?></tbody></table></div></details>
<?php endforeach; ?>
<?php elseif($data!==null): ?><div class="table-scroll"><table class="tables"><tbody><?php foreach($data as $k=>$v): ?><tr><th><?=$h($k)?></th><td><?=$h($scalar($v))?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</fieldset><?php endforeach; ?>
<?php if($sourcePage>1): ?><a href="<?=$h($base.'&source_page='.($sourcePage-1))?>"><?=$h($t('previous'))?></a> <?php endif; ?>
<?php if($sourcePage<$maxPages): ?><a href="<?=$h($base.'&source_page='.($sourcePage+1))?>"><?=$h($t('next'))?></a><?php endif; ?>
<?php endif; endif; ?>
<?php if(in_array($view,['index','crawl','history'],true)): ?>
<?php if($view==='index'): ?><h3><?=$h($t('kernel_monitor'))?></h3><div class="page-editor-toolbar"><?php $controls('run_kernel',cms_t('settings_check')); ?></div><?php endif; ?>
<?php if($report!==null): ?>
<h3><?=$h(gmdate('c',$report['checked_at']))?> · <?=$h($report['scope'])?></h3>
<p><?php foreach(['json','csv'] as $format): ?><a href="<?=$h($base.'&snapshot='.rawurlencode($id).'&download='.$format.'&source_page='.$sourcePage.'&report_language='.rawurlencode($reportLanguage??'en'))?>"><?=$h($t('download_report').' '.strtoupper($format))?></a> <?php endforeach; ?></p>
<p><?=$h($t('report_help'))?></p>
<?php if($crawl!==null): ?>
<p><?=$h($t('scope'))?>: <code><?=$h($crawl['scope'])?></code> · <?=$h($t('outcome.'.$crawl['outcome']))?></p>
<div class="core-grid"><?php foreach($crawl['counts'] as $state=>$count): ?><p><strong><?=$h($count)?></strong> · <?=$h($stateLabels[$state])?></p><?php endforeach; ?></div>
<p><?=$h($t('documents'))?>: <?=$h($crawl['coverage']['pages_attempted'])?> / <?=$h($crawl['coverage']['pages_planned'])?> · <?=$h($t('links'))?>: <?=$h($crawl['coverage']['links_attempted'])?> / <?=$h($crawl['coverage']['links_planned'])?> · <?=$h($t('omitted'))?>: <?=$h($crawl['coverage']['omitted'])?> · <?=$h($t('broken'))?>: <?=$h(count($crawl['broken_links']))?></p>
<p><?=$h($t('browser_help'))?></p><p><?=$h($t('browser_runtime_help'))?></p><p><?=$h($t('browser_import_help'))?> <code>php system/cli/diagnostics.php browser-import <?=$h($id)?> report.json</code></p>
<?php $filter=$_GET['result']??'all';if(!in_array($filter,['all','ok','warning','error','unavailable'],true))$filter='all';
$kindFilter=$_GET['kind']??'all';if(!in_array($kindFilter,['all','page','robots','sitemap','image','asset','link'],true))$kindFilter='all';
$pg=mod_site_diagnostics_rows($crawl,$filter,$kindFilter,max(1,filter_var($_GET['p']??1,FILTER_VALIDATE_INT)?:1)); ?>
<form method="get" action="module.php" class="settings-fields"><input type="hidden" name="module" value="site-diagnostics"><input type="hidden" name="act" value="<?=$h($view)?>"><input type="hidden" name="origin" value="<?=$h($origin)?>"><input type="hidden" name="snapshot" value="<?=$h($id)?>">
<label><?=$h($t('state'))?> <select name="result"><option value="all"><?=cms_h(cms_t('all'))?></option><?php foreach(array_diff_key($stateLabels,['disabled'=>true]) as $k=>$label): ?><option value="<?=$h($k)?>" <?=$filter===$k?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label><label><?=$h($t('result_kind'))?> <select name="kind"><?php foreach(['all','page','robots','sitemap','image','asset','link'] as $kind): ?><option value="<?=$h($kind)?>" <?=$kindFilter===$kind?'selected':''?>><?=$h($kind==='all'?cms_t('all'):$t('result.kind.'.$kind))?></option><?php endforeach; ?></select></label><button><?=cms_h(cms_t('material_filter_apply'))?></button></form>
<p><?=$h($pg['total'])?> · <?=$h($pg['number'])?> / <?=$h($pg['pages'])?> · <?php foreach(['json','csv'] as $format): ?><a href="<?=$h($base.'&snapshot='.rawurlencode($id).'&download='.$format.'&selection=page&result='.rawurlencode($filter).'&kind='.rawurlencode($kindFilter).'&p='.$pg['number'].'&report_language='.rawurlencode($reportLanguage??'en'))?>"><?=$h($t('export_page').' '.strtoupper($format))?></a> <?php endforeach; ?></p>
<?php if($secure): ?>
<p><?=$h($t('feedback_help'))?></p>
<form id="diagnostic-feedback" method="get" action="module.php" class="settings-fields">
<input type="hidden" name="module" value="site-diagnostics"><input type="hidden" name="act" value="<?=$h($view)?>"><input type="hidden" name="origin" value="<?=$h($origin)?>"><input type="hidden" name="snapshot" value="<?=$h($id)?>">
<input type="hidden" name="result" value="<?=$h($filter)?>"><input type="hidden" name="kind" value="<?=$h($kindFilter)?>"><input type="hidden" name="p" value="<?=$h($pg['number'])?>"><input type="hidden" name="feedback_preview" value="1">
<button><?=$h($t('feedback_preview'))?></button></form>
<?php endif; ?>
<div class="table-scroll"><table class="tables"><thead><tr><?php if($secure): ?><th><?=$h($t('feedback_select'))?></th><?php endif; ?><th>URL</th><th><?=$h($t('state'))?></th><th>HTTP</th><th>ms</th></tr></thead><tbody>
<?php foreach($pg['items'] as $i=>$row): ?><tr><?php if($secure): ?><td><?php if(in_array($row['status'],['warning','error','unavailable'],true)): $ref=$pg['refs'][$i]; ?><input type="checkbox" form="diagnostic-feedback" name="findings[]" value="<?=$h($ref)?>" aria-label="<?=$h($t('feedback_select').' '.$ref)?>" <?=in_array($ref,$feedbackRefs??[],true)?'checked':''?>><?php endif; ?></td><?php endif; ?><td><details><summary><?=$h($row['url'])?></summary><div class="table-scroll"><table class="tables"><tbody>
<?php foreach(array_diff_key($row,['url'=>true,'status'=>true,'html'=>true,'document'=>true,'http'=>true,'elapsed_ms'=>true]) as $k=>$v): ?><tr><th><?=$h($k)?></th><td><?=$h($scalar($v))?></td></tr><?php endforeach; ?>
<?php foreach(['html','document'] as $k): if(!is_array($row[$k]))continue;foreach($row[$k] as $name=>$value): ?><tr><th><?=$h($k.'.'.$name)?></th><td><?=$h($scalar($value))?></td></tr><?php endforeach;endforeach; ?>
</tbody></table></div></details></td><td><?=$h($stateLabels[$row['status']])?></td><td><?=$h($scalar($row['http']))?></td><td><?=$h($row['elapsed_ms'])?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if($secure&&is_string($feedback??null)): ?>
<fieldset><legend><?=$h($t('feedback_preview_title'))?></legend>
<p><?=$h($t('feedback_local_only'))?></p>
<textarea rows="12" readonly aria-label="<?=$h($t('feedback_preview_title'))?>" style="width:100%;max-width:100%;box-sizing:border-box"><?=$h($feedback)?></textarea>
<p><a href="<?=$h($base.'&'.http_build_query(['snapshot'=>$id,'download'=>'json','selection'=>'feedback','findings'=>$feedbackRefs,'feedback_digest'=>hash('sha256',$feedback)],'','&',PHP_QUERY_RFC3986))?>"><?=$h($t('feedback_download'))?></a></p>
</fieldset><?php endif; ?>
<?php foreach([-1=>$t('previous'),1=>$t('next')] as $delta=>$label):$next=$pg['number']+$delta;if($next>=1&&$next<=$pg['pages']): ?><a href="<?=$h($base.'&snapshot='.rawurlencode($id).'&result='.rawurlencode($filter).'&kind='.rawurlencode($kindFilter).'&p='.$next)?>"><?=$h($label)?></a> <?php endif;endforeach; ?>
<?php foreach(['broken_links','unverified_links','duplicates'] as $kind): $list=$crawl[$kind];if($kind==='duplicates')$list=array_filter($list);if(!$list)continue; ?>
<details><summary><?=$h($t($kind==='duplicates'?'duplicates':($kind==='broken_links'?'broken':'unverified_links')))?> · <?=count($list)?></summary>
<?php foreach(array_slice($list,0,50) as $item): ?><p><?=$h($scalar($item))?></p><?php endforeach; ?>
<?php if(count($list)>50): ?><p><?=$h($t('full_export'))?></p><?php endif; ?></details>
<?php endforeach; ?>
<?php if(isset($crawl['resources'])): ?><details><summary><?=$h($t('resources'))?></summary><div class="table-scroll"><table class="tables"><tbody><?php foreach($crawl['resources'] as $k=>$v): ?><tr><th><?=$h($t('resource.'.$k))?></th><td><?=$h($scalar($v))?></td></tr><?php endforeach; ?></tbody></table></div></details><?php endif; ?>
<?php elseif(isset($browser)): ?>
<h3><?=$h($t('browser_evidence'))?></h3><p><?=$h($t(match($browser['source']??'') {'pagespeed-api'=>'browser_api_notice','owner-imported-chromium'=>'browser_runtime_notice',default=>'browser_import_notice'}))?></p><p><a href="<?=$h($actionUrl('history').'&origin='.rawurlencode($origin).'&snapshot='.rawurlencode($browser['crawl_snapshot']))?>"><?=$h($t('technical.crawl'))?> · <?=$h($browser['crawl_snapshot'])?></a></p>
<p><?=$h($browser['url'])?> · <?=$h($browser['device'])?> · <?=$h($t('browser.source.'.($browser['source']??'owner-imported-lighthouse')))?> <?=$h($browser['lighthouse_version']??$browser['browser_version']??'')?> </p>
<?php if(isset($browser['reason'])): ?><p><?=$h($t('browser.reason.'.$browser['reason']))?></p><?php endif; ?>
<?php if(isset($browserText)): ?><p><?=$h($t('translation.'.$browserText['state']))?> (<?=$h($browserText['language'])?>)</p>
<?php if($browserText['state']==='unavailable'): ?><form method="post" action="<?=$h($actionUrl('translate_import'))?>" class="settings-fields"><?=sps_admin_csrf_input()?><input type="hidden" name="origin" value="<?=$h($origin)?>"><input type="hidden" name="snapshot" value="<?=$h($id)?>"><input type="hidden" name="return_view" value="history"><button <?=$secure?'':'disabled'?>><?=$h($t('translate_import'))?></button></form><?php endif; ?>
<?php endif; ?>
<?php foreach(['lab','field_url','field_origin','security'] as $section): $data=$browser[$section]; ?>
<h4><?=$h($t(($browser['source']??'')==='owner-imported-chromium'&&$section==='lab'?'browser.runtime_navigation':'browser.'.$section))?></h4>
<?php if(!$data): ?><p><?=$h($t('unavailable'))?></p><?php else: ?>
<?php if(isset($data['metrics'])): ?><p><?=$h($t('state'))?>: <?=$h($t('browser.'.$data['coverage']))?></p><?php $data=$data['metrics']; elseif($section==='lab'): ?><p><?=$h($t('state'))?>: <?=$h($t('browser.'.$browser['lab_coverage']))?></p><?php endif; ?>
<div class="table-scroll"><table class="tables"><tbody><?php foreach($data as $k=>$value): ?><tr><th><?php if(isset($browserText['text']['metric.'.$k])): ?><?=$h($browserText['text']['metric.'.$k])?> <small><?=$h($k)?></small><?php else: ?><?=$h($k)?><?php endif; ?></th><td><?=$h(is_string($value)&&in_array($k,['inline_script'],true)?$t('browser.runtime.'.$value):$scalar($value))?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php endforeach; ?>
<?php if(($browser['source']??'')==='owner-imported-chromium'):
$directiveRows=cms_diag_browser_directive_rows($browser); ?>
<h4><?=$h($t('browser.csp_directives'))?></h4><p><?=$h($t('browser.csp_directives_help'))?></p>
<?php if($directiveRows===null): ?><p><?=$h($t('unavailable'))?></p>
<?php elseif(!$directiveRows): ?><p><?=$h($t('browser.csp_no_events'))?></p>
<?php else: ?><div class="table-scroll"><table class="tables" data-csp-directives><thead><tr>
<th><?=$h($t('browser.csp_directive'))?></th><th><?=$h($t('browser.csp_enforce'))?></th><th><?=$h($t('browser.csp_report'))?></th></tr></thead><tbody>
<?php foreach($directiveRows as $key=>$counts): ?><tr><th><code><?=$h($key)?></code></th><td><?=$h($counts['enforce'])?></td><td><?=$h($counts['report'])?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; endif; ?>
<?php if(!empty($browser['audits'])): ?><h4><?=$h($t('browser_audits'))?></h4><div class="table-scroll"><table class="tables"><tbody><?php foreach($browser['audits'] as $key=>$audit): ?><tr><th><?=$h($browserText['text']['finding.'.$key]??$key)?> <small><?=$h($key)?></small></th><td><?=$h($browserText['text']['audit.'.$audit['state']]??$audit['state'])?></td><td><?=$h($scalar($audit['score']))?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?><p>Trusted Types: <?=$h($t('browser.runtime.'.($browser['trusted_types']??'unavailable')))?></p><p>WebMCP: <?=$h($t('browser.runtime.'.($browser['webmcp']??'unavailable')))?></p>
<?php else: ?>
<div class="table-scroll"><table class="tables"><thead><tr><th><?=$h($t('check'))?></th><th><?=$h($t('state'))?></th><th><?=$h($t('value'))?></th></tr></thead><tbody>
<?php foreach($report['facts'] as $key=>$fact): ?><tr><td><?=$h($labels[$key]??$key)?></td><td><?=$h($stateLabels[$fact['status']])?></td><td><?=$h($scalar($fact['value']))?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?><p><?=$h($report['ai_status'])?></p><?php if(is_string($report['ai_summary'])): ?><p><?=$h($report['ai_summary'])?></p><?php endif; ?>
<?php endif; ?>
<?php if($view==='history'): $history=cms_array_page($ids,max(1,filter_var($_GET['history_page']??1,FILTER_VALIDATE_INT)?:1),20); ?>
<h3><?=$h($t('history'))?> (<?=$h(count($ids))?>)</h3>
<?php foreach($history['items'] as $item): ?><p><a href="<?=$h($base.'&snapshot='.$item.'&history_page='.$history['number'])?>" <?=$id===$item?'aria-current="page"':''?>><?=$h($item)?></a></p><?php endforeach; ?>
<?php foreach([-1=>$t('previous'),1=>$t('next')] as $delta=>$label):$next=$history['number']+$delta;if($next>=1&&$next<=$history['pages']): ?><a href="<?=$h($base.'&history_page='.$next)?>"><?=$h($label)?></a> <?php endif;endforeach; ?>
<?php endif; endif; ?>
</section>
