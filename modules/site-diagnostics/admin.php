<?php
if (!defined('DR')||($status??'')!=='admin'||!Module::enabled('site-diagnostics')) {http_response_code(403);return;}
require_once DR.'/system/core/diagnostics/monitor.php';
$h='cms_h';$ids=[];$id=null;$report=null;$failure=false;
try {
    $ids=cms_diag_history_ids();
    $id=$_GET['snapshot']??($ids[0]??null);
    if ($id!==null) {
        if (!is_string($id)) throw new InvalidArgumentException('Invalid diagnostic selection.');
        $report=cms_diag_snapshot($id);
    }
} catch(Throwable $e) {$failure=true;}
$page=max(1,filter_var($_GET['p']??1,FILTER_VALIDATE_INT)?:1);
$pages=max(1,(int)ceil(count($ids)/20));$page=min($page,$pages);
$base=sps_admin_module_url('site-diagnostics');
$labels=[
 'php_syntax'=>cms_mt('diagnostics','php_syntax'),'js_syntax'=>cms_mt('diagnostics','js_syntax'),
 'browser_source_candidates'=>cms_mt('diagnostics','browser_candidates'),'http_csp'=>cms_mt('diagnostics','http_csp'),
 'browser_trusted_types'=>cms_mt('diagnostics','browser_trusted_types'),'http_probe'=>cms_mt('site-diagnostics','http_probe')
];
$states=[];foreach(['ok','warning','error','unavailable'] as $state) $states[$state]=cms_mt('site-diagnostics',$state);
$project=static function(string $key,$value): string {
    if (!is_array($value)) return '—';
    if (in_array($key,['php_syntax','js_syntax'],true))
        return sprintf(cms_mt('diagnostics','syntax_counts'),(int)($value['checked']??0),(int)($value['total']??0),count($value['failed']??[]),count($value['unavailable']??[]));
    if ($key==='browser_source_candidates')
        return sprintf(cms_mt('diagnostics','browser_counts'),(int)($value['scanned']??0),count($value['files']??[]),count($value['unreadable']??[]));
    return '—';
};
?>
<section class="content">
<p><?=cms_h(cms_mt('site-diagnostics','description'))?></p>
<p><?=cms_h(cms_mt('diagnostics','source_checks_help'))?> <code>php system/cli/diagnostics.php source-checks</code></p>
<p><a href="core.php?view=diagnostics"><?=cms_h(cms_mt('site-diagnostics','kernel_monitor'))?></a></p>
<?php if($failure): ?><p role="alert"><?=$h($states['unavailable'])?></p><?php endif; ?>
<?php if($report!==null): ?>
<div class="core-grid">
<?php $totals=cms_diag_status_counts(array_intersect_key($report['facts'],$labels)+array_fill_keys(array_keys($labels),['status'=>'unavailable'])); ?>
<?php foreach($totals as $state=>$count): ?><p><strong><?=$h($count)?></strong> · <?=$h($states[$state])?></p><?php endforeach; ?>
</div>
<h3><?=cms_h(gmdate('Y-m-d H:i:s',$report['checked_at']))?> UTC · <?=$h($report['scope'])?></h3>
<p><a href="core.php?view=diagnostics&amp;diagnostic_export=<?=$h($id)?>"><?=cms_h(cms_mt('diagnostics','export_report'))?></a></p>
<table><thead><tr><th><?=cms_h(cms_mt('site-diagnostics','check'))?></th><th><?=cms_h(cms_mt('site-diagnostics','state'))?></th><th><?=cms_h(cms_mt('site-diagnostics','value'))?></th></tr></thead><tbody>
<?php foreach($labels as $key=>$label):$row=$report['facts'][$key]??['status'=>'unavailable','value'=>null]; ?>
<tr><td><?=$h($label)?></td><td><?=$h($states[$row['status']]??$states['unavailable'])?></td><td><?=$h($project($key,$row['value']??null))?></td></tr>
<?php endforeach; ?>
</tbody></table>
<?php foreach(['php_syntax','js_syntax'] as $syntax): $v=$report['facts'][$syntax]['value']??null;if(!is_array($v))continue; ?>
<?php foreach(['failed','unavailable'] as $state): if(empty($v[$state])||!is_array($v[$state]))continue; ?>
<details><summary><?=$h($labels[$syntax])?> · <?=$h($states[$state==='failed'?'error':'unavailable'])?> (<?=count($v[$state])?>)</summary><ul>
<?php foreach($v[$state] as $path): if(is_string($path)): ?><li><?=$h($path)?></li><?php endif;endforeach; ?>
</ul></details><?php endforeach;endforeach; ?>
<?php $candidates=$report['facts']['browser_source_candidates']['value']['files']??[];if(is_array($candidates)&&$candidates): ?>
<details><summary><?=cms_h(cms_mt('diagnostics','browser_candidates'))?> (<?=count($candidates)?>)</summary><table><tbody>
<?php foreach($candidates as $path=>$counts): ?><tr><td><?=$h($path)?></td><td><?=$h(json_encode($counts,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))?></td></tr><?php endforeach; ?>
</tbody></table></details><?php endif; ?>
<?php endif; ?>
<h3><?=cms_h(cms_mt('site-diagnostics','history'))?> (<?=count($ids)?>)</h3>
<?php foreach(array_slice($ids,($page-1)*20,20) as $item): ?>
<p><a href="<?=$h($base.'&p='.$page.'&snapshot='.$item)?>" <?=$id===$item?'aria-current="page"':''?>><?=$h($item)?></a></p>
<?php endforeach; ?>
<?php if($page>1): ?><a href="<?=$h($base.'&p='.($page-1))?>"><?=cms_h(cms_mt('site-diagnostics','previous'))?></a><?php endif; ?>
<?php if($page<$pages): ?><a href="<?=$h($base.'&p='.($page+1))?>"><?=cms_h(cms_mt('site-diagnostics','next'))?></a><?php endif; ?>
</section>
