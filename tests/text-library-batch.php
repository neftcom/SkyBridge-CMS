<?php
// SPDX-License-Identifier: MIT
// Native SQL budget and exact scalar equivalence; optional Python bridge is
// diagnostic only, never evidence for native qualification.
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require_once DR.'/modules/text-library/browse.php';
trait LibraryReadCounter {
    public int $reads=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if(preg_match('/^\s*(SELECT|WITH)\b/i',$query)) ++$this->reads;
        return parent::prepare($query,$options);
    }
}
if(($argv[1]??'')==='--bridge') {
    require __DIR__.'/sqlite-bridge.php';
    class LibraryReadPDO extends CmsFixturePDO {use LibraryReadCounter;}
    $db=new LibraryReadPDO();
} else {
    class LibraryReadPDO extends PDO {use LibraryReadCounter;}
    $db=new LibraryReadPDO('sqlite::memory:',null,null,cms_database_pdo_options());
    $db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');
    CmsDatabaseConnections::remember($db,cms_database_adapter('sqlite'));
    foreach(cms_core_base_sql() as $sql) $db->exec($sql);
}
foreach(cms_module_ddl(file_get_contents(DR.'/modules/text-library/schema.sql'),'mod_text_library__') as $sql) $db->exec($sql);
$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true,'locale'=>null,'home_uid'=>''];
$n=0;
function lb_check(bool $ok,string $label): void {global $n;if(!$ok) throw new LogicException($label);++$n;}
function lb_material(PDO $db,string $title,bool $public=true): array {
    $id=cms_content_insert_object($db,'fixture',null,['title'=>$title,'summary'=>'<p>Summary</p>','body'=>'Fixture body','locale'=>'en','state'=>'published']);
    $uid=bin2hex(random_bytes(16));
    cms_page_store_inside($db,$uid,0,['slug'=>'source-'.$uid,'name'=>'','title'=>'','access'=>$public?1:2,'published'=>1,'sitemap'=>1,'modified'=>1],true);
    cms_query($db,'INSERT INTO core_content_pages(page_uid,entry_id) VALUES(?,?)',[$uid,$id]);
    return [$id,$uid];
}
function lb_edition(PDO $db,int $work,string $title,string $state='published'): int {
    return cms_insert_id($db,'INSERT INTO mod_text_library__editions(work_id,title,language,kind,bibliography,license,attribution,evidence,state,reviewed_at) VALUES(?,?,?,?,?,?,?,?,?,?)',
        [$work,$title,'en','original','fixture','fixture','fixture','PRIVATE',$state,$state==='draft'?null:2]);
}
function lb_section(PDO $db,int $ed,?int $parent,int $position,?string $entry,?int $rev): int {
    $label='S'.$position.($parent??'root');
    return cms_insert_id($db,'INSERT INTO mod_text_library__sections(edition_id,parent_id,position,reference,label,entry_id,entry_revision) VALUES(?,?,?,?,?,?,?)',[$ed,$parent,$position,$label,$label,$entry,$rev]);
}
// Independent former scalar projection, not the new batching helper.
function lb_scalar_catalog(PDO $db,string $collection): array {
    $out=[];
    foreach(cms_query($db,'SELECT w.* FROM mod_text_library__works w JOIN core_content_entries e ON e.entry_id=w.entry_id WHERE w.collection=? ORDER BY e.title,w.id',[$collection]) as $w)
        if($m=mod_text_library__work_model($db,$w)) $out[]=$m;
    return $out;
}
function lb_scalar_discovery(PDO $db,string $collection): array {
    $out=[];
    foreach(cms_query($db,'SELECT * FROM mod_text_library__works WHERE collection=? ORDER BY id',[$collection]) as $w) {
        $source=mod_text_library__public_source($db,$w);if($source===null) continue;
        $wid=(int)$w['id'];$modified=(int)$source['source']['updated_at'];
        $eds=cms_query($db,"SELECT * FROM mod_text_library__editions WHERE work_id=? AND state='published' ORDER BY id",[$wid])->fetchAll();
        if(!$eds) continue;
        $latest=$modified;foreach($eds as $e) $latest=max($latest,(int)$e['reviewed_at']);
        $out[]=['kind'=>'text-library.work','title'=>$source['source']['title'],'modified'=>$latest,'params'=>['tlw'=>$wid]];
        foreach($eds as $e) {
            $eid=(int)$e['id'];$stamp=max($modified,(int)$e['reviewed_at']);$cache=[];
            $out[]=['kind'=>'text-library.edition','title'=>$e['title'],'modified'=>$stamp,'params'=>['tlw'=>$wid,'tle'=>$eid]];
            foreach(cms_query($db,'SELECT * FROM mod_text_library__sections WHERE edition_id=? ORDER BY id',[$eid]) as $s)
                if(mod_text_library__visible_path($db,$s,$cache)!==null)
                    $out[]=['kind'=>'text-library.section','title'=>$e['title'].' · '.$s['label'],'modified'=>$stamp,'params'=>['tlw'=>$wid,'tle'=>$eid,'tls'=>(int)$s['id']]];
        }
    }
    return $out;
}
function lb_catalog(PDO $db,string $collection,int $page=1): array {
    return mod_text_library__browse($db,['collection'=>$collection,'number'=>$page,'size'=>20]);
}
function lb_discovery(PDO $db,string $collection,string $kind='all'): array {
    return iterator_to_array(mod_text_library__discovery_rows($db,['config'=>['collection'=>$collection]],$kind),false);
}
$fixtures=cms_transaction($db,function(PDO $db): array {
    cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('fixture','Fixture')");
    $out=[];
    foreach([1,20,100,257] as $count) {
        $collection='batch-'.$count;
        for($i=0;$i<$count;++$i) {
            [$id,$uid]=lb_material($db,sprintf('Work %04d',$count-$i));
            $w=cms_insert_id($db,"INSERT INTO mod_text_library__works(entry_id,entry_revision,kind,collection) VALUES(?,1,'book',?)",[$id,$collection]);
            $e=lb_edition($db,$w,'Edition '.$i);
            [$source,$page]=lb_material($db,'Leaf '.$i);
            $s=lb_section($db,$e,null,1,$source,1);
            $out[$count][]=compact('id','uid','w','e','s','source','page');
        }
    }
    return $out;
});
foreach($fixtures as $count=>$rows) cms_transaction($db,function(PDO $db)use($count): void {
    $c='batch-'.$count;$db->reads=0;$old=lb_scalar_catalog($db,$c);$before=$db->reads;
    $db->reads=0;$page=lb_catalog($db,$c);$after=$db->reads;
    $expected=mod_text_library__page($old,1,20);
    lb_check($page['works']===$expected['items']&&$page['pages']===$expected['pages'],'catalogue exact window');
    lb_check(count($old)===$count&&$after===1+2*(int)ceil($count/128),'catalogue bounded read budget');
    $fixture=$old[0]['id'];$w=mod_text_library__row($db,'work',$fixture);
    $full=mod_text_library__public_source($db,$w);
    $meta=mod_text_library__public_sources($db,[$w],true)[mod_text_library__source_key($w)];
    lb_check(array_keys($meta['source'])===['entry_id','revision','title','summary','updated_at']&&
        $meta['source']===array_replace($meta['source'],array_intersect_key($full['source'],$meta['source']))&&$meta['location']===$full['location'],
        'Metadata projection omits body and preserves exact source identity');
    $far=lb_catalog($db,$c,999);$expected=mod_text_library__page($old,999,20);
    lb_check($far['works']===$expected['items']&&$far['number']===$expected['number']&&$far['pages']===$expected['pages'],'out of range exact window');
    $db->reads=0;$scalar=lb_scalar_discovery($db,$c);$scalarReads=$db->reads;
    $db->reads=0;$all=lb_discovery($db,$c);$allReads=$db->reads;
    lb_check($all===$scalar&&count($all)===3*$count,'exact discovery order and metadata');
    lb_check($allReads===1+6*(int)ceil($count/128),'discovery bounded read budget');
    $db->reads=0;$works=lb_discovery($db,$c,'text-library.work');$workReads=$db->reads;
    lb_check($works===array_values(array_filter($all,static fn($r)=>$r['kind']==='text-library.work'))&&$workReads===$after,'work-only budget');
    echo json_encode(['works'=>$count,'catalog_old'=>$before,'catalog_new'=>$after,'discovery_old'=>$scalarReads,'discovery_new'=>$allReads,'work_new'=>$workReads],JSON_THROW_ON_ERROR).PHP_EOL;
});
// Revoked page, stale work revision, hidden parent, additional edition,
// repeated source and deleted material with retained revision. No state may
// persist in a cache across the next snapshot.
$c='batch-20';[$first,$second,$third,$fourth]=$fixtures[20];
cms_transaction($db,function(PDO $db)use($first,$second,$third,$fourth): void {
    cms_query($db,'UPDATE core_pages SET access=2 WHERE uid=?',[$first['uid']]);
    cms_query($db,'UPDATE core_content_entries SET revision=revision+1 WHERE entry_id=?',[$second['id']]);
    cms_query($db,'UPDATE core_pages SET published=0 WHERE uid=?',[$third['page']]);
    lb_section($db,$third['e'],$third['s'],1,$fourth['source'],1);
    $other=lb_edition($db,$fourth['w'],'Second edition');
    lb_section($db,$other,null,1,$fourth['source'],1);
    lb_section($db,$other,null,2,null,1);
    lb_edition($db,$fourth['w'],'Draft edition','draft');
});
cms_transaction($db,function(PDO $db)use($c,$first,$second,$third): void {
    $scalar=lb_scalar_discovery($db,$c);$all=lb_discovery($db,$c);
    lb_check($all===$scalar,'mixed exact live visibility');
    foreach(['text-library.work','text-library.edition','text-library.section'] as $kind)
        lb_check(lb_discovery($db,$c,$kind)===array_values(array_filter($scalar,static fn($r)=>$r['kind']===$kind)),'kind exact '.$kind);
    lb_check(count(lb_catalog($db,$c)['works'])===18,'revoked and stale works hidden');
    lb_check(!array_filter($all,static fn($r)=>($r['params']['tls']??null)===$third['s']),'revoked parent hidden');
});
cms_transaction($db,function(PDO $db)use($first,$second,$third): void {
    cms_query($db,'UPDATE core_pages SET access=1 WHERE uid=?',[$first['uid']]);
    cms_query($db,'UPDATE mod_text_library__works SET entry_revision=2 WHERE id=?',[$second['w']]);
    cms_query($db,'UPDATE core_pages SET published=1 WHERE uid=?',[$third['page']]);
});
cms_transaction($db,function(PDO $db)use($c): void {
    lb_check(lb_discovery($db,$c)===lb_scalar_discovery($db,$c),'restored grants evaluated again');
    lb_check(count(lb_catalog($db,$c)['works'])===20,'no stale negative cache');
});
lb_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'fixture foreign keys');
echo "PASS: $n library batch, exact projection, query budget and live visibility checks.\n";
