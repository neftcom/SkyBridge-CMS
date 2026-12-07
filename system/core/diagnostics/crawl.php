<?php
require_once __DIR__.'/crawl-execution.php';
require_once __DIR__.'/crawl-report.php';
require_once __DIR__.'/crawl-scheduler.php';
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
// Consume the shared core catalogue once, inside the caller's host/read
// snapshot. The work directory is private and newly created for this run.
// Known URL receipts also deduplicate the plan without an in-memory copy.
function cms_diag_crawl_catalogue_plan(string $dir,iterable $rows,string $origin,string $scope,bool $sitemap): array {
    $omitted=0;$pages=0;
    $items=(static function()use($dir,$rows,$origin,$scope,$sitemap,&$omitted,&$pages): iterable {
        $robots=$origin.'/robots.txt';$map=$origin.'/sitemap.xml';
        foreach($rows as $row) {
            $url=$row['url']??null;
            if(!is_string($url)||cms_diag_url($url,$origin,true)!==$url||cms_security_origin($url,true)!==$origin) {++$omitted;continue;}
            if(!cms_diag_crawl_in_scope($url,$scope)||$url===$robots||($sitemap&&$url===$map)) continue;
            if(cms_diag_crawl_known($dir,$url)) continue;
            sps_storage_atomic($dir.'/known-'.hash('sha256',$url),$url);
            ++$pages;yield ['url'=>$url,'kind'=>'page'];
        }
        foreach([$robots=>'robots',...($sitemap?[$map=>'sitemap']:[])] as $url=>$kind) {
            sps_storage_atomic($dir.'/known-'.hash('sha256',$url),$url);
            yield ['url'=>$url,'kind'=>$kind];
        }
    })();
    $total=cms_diag_crawl_write_plan($dir,'pages',$items);
    return ['page_total'=>$total,'omitted'=>$omitted,'catalog_pages'=>$pages];
}
