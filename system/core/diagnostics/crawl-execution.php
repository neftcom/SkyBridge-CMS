<?php
// Internal companion of crawl.php; loaded by its existing entry.
function cms_diag_crawl_start(PDO $db,array $p,int $now): array {
    if ($db->inTransaction()||$p['run']!==null) throw new DomainException('Diagnostic run already active.');
    $id=bin2hex(random_bytes(16));$dir=cms_diag_crawl_work($id);
    if (!mkdir($dir,0700)) throw new RuntimeException('Cannot create diagnostic work area.');
    try {
        $meta=cms_transaction($db,static function(PDO $db) use($p,$dir): array {
            $origin=$p['origin'];$stamp=cms_diag_crawl_stamp($db,$origin);
            if ($stamp===null) throw new DomainException('Diagnostic origin unavailable.');
            $meta=cms_with_public_host($db,$origin,static function(PDO $db) use($p,$dir,$origin): array {
                return cms_diag_crawl_catalogue_plan($dir,cms_public_address_rows(),$origin,$p['scope'],
                    cms_module_public_route_owner('/sitemap.xml')!==null);
            });
            return ['stamp'=>$stamp]+$meta;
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
