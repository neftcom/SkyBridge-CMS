<?php
// Conservative cross-source identities. Do not equate different editions by approximate title.
function sps_digest_canonical_url(string $raw): string {
    $p=parse_url(trim(html_entity_decode($raw,ENT_QUOTES|ENT_HTML5,'UTF-8')));
    if (!is_array($p) || !in_array(strtolower($p['scheme'] ?? ''),['http','https'],true)
        || empty($p['host']) || isset($p['user']) || isset($p['pass'])) return '';
    $path=$p['path'] ?? '/';$query=[];
    foreach (explode('&',$p['query'] ?? '') as $part) {
        if ($part==='') continue;
        $name=strtolower(rawurldecode(explode('=',$part,2)[0]));
        if (str_starts_with($name,'utm_') || in_array($name,['fbclid','gclid','yclid','mc_cid','mc_eid'],true)) continue;
        $query[]=$part;
    }
    sort($query,SORT_STRING);
    if (rtrim($path,'/')==='' && !$query) return '';
    return 'url:'.strtolower($p['host']).(isset($p['port']) && !in_array($p['port'],[80,443],true)?':'.$p['port']:'')
        .rtrim($path,'/').($query?'?'.implode('&',$query):'');
}
function sps_digest_identity_fold(string $text): string {
    // Frozen receipt identity algorithm; never change existing durable hash keys.
    static $map=null;
    $map ??= array_combine(preg_split('//u','АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯёІЎÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖØÙÚÛÜÝÞŸŒŠŽ',-1,PREG_SPLIT_NO_EMPTY),
        preg_split('//u','абвгдеежзийклмнопрстуфхцчшщъыьэюяеіўàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿœšž',-1,PREG_SPLIT_NO_EMPTY));
    return strtolower(strtr($text,$map));
}
function sps_digest_normalized(string $text): string {
    return trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',sps_digest_identity_fold(html_entity_decode(strip_tags($text),ENT_QUOTES|ENT_HTML5,'UTF-8'))) ?? '');
}
function sps_digest_fingerprints(array $item): array {
    if (($item['kind'] ?? '')==='event') return [];
    $keys=[];$url=sps_digest_canonical_url((string)($item['url'] ?? ''));
    if ($url!=='') $keys[]=$url;
    $stable=function_exists('sps_digest_document_identity')?sps_digest_document_identity((string)($item['url'] ?? '')):'';
    // Different official document IDs can be separate acts or amendments even with identical headings.
    if ($stable!=='' && preg_match('/^(?:pravo|regulation|standard|minstroy):/',$stable)) return $keys;
    $title=sps_digest_normalized((string)($item['title'] ?? ''));$date=(string)($item['date'] ?? '');
    if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/D',$date,$m)) $date=$m[3].'-'.$m[2].'-'.$m[1];
    $words=preg_match_all('/[\p{L}\p{N}]+/u',$title);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date) && $words>=6 && strlen($title)>=40)
        $keys[]='title-date:'.hash('sha256',$title."\0".$date);
    // A short title cannot produce a text fingerprint. Avoid normalizing
    // an arbitrarily large body when the unchanged eligibility rule fails.
    if($words>=4) {
        $body=sps_digest_normalized((string)($item['source_text'] ?? ''));
        if(strlen($body)>=300) $keys[]='text:'.hash('sha256',$title."\0".$body."\0".$date);
    }
    return $keys;
}
// Rank/identity calculation is shared by the small in-memory fixture and
// the paged storage reader. Body text is never kept in the duplicate index.
function sps_digest_duplicate_key(array $item,bool $published,?array $state=null,?bool $filtered=null,?array $keys=null): array {
    return ['rank'=>$published?0:(!empty($item['dismissed'])?1:($state!==null&&($filtered??(sps_digest_filter_issue($item,$state)!==null))?3:2)),
        'added'=>(int)($item['added']??0),'keys'=>$keys??sps_digest_import_keys($item)];
}
function sps_digest_duplicate_map(array $index,array $archive=[]): array {
    $ids=array_keys($index);
    usort($ids,static fn($a,$b)=>($index[$a]['rank']<=>$index[$b]['rank'])?:($index[$a]['added']<=>$index[$b]['added'])?:strcmp($a,$b));
    $seen=[];$out=[];
    foreach($ids as $id) {
        $row=$index[$id];
        if($row['rank']!==0) foreach($row['keys'] as $key) if(isset($archive[$key])||isset($seen[$key])) {$out[$id]=true;break;}
        foreach($row['keys'] as $key) $seen[$key]=true;
    }
    return $out;
}
function sps_digest_duplicate_ids(array $items,array $published,array $archive=[],?array $state=null): array {
    $index=[];foreach($items as $id=>$item) $index[$id]=sps_digest_duplicate_key($item,isset($published[$id]),$state);
    return sps_digest_duplicate_map($index,$archive);
}
function sps_digest_blocked(array $state,array $receipts): array {
    $blocked=sps_digest_duplicate_ids($state['items'],$receipts,[],$state);
    $aliases=sps_digest_receipt_aliases(null,sps_digest_alias_hashes($state['items']));
    foreach($state['items'] as $id=>$item)
        if (!isset($receipts[$id])&&sps_digest_alias_receipt($item,$aliases)) $blocked[$id]=true;
    return $blocked;
}
// Caller holds one coherent read/write snapshot. Batch exact receipt/alias
// reads using their existing primary keys, not a second index or ledger.
function sps_digest_queue_context(PDO $db,array $head,?callable $observe=null): array {
    $index=[];$published=[];$aliased=[];$batch=[];
    $collect=static function()use($db,$head,$observe,&$batch,&$index,&$published,&$aliased): void {
        $receipts=sps_digest_receipts($db,array_keys($batch));
        $itemHashes=[];$hashes=[];
        foreach($batch as $id=>$item) {
            $done=isset($receipts[$id]);if($done) $published[$id]=true;
            $issue=$done||!empty($item['dismissed'])?null:sps_digest_filter_issue($item,$head);
            $strong=sps_digest_strong_keys($item);
            $keys=array_values(array_unique(array_merge($strong,sps_digest_fingerprints($item))));
            $index[$id]=sps_digest_duplicate_key($item,$done,$head,$issue!==null,$keys);
            // Strong keys serve both live duplicates and durable receipts.
            // Hash once, never change the receipt identity algorithm.
            if(!$done) foreach($strong as $key) {
                $hash=cms_content_import_alias_hash($key);
                $itemHashes[$id][]=$hash;$hashes[$hash]=true;
            }
            if($observe!==null) $observe($id,$item,$done,$issue);
        }
        $aliases=sps_digest_receipt_aliases($db,array_keys($hashes));
        foreach($itemHashes as $id=>$keys) foreach($keys as $hash)
            if(isset($aliases[$hash])) {$aliased[$id]=true;break;}
        $batch=[];
    };
    foreach(sps_digest_items($db,$head) as $id=>$item) {$batch[$id]=$item;if(count($batch)>=128) $collect();}
    if($batch) $collect();
    return ['receipts'=>$published,'blocked'=>sps_digest_duplicate_map($index)+$aliased];
}
