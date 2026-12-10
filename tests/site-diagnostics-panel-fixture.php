<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require_once DR.'/system/core/locale.php';
require_once DR.'/system/core/query-page.php';
require_once DR.'/system/core/diagnostics/format.php';
require_once DR.'/modules/site-diagnostics/report.php';
$status='admin';$h='cms_h';$origin='https://example.test';$origins=[$origin=>[], 'https://other.example.test'=>[]];
$ids=['20261206000000-0000000000000000','20261205000000-0000000000000000'];$id=$ids[0];$sourcePage=1;$secure=true;$notice='';$failure=false;
$profile=['origin'=>$origin,'scope'=>'/news','external'=>false,'alerts'=>false,'browser_mode'=>'off','browser_job'=>null,'interval'=>60,'revision'=>str_repeat('a',32),'run'=>['paused'=>false,'started'=>1760000000,'page_done'=>1,'page_total'=>3,'link_done'=>0,'link_total'=>0]];
$rows=[];for($i=0;$i<30;++$i) $rows[]=['url'=>$origin.'/news/'.str_repeat('long-url-',15).$i,'kind'=>'page','status'=>$i===0?'error':'ok','http'=>$i===0?404:200,'elapsed_ms'=>12,'reason'=>'response','checked_at'=>1760000000,'html'=>null,'document'=>null,'headers'=>['csp_present'=>true]];
$crawl=['origin'=>$origin,'scope'=>'/news','outcome'=>'complete','counts'=>['ok'=>29,'warning'=>0,'error'=>1,'unavailable'=>0],'coverage'=>['pages_attempted'=>30,'pages_planned'=>30,'links_attempted'=>0,'links_planned'=>0,'omitted'=>1],'pages'=>$rows,'links'=>[],'broken_links'=>[['source'=>$origin,'target'=>$rows[0]['url'],'http'=>404]],'unverified_links'=>[],'duplicates'=>['title'=>[],'description'=>[],'body'=>[]]];
$report=['checked_at'=>1760000000,'scope'=>'cli','facts'=>['site_crawl'=>cms_diag_fact('error',$crawl)],'ai_status'=>'disabled','ai_summary'=>null];
$sources=['read_at'=>1760000000,'sources'=>[['source'=>'fixture-provider','name'=>'observations','version'=>1,'state'=>'ok','paged'=>true,'data'=>['number'=>1,'pages'=>2,'total'=>2,'items'=>[['provider'=>'fixture','action'=>'monitor','execution_state'=>'observed','completed_at'=>1760000000,'title'=>'<script>window.injected=true</script>']]]],['source'=>'disabled-provider','name'=>'summary','version'=>1,'state'=>'disabled','paged'=>false,'data'=>null]]];
$scalar=static fn($v)=>$v===null?'—':(is_scalar($v)?(string)$v:json_encode($v,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));$labels=[];
$actionUrl=static fn(string $name)=>'module.php?module=site-diagnostics&act='.rawurlencode($name);
function sps_admin_csrf_input(): string {return '<input type="hidden" name="csrf" value="fixture">';}
$fixtures=[];$feedback=null;$feedbackRefs=[];
foreach(['ru','en','de','fr','it','be'] as $lang) {
    $_GET=['lang'=>$lang];$t=static fn(string $key): string=>cms_mt('site-diagnostics',$key,$key,$lang);$stateLabels=[];foreach(['ok','warning','error','unavailable','disabled'] as $state)$stateLabels[$state]=$t($state);
    foreach(['index','crawl','sources','history','settings'] as $view) {
        $base=$actionUrl($view).'&origin='.rawurlencode($origin);
        $controls=static function(string $action,string $label) use($h,$actionUrl,$origin,$profile,$secure,$view): void {
            echo '<form method="post" action="'.$h($actionUrl($action)).'">'.sps_admin_csrf_input().'<input type="hidden" name="origin" value="'.$h($origin).'"><input type="hidden" name="revision" value="'.$h($profile['revision']).'"><input type="hidden" name="return_view" value="'.$h($view).'"><button>'.$h($label).'</button></form>';
        };
        ob_start();require DR.'/templates/admin/modules/site-diagnostics/panel.php';$fixtures[$lang.'/'.$view]=ob_get_clean();
        if($view==='history') {
            $feedbackRefs=['p-0'];$feedback=mod_site_diagnostics_feedback_body($id,$origin,$report,$feedbackRefs);
            ob_start();require DR.'/templates/admin/modules/site-diagnostics/panel.php';$fixtures[$lang.'/feedback']=ob_get_clean();
            $feedback=null;$feedbackRefs=[];
            $saved=$report;$savedCrawl=$crawl;$crawl=null;$browser=['url'=>$origin.'/news','device'=>'mobile','lighthouse_version'=>'13.0.0','crawl_snapshot'=>$ids[1],'lab'=>['lcp_ms'=>1234,'cls'=>0.02,'tbt_ms'=>15],'lab_coverage'=>'complete','field_url'=>['metrics'=>['inp_ms'=>220],'coverage'=>'partial'],'field_origin'=>null,'security'=>[]];
            $browser['audits']=['unused-javascript'=>['state'=>'warning','score'=>0.42]];$browserText=['state'=>'unavailable','language'=>'en','text'=>['finding.unused-javascript'=>'Unused JavaScript','audit.warning'=>'Audit needs review']];
            $report=['checked_at'=>1760000000,'scope'=>'cli','facts'=>['site_browser'=>cms_diag_fact('warning',$browser)],'ai_status'=>'disabled','ai_summary'=>null];
            ob_start();require DR.'/templates/admin/modules/site-diagnostics/panel.php';$fixtures[$lang.'/browser']=ob_get_clean();
            $zero=array_fill_keys(cms_diag_browser_directive_keys(),0);
            $browser=['source'=>'owner-imported-chromium','url'=>$origin.'/news','device'=>'mobile','browser_version'=>'142.0.0','lighthouse_version'=>null,'crawl_snapshot'=>$ids[1],
                'lab'=>['navigation_ttfb_ms'=>20],'lab_coverage'=>'partial','field_url'=>null,'field_origin'=>null,
                'security'=>['inline_script'=>'unavailable','csp_enforced_violations'=>2,'csp_report_only_violations'=>1,'trusted_types_violations'=>1,'blocked_requests'=>0],
                'security_directives'=>['enforce'=>array_replace($zero,['script-src-attr'=>2]),'report'=>array_replace($zero,['trusted-types'=>1])],
                'audits'=>[],'trusted_types'=>'blocked-string-sink','webmcp'=>'api-absent'];
            $report['facts']['site_browser']=cms_diag_fact('warning',$browser);
            ob_start();require DR.'/templates/admin/modules/site-diagnostics/panel.php';$fixtures[$lang.'/browser-runtime']=ob_get_clean();
            $report=$saved;$crawl=$savedCrawl;unset($browser,$browserText);
        }
    }
}
echo json_encode($fixtures,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
