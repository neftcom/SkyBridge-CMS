<?php
// Internal companion of crawl.php; loaded by its existing entry.
function cms_diag_crawl_report(array $p): array {
    $r=$p['run'];$dir=cms_diag_crawl_work($r['id']);$pages=iterator_to_array(cms_diag_crawl_results($dir,'pages',$r['page_done']),false);
    $links=iterator_to_array(cms_diag_crawl_results($dir,'links',$r['link_done']),false);
    $targets=[];$duplicates=['title'=>[],'description'=>[],'body'=>[]];$counts=['ok'=>0,'warning'=>0,'error'=>0,'unavailable'=>0];$html=0;$skipped=$r['omitted'];$resources=['targets'=>0,'images'=>0,'other_assets'=>0,'image_bytes_declared'=>0,'image_sizes_known'=>0,'image_sizes_unknown'=>0,'responsive_source_candidates'=>0,'responsive_sources_unverified'=>0,'images_without_dimensions'=>0,'broken'=>0];
    foreach($links as $row) if(in_array($row['kind'],['image','asset'],true)) {
        ++$resources['targets'];if(in_array($row['http']??null,[404,410],true)) ++$resources['broken'];
        if($row['kind']==='image') {++$resources['images'];if(is_int($row['declared_bytes']??null)&&$row['declared_bytes']>=0&&($row['document']['image_mime']??null)===true) {++$resources['image_sizes_known'];$resources['image_bytes_declared']+=$row['declared_bytes'];}else ++$resources['image_sizes_unknown'];}else ++$resources['other_assets'];
    }
    foreach([$pages,$links] as $group) foreach($group as $row) {$targets[$row['url']]=array_intersect_key($row,['http'=>true,'status'=>true,'reason'=>true]); ++$counts[$row['status']];}
    $broken=[];$unverified=[];$linkRefs=0;
    foreach($pages as &$row) {
        if (!is_array($row['html']??null)) continue;
        ++$html;$h=$row['html'];$skipped+=$h['skipped_links'];
        $resources['responsive_source_candidates']+=$h['responsive_source_candidates']??0;$resources['responsive_sources_unverified']+=$h['responsive_sources_unverified']??0;$resources['images_without_dimensions']+=$h['images_without_dimensions']??0;
        foreach($duplicates as $k=>&$group) if (($hash=$h[$k]['hash'])!==null) $group[$hash][]=$row['url'];unset($group);
        foreach($h['links'] as $url=>$image) {
            ++$linkRefs;$observed=$targets[$url]??null;
            if (in_array($observed['http']??null,[404,410],true)) $broken[]=['source'=>$row['url'],'target'=>$url,'http'=>$observed['http'],'image'=>$image];
            elseif ($observed===null||$observed['status']==='unavailable'||in_array($observed['reason'],['redirect-unverified','redirect-budget'],true)) $unverified[]=['source'=>$row['url'],'target'=>$url];
        }
        // The link evidence is kept once in the target projection and the
        // explicit broken/unverified relationship list; omit successful hrefs.
        unset($row['html']['links'],$row['html']['assets']);
    }unset($row);
    foreach($duplicates as &$g) $g=array_values(array_filter($g,static fn($urls)=>count($urls)>1));unset($g);
    $complete=$r['outcome']==='complete'&&$r['page_done']===$r['page_total']&&$r['link_done']===$r['link_total'];
    $value=['version'=>1,'run_id'=>$r['id'],'origin'=>$p['origin'],'scope'=>$p['scope'],'external_links_opt_in'=>$p['external'],'started_at'=>$r['started'],
        'catalog_stamp'=>$r['stamp'],'outcome'=>$r['outcome'],'coverage'=>['complete'=>$complete,'catalog_pages'=>$r['catalog_pages'],'pages_planned'=>$r['page_total'],'pages_attempted'=>$r['page_done'],
        'links_planned'=>$r['link_total'],'links_attempted'=>$r['link_done'],'html_parsed'=>$html,'link_references'=>$linkRefs,'omitted'=>$skipped,
        'unverified_links'=>count($unverified)],'counts'=>$counts,'pages'=>$pages,'links'=>$links,'duplicates'=>$duplicates,'broken_links'=>$broken,'unverified_links'=>$unverified,
        'resources'=>$resources,'browser'=>['status'=>'unavailable','reason'=>'no-browser-measurement']];
    $status=$counts['error']||$broken?'error':(!$complete||!$r['catalog_pages']||$counts['unavailable']||$skipped||$unverified||$resources['responsive_sources_unverified']?'unavailable':($counts['warning']||array_filter($duplicates)?'warning':'ok'));
    return cms_diag_fact($status,$value);
}
function cms_diag_crawl_alert_signature(array $fact): ?string {
    if(!in_array($fact['status']??null,['error','warning','unavailable'],true)) return null;
    $v=$fact['value'];$items=[];
    foreach(['pages','links'] as $group) foreach($v[$group]??[] as $row)
        if(($row['status']??'ok')!=='ok') $items[] = hash('sha256',json_encode([$row['url'],$row['kind'],$row['status'],$row['http']??null,$row['reason']??null],JSON_THROW_ON_ERROR));
    sort($items,SORT_STRING);
    return hash('sha256',json_encode([$fact['status'],$v['outcome'],$v['coverage']['complete']??false,$v['coverage']['omitted']??0,$v['coverage']['unverified_links']??0,$v['duplicates']??[], $items],JSON_THROW_ON_ERROR));
}
// Notification uses the existing common journal; no module-specific log.
// Repeat after interrupted publication without creating a duplicate receipt.
function cms_diag_crawl_notify(array $p,string $id,array $snapshot,?callable $notify=null): void {
    if(empty($p['alerts'])) return;
    $fact=$snapshot['facts']['site_crawl'];$v=$fact['value'];
    if($v['outcome']==='cancelled') return;
    $signature=cms_diag_crawl_alert_signature($fact);
    if($signature===null) return;
    if($p['last_snapshot']!==null) try {
        $old=cms_diag_snapshot($p['last_snapshot'])['facts']['site_crawl']??null;
        if(($old['value']['scope']??null)===$v['scope']&&($old['value']['origin']??null)===$v['origin']&&cms_diag_crawl_alert_signature($old)===$signature) return;
    } catch(Throwable){}
    $notify??=static function(string $message,string $color): bool {
        require_once dirname(__DIR__).'/runtime-utilities.php';
        require_once dirname(__DIR__,2).'/classes/System.dat';
        return System::notification($message,$color,true);
    };
    // Only fixed codes, origin and counts; no page URL/query or remote text.
    $message='Site Diagnostics: '.$v['origin'].' — '.$fact['status'].'; errors: '.$v['counts']['error'].'; warnings: '.$v['counts']['warning'].'; unavailable: '.$v['counts']['unavailable'].'; snapshot: '.$id;
    if(!$notify($message,$fact['status']==='error'?'r':'y')) throw new RuntimeException('Diagnostic notification not recorded.');
}
function cms_diag_crawl_finish(array $p): array {
    $r=$p['run'];$dir=cms_diag_crawl_work($r['id']);$id=$r['snapshot'];$saved=null;
    if ($id!==null&&is_file(cms_diag_path('snapshot-'.$id.'.json'))) {
        $candidate=cms_diag_snapshot($id);
        if (($candidate['facts']['site_crawl']['value']['run_id']??null)===$r['id']) $saved=$candidate;
    }
    if ($saved===null) {
        $now=time();$id=cms_diag_next_id($now,cms_diag_latest_id());$p['run']['snapshot']=$id;cms_diag_crawl_save($p);
        $saved=['schema'=>1,'checked_at'=>$now,'scope'=>PHP_SAPI==='cli'?'cli':'web','facts'=>['site_crawl'=>cms_diag_crawl_report($p)],'ai_status'=>'disabled','ai_summary'=>null];
        // Same opt-in, permission and redaction as kernel monitoring. Do not send a
        // cancelled or stale crawl to an external model.
        if ($r['outcome']==='complete') {
            $last=null;
            if($p['last_snapshot']!==null) try {$candidate=cms_diag_snapshot($p['last_snapshot']);$v=$candidate['facts']['site_crawl']['value']??null;if(($v['origin']??null)===$p['origin']&&($v['scope']??null)===$p['scope']) $last=$candidate;}catch(Throwable){}
            try {cms_diag_analyze($saved,cms_diag_settings(),$last,false);}catch(Throwable){$saved['ai_status']='failed';$saved['ai_summary']=null;}
        }
        cms_diag_publish_snapshot($id,$saved);
    }
    cms_diag_crawl_notify($p,$id,$saved);
    $p['last_finished']=$saved['checked_at'];$p['last_snapshot']=$id;$p['run']=null;$p['revision']=bin2hex(random_bytes(16));cms_diag_crawl_save($p);
    cms_diag_crawl_work_remove($dir);return $p;
}
