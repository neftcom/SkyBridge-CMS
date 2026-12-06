<?php
// The kernel owns the measurement lifecycle. Work files are disposable
// checkpoints, not another queue or diagnostic history. The common scheduler
// selects one bounded read-only probe; the monitor's snapshot store publishes
// the final evidence once, including a partial/cancelled run.
require_once __DIR__.'/monitor.php';
require_once __DIR__.'/http.php';
require_once dirname(__DIR__).'/public-addresses.php';
require_once dirname(__DIR__).'/operation-events.php';
function cms_diag_crawl_profile_path(string $origin): string {
    cms_diag_origin_url($origin);return cms_diag_path('crawl-'.hash('sha256',$origin).'.json');
}
function cms_diag_crawl_scope(string $scope): string {
    if (!str_starts_with($scope,'/')||str_contains($scope,'?')||str_contains($scope,'#')||cms_diag_url('https://example.com'.$scope,'https://example.com')!=='https://example.com'.$scope)
        throw new InvalidArgumentException('Invalid diagnostic path scope.');
    return $scope==='/'?'/':rtrim($scope,'/');
}
function cms_diag_crawl_in_scope(string $url,string $scope): bool {
    $path=parse_url($url,PHP_URL_PATH)??'/';return $scope==='/'||$path===$scope||str_starts_with($path,$scope.'/');
}
function cms_diag_crawl_profile(string $origin): array {
    $p=sps_storage_json_read(cms_diag_crawl_profile_path($origin),['schema'=>1,'origin'=>$origin,'scope'=>'/','external'=>false,'interval'=>0,'alerts'=>false,
        'revision'=>'','last_finished'=>null,'last_snapshot'=>null,'run'=>null]);
    $p+=['alerts'=>false,'browser_mode'=>'off','browser_job'=>null];
    if (($p['schema']??null)!==1||($p['origin']??null)!==$origin||!is_string($p['scope']??null)||cms_diag_crawl_scope($p['scope'])!==$p['scope']||
        !is_bool($p['external']??null)||!is_bool($p['alerts'])||!is_int($p['interval']??null)||$p['interval']<0||$p['interval']>intdiv(PHP_INT_MAX,60)||
        !is_string($p['revision']??null)||($p['revision']!==''&&!preg_match('/^[a-f0-9]{32}$/D',$p['revision']))||
        !array_key_exists('last_finished',$p)||($p['last_finished']!==null&&(!is_int($p['last_finished'])||$p['last_finished']<0))||
        !array_key_exists('last_snapshot',$p)||($p['last_snapshot']!==null&&(!is_string($p['last_snapshot'])||!preg_match('/^[0-9]{14}-[a-f0-9]{16}$/D',$p['last_snapshot'])))||!array_key_exists('run',$p)) throw new RuntimeException('Invalid crawl profile.');
    if(!in_array($p['browser_mode'],['off','mobile','desktop','both'],true)) throw new RuntimeException('Invalid browser mode.');
    $job=$p['browser_job'];
    if($job!==null) {
        if(!is_array($job)||!preg_match('/^[0-9]{14}-[a-f0-9]{16}$/D',is_string($job['snapshot']??null)?$job['snapshot']:'')||
            !in_array($job['mode']??null,['mobile','desktop','both'],true)||!is_int($job['cursor']??null)||$job['cursor']<0||
            !is_int($job['total']??null)||$job['total']<$job['cursor']||!array_key_exists('pending',$job)||
            (isset($job['touched'])&&(!is_int($job['touched'])||$job['touched']<0))||
            (isset($job['not_before'])&&(!is_int($job['not_before'])||$job['not_before']<0))||
            ($job['pending']!==null&&(!is_string($job['pending'])||!preg_match('/^[a-f0-9]{32}$/D',$job['pending']))))
            throw new RuntimeException('Invalid browser checkpoint.');
    }
    $r=$p['run'];
    if ($r!==null) {
        if (!is_array($r)||!is_string($r['id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$r['id'])||!in_array($r['phase']??null,['pages','links','finish'],true)||
            !is_bool($r['paused']??null)||!is_string($r['stamp']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['stamp'])||
            !in_array($r['outcome']??null,['complete','cancelled','catalog-changed','origin-unavailable'],true)||!array_key_exists('snapshot',$r)||
            ($r['snapshot']!==null&&(!is_string($r['snapshot'])||!preg_match('/^[0-9]{14}-[a-f0-9]{16}$/D',$r['snapshot'])))) throw new RuntimeException('Invalid crawl checkpoint.');
        foreach(['started','touched','offset','page_total','link_total','page_done','link_done','omitted','catalog_pages'] as $k)
            if (!is_int($r[$k]??null)||$r[$k]<0) throw new RuntimeException('Invalid crawl progress.');
        if ($r['page_done']>$r['page_total']||$r['link_done']>$r['link_total']) throw new RuntimeException('Invalid crawl progress.');
    }
    return $p;
}
function cms_diag_crawl_save(array $p): void {sps_storage_json_write(cms_diag_crawl_profile_path($p['origin']),$p);}
function cms_diag_crawl_work(string $id): string {
    if (!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new InvalidArgumentException('Invalid crawl ID.');
    return cms_diag_path('crawl-work-'.$id);
}
function cms_diag_crawl_work_remove(string $dir): void {
    if (!is_dir($dir)) return;
    if (realpath($dir)!==$dir) throw new RuntimeException('Invalid diagnostic work directory.');
    foreach(new DirectoryIterator($dir) as $entry) {
        if ($entry->isDot()) continue;
        if ($entry->isLink()||!$entry->isFile()||!preg_match('/^(?:pages|links)\.ndjson$|^(?:pages|links)-[0-9]+\.json$|^known-[a-f0-9]{64}$|^\.sps-[A-Za-z0-9]+$/D',$entry->getFilename())) throw new RuntimeException('Unexpected diagnostic work file.');
        if (!unlink($entry->getPathname())) throw new RuntimeException('Cannot remove diagnostic work file.');
    }
    if (!rmdir($dir)) throw new RuntimeException('Cannot remove diagnostic work directory.');
}
function cms_diag_crawl_profiles(): array {
    $out=[];foreach(glob(cms_diag_path('crawl-*.json'))?:[] as $file) {
        if (!preg_match('/^crawl-[a-f0-9]{64}\.json$/D',basename($file))) continue;
        $raw=sps_storage_json_read($file);
        if (!is_string($raw['origin']??null)||cms_diag_crawl_profile_path($raw['origin'])!==$file) throw new RuntimeException('Invalid diagnostic profile identity.');
        $out[$raw['origin']]=cms_diag_crawl_profile($raw['origin']);
    }
    return $out;
}
function cms_diag_crawl_prune(array $profiles): void {
    $active=[];foreach($profiles as $p) if ($p['run']!==null) $active[cms_diag_crawl_work($p['run']['id'])]=true;
    foreach(glob(cms_diag_path('crawl-work-*'),GLOB_ONLYDIR)?:[] as $dir)
        if (!isset($active[$dir])&&preg_match('/^crawl-work-[a-f0-9]{32}$/D',basename($dir))) cms_diag_crawl_work_remove($dir);
}
function cms_diag_crawl_hosts(PDO $db): array {
    $out=[];foreach(cms_active_site_hosts($db) as $origin=>$host) try {$out[cms_diag_origin_url($origin)]=$host;}catch(Throwable) {}
    return $out;
}
function cms_diag_crawl_stamp(PDO $db,string $origin): ?string {
    if (!$db->inTransaction()) throw new LogicException('Diagnostic catalogue snapshot required.');
    $host=cms_diag_crawl_hosts($db)[$origin]??null;if ($host===null) return null;
    $catalog=cms_public_address_catalog();$policy=cms_discovery_policy_read('public_addresses',$catalog,$db);
    // Include discovery policy and activation state even when a writer did
    // not emit a public generation (e.g. configuration-only edits).
    return hash('sha256',json_encode([$host,cms_core_event_generation($db,'public.catalog.changed'),
        cms_public_address_revision($policy,$catalog),sps_storage_json_read(sps_data_path('config/module-state.dat'),[],$db),
        array_intersect_key(sps_storage_json_read(sps_data_path('config/config.dat'),[],$db),array_fill_keys(['indexPage','slashRule','spaceCharacter','idToLowerCase','protocol','template'],true)),sps_storage_json_read(sps_data_path('config/languages.json'),[],$db)],JSON_THROW_ON_ERROR));
}
function cms_diag_crawl_known(string $dir,string $url): bool {
    $path=$dir.'/known-'.hash('sha256',$url);
    return is_file($path)&&!is_link($path)&&file_get_contents($path)===$url;
}
function cms_diag_crawl_write_plan(string $dir,string $phase,iterable $items): int {
    if (!in_array($phase,['pages','links'],true)||realpath($dir)!==$dir) throw new LogicException('Invalid diagnostic plan.');
    $tmp=tempnam($dir,'.sps-');if ($tmp===false||dirname($tmp)!==$dir) throw new RuntimeException('Cannot stage diagnostic plan.');
    $fp=null;$count=0;
    try {
        $fp=fopen($tmp,'wb');if (!$fp) throw new RuntimeException('Cannot write diagnostic plan.');
        foreach($items as $item) {
            $line=json_encode($item,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n";
            if (fwrite($fp,$line)!==strlen($line)) throw new RuntimeException('Incomplete diagnostic plan.');
            ++$count;
        }
        if (!fflush($fp)) throw new RuntimeException('Cannot flush diagnostic plan.');fclose($fp);$fp=null;
        if (!rename($tmp,$dir.'/'.$phase.'.ndjson')) throw new RuntimeException('Cannot publish diagnostic plan.');
        return $count;
    } finally {if (is_resource($fp)) fclose($fp);if (is_file($tmp)) unlink($tmp);}
}
function cms_diag_crawl_read_plan(string $dir,string $phase,int $offset): array {
    if (!in_array($phase,['pages','links'],true)||$offset<0) throw new LogicException('Invalid plan cursor.');
    $path=$dir.'/'.$phase.'.ndjson';if (!is_file($path)||realpath($path)!==$path) throw new RuntimeException('Diagnostic plan unavailable.');
    $fp=fopen($path,'rb');if (!$fp) throw new RuntimeException('Cannot read diagnostic plan.');
    try {
        if (fseek($fp,$offset)!==0||($line=fgets($fp,65536))===false||!str_ends_with($line,"\n")) throw new RuntimeException('Invalid diagnostic plan cursor.');
        $item=json_decode($line,true,8,JSON_THROW_ON_ERROR);
        if (!is_array($item)||!in_array($item['kind']??null,['page','robots','sitemap','link','image','asset'],true)||!is_string($item['url']??null)||cms_diag_url($item['url'],$item['url'],true)!==$item['url']) throw new RuntimeException('Invalid diagnostic target.');
        return [$item,ftell($fp)];
    } finally {fclose($fp);}
}
function cms_diag_crawl_start(PDO $db,array $p,int $now): array {
    if ($db->inTransaction()||$p['run']!==null) throw new DomainException('Diagnostic run already active.');
    $id=bin2hex(random_bytes(16));$dir=cms_diag_crawl_work($id);
    if (!mkdir($dir,0700)) throw new RuntimeException('Cannot create diagnostic work area.');
    try {
        $meta=cms_transaction($db,static function(PDO $db) use($p,$dir): array {
            $origin=$p['origin'];$stamp=cms_diag_crawl_stamp($db,$origin);
            if ($stamp===null) throw new DomainException('Diagnostic origin unavailable.');
            $omitted=0;
            $items=cms_with_public_host($db,$origin,static function(PDO $db) use($p,$dir,&$omitted): array {
                $origin=$p['origin'];$items=[];
                foreach(cms_public_address_rows() as $row) {
                    $url=cms_diag_url($row['url'],$origin,true);
                    if ($url===null||$url!==$row['url']||cms_security_origin($url,true)!==$origin) {++$omitted;continue;}
                    if (!cms_diag_crawl_in_scope($url,$p['scope'])) continue;
                    $items[$url]=['url'=>$url,'kind'=>'page'];
                }
                $items[$origin.'/robots.txt']=['url'=>$origin.'/robots.txt','kind'=>'robots'];
                if (cms_module_public_route_owner('/sitemap.xml')!==null) $items[$origin.'/sitemap.xml']=['url'=>$origin.'/sitemap.xml','kind'=>'sitemap'];
                return $items;
            });
            foreach($items as $url=>$item) sps_storage_atomic($dir.'/known-'.hash('sha256',$url),$url);
            return ['stamp'=>$stamp,'page_total'=>cms_diag_crawl_write_plan($dir,'pages',$items),'omitted'=>$omitted,'catalog_pages'=>count(array_filter($items,static fn($r)=>$r['kind']==='page'))];
        });
        $p['run']=['id'=>$id,'phase'=>'pages','paused'=>false,'outcome'=>'complete','started'=>$now,'touched'=>$now,'offset'=>0,
            'page_done'=>0,'link_total'=>0,'link_done'=>0,'snapshot'=>null]+$meta;
        $p['revision']=bin2hex(random_bytes(16));cms_diag_crawl_save($p);return $p;
    } catch(Throwable $e) {cms_diag_crawl_work_remove($dir);throw $e;}
}
function cms_diag_crawl_result_path(string $dir,string $phase,int $index): string {
    if (!in_array($phase,['pages','links'],true)||$index<0) throw new LogicException('Invalid diagnostic result slot.');
    return $dir.'/'.$phase.'-'.$index.'.json';
}
function cms_diag_crawl_results(string $dir,string $phase,int $done): iterable {
    for($i=0;$i<$done;++$i) {
        $row=sps_storage_json_read(cms_diag_crawl_result_path($dir,$phase,$i));
        if (!is_string($row['url']??null)||!in_array($row['status']??null,['ok','warning','error','unavailable'],true)||!is_int($row['checked_at']??null)) throw new RuntimeException('Incomplete diagnostic evidence.');
        yield $row;
    }
}
function cms_diag_crawl_link_plan(string $dir,int $done): int {
    $links=[];$known=[];
    foreach(cms_diag_crawl_results($dir,'pages',$done) as $row) {
        $known[$row['url']]=true;
        foreach($row['html']['links']??[] as $url=>$image) {
            $previous=$links[$url]['kind']??null;
            $kind=$image||$previous==='image'?'image':(isset($row['html']['assets'][$url])||$previous==='asset'?'asset':'link');
            $links[$url]=['url'=>$url,'kind'=>$kind];
        }
        foreach($row['document']['parts']??[] as $url) $links[$url]=['url'=>$url,'kind'=>'sitemap'];
    }
    $links=array_diff_key($links,$known);ksort($links,SORT_STRING);
    foreach($links as $url=>$item) sps_storage_atomic($dir.'/known-'.hash('sha256',$url),$url);
    return cms_diag_crawl_write_plan($dir,'links',$links);
}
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
function cms_diag_crawl_change(PDO $db,string $origin,string $action,string $revision,array $input=[]): array {
    if ($db->inTransaction()) throw new LogicException('Diagnostic control requires idle database.');
    $guard=sps_storage_lock(sps_data_path('config/module-state.lock'),false,false,true,true);
    if ($guard===null) throw new DomainException('Module state busy.');
    $lock=null;try {
        if (!Module::enabled('site-diagnostics')) throw new DomainException('Diagnostic module unavailable.');
        $lock=cms_diag_lock();$p=cms_diag_crawl_profile($origin);if (!hash_equals($p['revision'],$revision)) throw new DomainException('Diagnostic profile changed.');
        if ($action!=='cancel'&&!isset(cms_diag_crawl_hosts($db)[$origin])) throw new DomainException('Diagnostic origin unavailable.');
        if ($action==='start') return cms_diag_crawl_start($db,$p,time());
        if ($action==='settings') {
            if ($p['run']!==null) throw new DomainException('Finish or cancel the current diagnostic run before changing its scope.');
            $scope=$input['scope']??null;$period=filter_var($input['interval']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>intdiv(PHP_INT_MAX,60)]]);
            if (!is_string($scope)||$period===false||!in_array($input['external']??'0',['0','1'],true)||!in_array($input['alerts']??'0',['0','1'],true)||!in_array($input['browser_mode']??'off',['off','mobile','desktop','both'],true)) throw new InvalidArgumentException('Invalid diagnostic profile settings.');
            $scope=cms_diag_crawl_scope($scope);if($p['scope']!==$scope) $p['browser_job']=null;$p['scope']=$scope;$p['interval']=$period;$p['external']=($input['external']??'0')==='1';$p['alerts']=($input['alerts']??'0')==='1';
            $mode=$input['browser_mode']??'off';if($mode!==$p['browser_mode']) $p['browser_job']=null;$p['browser_mode']=$mode;
        } else {
            if ($p['run']===null) throw new DomainException('No active diagnostic run.');
            if ($action==='pause') $p['run']['paused']=true;
            elseif ($action==='resume') $p['run']['paused']=false;
            elseif ($action==='cancel') {
                $p['run']['outcome']='cancelled';$p['run']['phase']='finish';$p['run']['paused']=false;cms_diag_crawl_save($p);return cms_diag_crawl_finish($p);
            } else throw new InvalidArgumentException('Unknown diagnostic action.');
        }
        $p['revision']=bin2hex(random_bytes(16));cms_diag_crawl_save($p);return $p;
    } finally {if (is_resource($lock)) fclose($lock);fclose($guard);}
}
function cms_diag_crawl_due(array $p,int $now): bool {
    if ($p['run']!==null) return !$p['run']['paused'];
    return $p['interval']>0&&($p['last_finished']===null||$now<$p['last_finished']||$now-$p['last_finished']>=$p['interval']*60);
}
// Scheduler and explicit owner "next step" share the same single step.
// A checkpoint file is committed after its evidence, so a crash after a
// successful probe does not repeat it. No network inside a DB transaction.
function cms_diag_crawl_poll(PDO $db,?string $only=null,?string $revision=null,?callable $request=null): array {
    if ($db->inTransaction()) throw new LogicException('Diagnostic transport requires idle database.');
    $guard=sps_storage_lock(sps_data_path('config/module-state.lock'),false,false,true,true);
    if ($guard===null) return ['more'=>false,'result'=>['outcome'=>'busy']];
    $lock=null;try {
        if (!Module::enabled('site-diagnostics')) return ['more'=>false,'result'=>['outcome'=>'disabled']];
        $lock=cms_diag_lock();$profiles=cms_diag_crawl_profiles();cms_diag_crawl_prune($profiles);$now=time();
        if ($only!==null) {
            $p=$profiles[$only]??null;if ($p===null||$revision===null||!hash_equals($p['revision'],$revision)||$p['run']===null||$p['run']['paused']) throw new DomainException('Diagnostic run changed or paused.');
            $candidates=[$p];
        } else {
            $candidates=array_values(array_filter($profiles,static fn($p)=>cms_diag_crawl_due($p,$now)));
            usort($candidates,static fn($a,$b)=>($a['run']['touched']??$a['last_finished']??0)<=>($b['run']['touched']??$b['last_finished']??0)?:strcmp($a['origin'],$b['origin']));
        }
        if (!$candidates) return ['more'=>false,'result'=>['outcome'=>'idle']];
        $p=$candidates[0];$origin=$p['origin'];
        $stamp=cms_transaction($db,static fn(PDO $db)=>cms_diag_crawl_stamp($db,$origin));
        if ($p['run']===null) {
            if ($stamp===null) {$p['last_finished']=$now;cms_diag_crawl_save($p);return ['more'=>false,'result'=>['outcome'=>'origin-unavailable']];}
            $p=cms_diag_crawl_start($db,$p,$now);
        }
        $r=$p['run'];$dir=cms_diag_crawl_work($r['id']);
        if ($r['phase']!=='finish'&&($stamp===null||!hash_equals($r['stamp'],$stamp))) {
            $r['phase']='finish';$r['outcome']=$stamp===null?'origin-unavailable':'catalog-changed';$p['run']=$r;cms_diag_crawl_save($p);
        }
        if ($r['phase']==='finish') {cms_diag_crawl_finish($p);return ['more'=>count($candidates)>1,'result'=>['outcome'=>$r['outcome']]];}
        return cms_diag_crawl_step($p,count($candidates)>1,$request);
    } finally {if (is_resource($lock)) fclose($lock);fclose($guard);}
}

// Internal step on a validated, locked profile. The scheduler owns selection,
// active module checks and catalogue stamp; this function never opens SQLite.
function cms_diag_crawl_step(array $p,bool $otherDue,?callable $request=null): array {
    $r=$p['run'];$origin=$p['origin'];$dir=cms_diag_crawl_work($r['id']);
    if ($r['phase']==='pages'&&$r['page_done']===$r['page_total']) {
        $r['link_total']=cms_diag_crawl_link_plan($dir,$r['page_done']);$r['phase']='links';$r['offset']=0;
    }
    if ($r['phase']==='links'&&$r['link_done']===$r['link_total']) {
        $r['phase']='finish';$p['run']=$r;cms_diag_crawl_save($p);cms_diag_crawl_finish($p);
        return ['more'=>$otherDue,'result'=>['outcome'=>'complete']];
    }
    $phase=$r['phase'];$key=$phase==='pages'?'page_done':'link_done';
    [$item,$next]=cms_diag_crawl_read_plan($dir,$phase,$r['offset']);$path=cms_diag_crawl_result_path($dir,$phase,$r[$key]);
    $known=static fn(string $url)=>cms_diag_crawl_known($dir,$url);
    if (is_file($path)) {
        $row=sps_storage_json_read($path);
        if (($row['url']??null)!==$item['url']||($row['kind']??null)!==$item['kind']) throw new RuntimeException('Diagnostic checkpoint mismatch.');
    } else {
        $kind=$item['kind'];$url=$item['url'];
        if (!in_array($kind,['link','image','asset'],true)&&cms_security_origin($url,true)!==$origin) throw new RuntimeException('Foreign document target.');
        if (cms_security_origin($url,true)!==$origin&&!$p['external']) throw new RuntimeException('External link check not enabled.');
        $probe=cms_diag_http_probe($url,in_array($kind,['link','image','asset'],true)?'HEAD':'GET',$known,$request);
        $row=cms_diag_document_facts($probe,$kind,$known,$p['external'])+['checked_at'=>time()];sps_storage_json_write($path,$row);
    }
    ++$r[$key];$r['offset']=$next;$r['touched']=time();$p['run']=$r;cms_diag_crawl_save($p);
    return ['more'=>true,'result'=>['outcome'=>'progress','pages'=>$r['page_done'],'links'=>$r['link_done']]];
}
