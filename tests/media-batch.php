<?php
require_once __DIR__.'/document-fixture.php';
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);define('DR',sys_get_temp_dir().'/cms-media-batch-'.bin2hex(random_bytes(12)));
mkdir(DR,0700);
register_shutdown_function(static function() {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e)
        $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir(DR);
});
function mb_copy(string $from,string $to): void {
    mkdir($to,0700,true);
    foreach(new FilesystemIterator($from,FilesystemIterator::SKIP_DOTS) as $e) {
        if ($e->isLink()) throw new LogicException('Unexpected fixture symlink.');
        $dest=$to.'/'.$e->getFilename();
        if ($e->isDir()) mb_copy($e->getPathname(),$dest);
        elseif(!copy($e->getPathname(),$dest)) throw new RuntimeException('Fixture copy failed.');
    }
}
foreach(['system','modules','templates'] as $name) mb_copy($source.'/'.$name,DR.'/'.$name);
mkdir(DR.'/data/config',0700,true);
foreach(['fixture-scope','fixture-catalog'] as $module) {
    $dir=DR.'/modules/'.$module;mkdir($dir,0700);$catalog=$module==='fixture-catalog';
    $cap=['api'=>1,'source'=>$catalog?'catalog':'scope'];
    if ($catalog) $cap['records']=['z_{id}.dat','a_{id}.dat','missing_{id}.dat'];
    file_put_contents($dir.'/module.json',json_encode(['id'=>$module,'api'=>1,'schema_version'=>1,'storage'=>$catalog?'records':'sql',
        'requires'=>[],'title'=>$module,'description'=>'Media fixture','group'=>'materials','block'=>true,'uses'=>['files'],'capabilities'=>['media'=>$cap]],JSON_THROW_ON_ERROR));
    file_put_contents($dir.'/block.php','<?php return [];');
    if ($catalog) file_put_contents($dir.'/media.php', <<<'PROVIDER'
<?php
return static function(array $snapshot,bool $rendered): array {
    $out=[];if (!$snapshot['row']) return $out;
    foreach($snapshot['records'] as $record) {
        $path=$record['payload'];$out[$path]=['path'=>$path,'public'=>$rendered&&($snapshot['row'][1]??'')==='published'];
    }
    return $out;
};
PROVIDER
    );
    else file_put_contents($dir.'/schema.sql','CREATE TABLE mod_fixture_scope__items(id INTEGER PRIMARY KEY);');
}
require DR.'/system/core/page-media.php';
require_once DR.'/system/core/media-catalog.php';
require_once DR.'/system/core/site-section-routes.php';
require_once DR.'/system/core/access.php';
trait MediaBatchCounter {
    public int $reads=0,$writes=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (preg_match('/^\s*(SELECT|WITH)\b/i',$query)) ++$this->reads;
        elseif (preg_match('/^\s*(INSERT|UPDATE|DELETE)\b/i',$query)) ++$this->writes;
        return parent::prepare($query,$options);
    }
    public function resetCounts(): void {$this->reads=$this->writes=0;}
}
if (($argv[1]??'')==='--bridge') {
    require __DIR__.'/sqlite-bridge.php';class MediaBatchPDO extends CmsFixturePDO {use MediaBatchCounter;public function quote(string $string,int $type=PDO::PARAM_STR): string|false {return "'".str_replace("'","''",$string)."'";}}$db=new MediaBatchPDO();
} else {
    class MediaBatchPDO extends PDO {use MediaBatchCounter;}
    $db=new MediaBatchPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');foreach(cms_core_base_sql() as $sql) $db->exec($sql);
}
$n=0;function mb_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function mb_page(PDO $db,int $i,array $record,int $access=1,int $published=1): string {
    $uid=sprintf('%032x',$i);$body=json_encode($record,JSON_THROW_ON_ERROR);
    cms_fixture_document_insert($db,'INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,\'\',\'\',?,?,1,0,1,?)',[$uid,'fixture-'.$i,$access,$published,$body]);
    cms_page_media_sync($db,$uid,$body);return $uid;
}
// The previous authored-page branch: two per-page reads in addition to
// the shared claim, candidate and module-state reads. Test-only reference.
function mb_previous_pages(PDO $db,array $relatives): array {
    return cms_transaction($db,static function(PDO $db) use($relatives): array {
        $urls=array_map('cms_media_url',$relatives);$marks=[];$pagePaths=[];cms_media_module_state($db);
        foreach(array_chunk($urls,400) as $chunk) {
            $in=implode(',',array_fill(0,count($chunk),'?'));
            foreach(cms_query($db,"SELECT path FROM core_media_claims WHERE path IN ($in)",$chunk) as $row) $marks[$row['path']]=false;
            $sql="SELECT r.scope_key,r.path FROM core_media_references r JOIN core_pages p ON r.module_id='@page' AND p.uid=r.scope_key AND r.record_key=p.uid
                WHERE r.public=1 AND r.path IN ($in) AND p.access=1 AND p.published=1 AND p.module='no/module' AND ".cms_site_section_active_sql('p',false);
            foreach(cms_query($db,$sql,$chunk) as $row) {
                $path=$row['path'];$uid=$row['scope_key'];if ($marks[$path]??false) continue;
                if (!cms_content_page_scope_allowed($db,$uid)) continue;
                $pagePaths[$uid]??=cms_page_media_public_paths(cms_query($db,'SELECT body_json FROM core_page_document_rows WHERE uid=?',[$uid])->fetchColumn(),DR);
                if (isset($pagePaths[$uid][$path])) $marks[$path]=true;
            }
        }
        return $marks;
    });
}
$files=[];$last=0;$measure=[];
foreach([1,20,100,401] as $count) {
    cms_transaction($db,static function(PDO $db) use($last,$count,&$files): void {
        for($i=$last+1;$i<=$count;++$i) {$file='page-'.$i.'.pdf';$files[]=$file;mb_page($db,$i,sps_article_empty('<a href="/files/'.$file.'">file</a>'));}
    });$last=$count;
    $db->resetCounts();$old=mb_previous_pages($db,$files);$before=$db->reads;
    $db->resetCounts();$new=cms_media_marks(DR,$files,$db);$after=$db->reads;
    mb_check($old===$new&&count(array_filter($new))===$count,'authored page projection');
    mb_check($before===2*$count+2*(int)ceil($count/400)+1&&$after===2*(int)ceil($count/400)+1,'authored page read budget');
    $measure[]="$count:$before->$after";
}
$uid=sprintf('%032x',1);
cms_query($db,'UPDATE core_pages SET published=0 WHERE uid=?',[$uid]);mb_check(cms_media_marks(DR,['page-1.pdf'],$db)===['/files/page-1.pdf'=>false],'unpublished page');
cms_query($db,'UPDATE core_pages SET published=1 WHERE uid=?',[$uid]);cms_query($db,'UPDATE core_content_documents SET body=? WHERE subject=?',[json_encode(sps_article_empty(),JSON_THROW_ON_ERROR),$uid]);
mb_check(cms_media_marks(DR,['page-1.pdf'],$db)===['/files/page-1.pdf'=>false],'stale reference cannot publish');
mb_check(cms_media_marks(DR,['missing.pdf'],$db)===[],'unclaimed path remains unclaimed');
$record=array_replace(sps_article_empty('<a href="/files/inactive.pdf">source</a>'),['page_view'=>'tabs','page_tabs'=>[
    ['uid'=>str_repeat('c',32),'id'=>'tab-one','title'=>'Tab','html'=>'<a href="/files/active.pdf">active</a>','blocks'=>[],'appearance'=>'standard']]]);
$tab=cms_transaction($db,fn(PDO $db)=>mb_page($db,500,$record));
mb_check(cms_media_marks(DR,['active.pdf','inactive.pdf'],$db)===['/files/active.pdf'=>true,'/files/inactive.pdf'=>false],'active authored tab');
// Page-level session and live material-scope permissions are independent.
cms_access_initialize($db);
cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'member','member@example.test','fixture',1,1)");
cms_query($db,"INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES('site',1,'members')");
cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('private','Private')");
cms_query($db,"INSERT INTO core_content_sets(set_key,title,kind) VALUES('private','Private','catalog')");
cms_query($db,"UPDATE core_content_access SET visibility='assigned' WHERE type_key='private'");
$restricted=cms_transaction($db,fn(PDO $db)=>mb_page($db,501,sps_article_empty('<a href="/files/private.pdf">private</a>'),2));
cms_query($db,"INSERT INTO core_page_blocks(id,page_uid,module_id,position,config_json) VALUES(501,?,'@content',0,?)",[$restricted,'{"type":"private","set":"private","view":"list"}']);
cms_query($db,"INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,route_path) VALUES(?,501,'news','private','private','/fixture-private')",[$restricted]);
$token=str_repeat('a',64);$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true];$_COOKIE['__Host-cms_user']=$token;
cms_query($db,'INSERT INTO core_user_sessions VALUES(?,?,?,?)',[hash('sha256',$token),1,'https://example.test',time()+300]);
mb_check(!cms_media_marks(DR,['private.pdf'],$db,true)['/files/private.pdf'],'type scope denies signed-in user');
cms_query($db,"INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','private','account',1,'reader')");
mb_check(cms_media_marks(DR,['private.pdf'],$db,true)['/files/private.pdf'],'live type scope permits signed-in user');
mb_check(!cms_media_marks(DR,['private.pdf'],$db,false)['/files/private.pdf'],'public read never inherits session');
$GLOBALS['cms_host']['origin']='https://other.example.test';mb_check(!cms_media_marks(DR,['private.pdf'],$db,true)['/files/private.pdf'],'cross-origin session rejected');
$GLOBALS['cms_host']['origin']='https://example.test';cms_query($db,'UPDATE core_page_blocks SET enabled=0 WHERE id=501');
mb_check(!cms_media_marks(DR,['private.pdf'],$db,true)['/files/private.pdf'],'disabled managed placement revokes media');
cms_transaction($db,static function(PDO $db): void {
    cms_media_owner_replace_inside($db,'@branding','catalog','site',['logo'=>['path'=>'/files/logo.png','public'=>true],'old'=>['path'=>'/files/old.png','public'=>true]]);
    cms_query($db,"UPDATE core_site_branding SET logo_path='/files/logo.png'");
});
mb_check(cms_media_marks(DR,['logo.png','old.png'],$db)===['/files/logo.png'=>true,'/files/old.png'=>false],'live branding only');
cms_query($db,"UPDATE core_site_branding SET logo_path=''");mb_check(!cms_media_marks(DR,['logo.png'],$db)['/files/logo.png'],'cleared branding revokes claim');
// Extension media ownership uses real package discovery, receipt checks and
// live scope placement; catalog output must still verify provider content.
cms_transaction($db,static function(PDO $db): void {
    foreach(['fixture-scope','fixture-catalog'] as $id) cms_module_prepare_one($db,cms_module_package($id),false);
    cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('core','module-state.dat','json',?,1)",['{"fixture-scope":true,"fixture-catalog":true}']);
    foreach([['fixture-scope','scope-a','scope.pdf'],['fixture-scope','catalog','scope-catalog.pdf'],['fixture-catalog','catalog','z.pdf'],['fixture-catalog','catalog','stale.pdf'],['fixture-catalog','scope-a','outside.pdf']] as [$id,$scope,$file])
        cms_media_owner_replace_inside($db,$id,$scope,$id==='fixture-catalog'?'record':$file,['file:'.$file=>['path'=>'/files/'.$file,'public'=>true]]+($id==='fixture-catalog'&&$scope==='catalog'?['current'=>['path'=>'/files/z.pdf','public'=>true]]:[]));
    cms_query($db,"INSERT INTO mod_fixture_catalog__records(space,record_key,format,payload,updated_at) VALUES('module:fixture-catalog','list.dat','rows','',1),('module:fixture-catalog','a_record.dat','text','/files/a.pdf',1),('module:fixture-catalog','z_record.dat','text','/files/z.pdf',1)");
    cms_query($db,"INSERT INTO mod_fixture_catalog__record_rows VALUES('module:fixture-catalog','list.dat','record',0,?)",['["record","published"]']);
});
$modulePage=cms_transaction($db,fn(PDO $db)=>mb_page($db,502,sps_article_empty()));
foreach([['fixture-scope','scope-a'],['fixture-catalog','catalog'],['fixture-catalog','scope-a']] as $pos=>[$id,$scope])
    cms_query($db,'INSERT INTO core_page_blocks(page_uid,module_id,scope_key,position) VALUES(?,?,?,?)',[$modulePage,$id,$scope,$pos]);
$moduleFiles=['scope.pdf','scope-catalog.pdf','z.pdf','stale.pdf','outside.pdf'];
$expected=['/files/outside.pdf'=>false,'/files/scope-catalog.pdf'=>false,'/files/scope.pdf'=>true,'/files/stale.pdf'=>false,'/files/z.pdf'=>true];
mb_check(cms_media_marks(DR,$moduleFiles,$db)===$expected,'installed scoped/catalog owner and live provider');
$db->resetCounts();$snapshot=cms_media_catalog_snapshot($db,DR,'fixture-catalog','record');
mb_check(array_keys($snapshot['records'])===['z_record.dat','a_record.dat']&&$db->reads===3,'manifest order, missing record and grouped query');
// A real records module with many catalogue items. Both the individual and
// bulk readers use the same provider and preserve its exact projection.
$catalogIds=[];$catalogFiles=[];$catalogMeasure=[];$catalogWrites=[];
$previous=0;
foreach([1,20,100,401] as $count) {
    cms_transaction($db,static function(PDO $db) use($previous,$count,&$catalogIds,&$catalogFiles): void {
        $records=[];$rows=[];
        for($i=$previous+1;$i<=$count;++$i) {
            $id='bulk-'.$i;$file=$id.'.pdf';$catalogIds[]=$id;$catalogFiles[]=$file;
            $records[]=['module:fixture-catalog','z_'.$id.'.dat','text','/files/'.$file,1];
            $rows[]=['module:fixture-catalog','list.dat',$id,$i,json_encode([$id,'published'],JSON_THROW_ON_ERROR)];
        }
        cms_insert_batches($db,'INSERT INTO mod_fixture_catalog__records(space,record_key,format,payload,updated_at) VALUES',$records);
        cms_insert_batches($db,'INSERT INTO mod_fixture_catalog__record_rows(space,record_key,item_id,position,fields_json) VALUES',$rows);
    });$previous=$count;
    cms_transaction($db,static function(PDO $db) use($count,$catalogIds,$catalogFiles,&$catalogMeasure,&$catalogWrites): void {
        $db->resetCounts();$old=[];
        foreach($catalogIds as $id) $old[$id]=cms_media_catalog_refs($db,DR,'fixture-catalog',$id,true);
        $before=$db->reads;$db->resetCounts();$new=cms_media_catalog_refs_many($db,DR,'fixture-catalog',$catalogIds,true);$after=$db->reads;
        mb_check($new===$old&&count($new)===$count,'bulk provider projection');
        mb_check($before===3*$count&&$after===1+(int)ceil($count/400)+(int)ceil(3*$count/400),'bulk catalog budget');
        $catalogMeasure[]="$count:$before->$after";
        // Compare old per-owner orchestration against the common writer,
        // rolling back the former before measuring the same initial write.
    });
    $db->beginTransaction();$db->resetCounts();
    foreach($catalogIds as $id) cms_media_owner_replace_inside($db,'fixture-catalog','bulk-test',$id,cms_media_catalog_refs($db,DR,'fixture-catalog',$id,false));
    $before=$db->reads+$db->writes;$db->rollBack();
    $db->beginTransaction();$db->resetCounts();
    cms_media_owners_replace_inside($db,'fixture-catalog','bulk-test',cms_media_catalog_refs_many($db,DR,'fixture-catalog',$catalogIds,false));
    $after=$db->reads+$db->writes;
    mb_check($before===6*$count&&$after===1+2*(int)ceil($count/400)+(int)ceil(3*$count/400)+(int)ceil($count/800)+(int)ceil($count/133),'bulk catalog writer budget');
    $catalogWrites[]="$count:$before->$after";
    mb_check((int)cms_query($db,"SELECT count(*) FROM core_media_references WHERE module_id='fixture-catalog' AND scope_key='bulk-test'")->fetchColumn()===$count,'all owner rows persisted');
    $db->rollBack();
}
cms_transaction($db,static function(PDO $db) use($catalogIds,$catalogFiles): void {
    $a=['space'=>'module:fixture-catalog','key'=>'list.dat','site'=>DR];
    cms_media_catalog_changed($db,$a,$catalogIds);
    mb_check((int)cms_query($db,"SELECT count(*) FROM core_media_references WHERE module_id='fixture-catalog' AND scope_key='catalog' AND record_key LIKE 'bulk-%'")->fetchColumn()===401,'actual list-change writer');
    $db->resetCounts();cms_media_catalog_changed($db,$a,$catalogIds);
    mb_check($db->reads===9&&$db->writes===0,'unchanged catalogue does not write');
    // Published references are still checked against each live record/provider.
    cms_media_owners_replace_inside($db,'fixture-catalog','catalog',cms_media_catalog_refs_many($db,DR,'fixture-catalog',$catalogIds,true));
    $marks=cms_media_marks(DR,$catalogFiles,$db);mb_check(count(array_filter($marks))===401,'bulk live catalogue public marks');
    cms_media_owner_replace_inside($db,'fixture-catalog','outside-catalog',$catalogIds[0],['same'=>['path'=>'/files/other-scope.pdf','public'=>false]]);
    cms_media_owner_replace_inside($db,'@page','outside-catalog',$catalogIds[0],['same'=>['path'=>'/files/other-module.pdf','public'=>false]]);
    // Deliberately corrupt one row's item identity (valid JSON and SQL).
    cms_query($db,"UPDATE mod_fixture_catalog__record_rows SET fields_json=? WHERE item_id=?",['["bad-id","published"]',$catalogIds[400]]);
    ini_set('error_log',DR.'/media-errors.log');$db->resetCounts();
    $isolated=cms_media_catalog_refs_many($db,DR,'fixture-catalog',$catalogIds,true,true);
    mb_check(count($isolated)===400&&!isset($isolated[$catalogIds[400]])&&isset($isolated[$catalogIds[0]]),'invalid record isolated on public path');
    $marks=cms_media_marks(DR,[$catalogFiles[0],$catalogFiles[400]],$db);
    mb_check($marks['/files/'.$catalogFiles[0]]&&!$marks['/files/'.$catalogFiles[400]],'one invalid record does not publish or hide a healthy one');
    $db->resetCounts();try {cms_media_catalog_changed($db,$a,$catalogIds);throw new LogicException('Corrupt write accepted.');}
    catch(RuntimeException $e) {mb_check($db->writes===0,'strict writer validates all batches before mutation');}
    cms_query($db,"UPDATE mod_fixture_catalog__record_rows SET fields_json=? WHERE item_id=?",[json_encode([$catalogIds[400],'published'],JSON_THROW_ON_ERROR),$catalogIds[400]]);
    // Invalid last reference cannot partially replace earlier owners.
    $db->resetCounts();try {cms_media_owners_replace_inside($db,'fixture-catalog','catalog',[$catalogIds[0]=>[], $catalogIds[400]=>['bad'=>['path'=>'../unsafe','public'=>true]]]);throw new LogicException('Invalid reference accepted.');}
    catch(InvalidArgumentException $e) {mb_check($db->reads===0&&$db->writes===0,'all references validated before reading or writing');}
    $db->resetCounts();cms_media_owners_replace_inside($db,'fixture-catalog','catalog',array_fill_keys($catalogIds,[]));
    mb_check($db->reads===2&&$db->writes===2,'composite deletion across batches');
    mb_check((int)cms_query($db,"SELECT count(*) FROM core_media_references WHERE module_id='fixture-catalog' AND scope_key='catalog' AND record_key LIKE 'bulk-%'")->fetchColumn()===0,'only selected owners cleared');
    mb_check((int)cms_query($db,"SELECT count(*) FROM core_media_references WHERE scope_key='outside-catalog'")->fetchColumn()===2,'other scope and module remain');
    mb_check((int)cms_query($db,"SELECT count(*) FROM core_media_claims WHERE path LIKE '/files/bulk-%'")->fetchColumn()===401,'old claims remain protected');
    mb_check($db->inTransaction(),'outer transaction retained');
});
// Bounded logical reader reconstructs the record once, not once for size
// and again for content. Snapshot and UTF-8 byte budget are explicit.
require_once DR.'/system/storage/record-io.php';
cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('core','file-policy.json','json',?,1)",['{"fixture":"тест"}']);
$recordPath=DR.'/data/config/file-policy.json';$db->resetCounts();
$raw=sps_record_read_bytes($recordPath,false,$db,100);
mb_check($raw==='{"fixture":"тест"}'&&$db->reads===1,'one logical record read');
$db->resetCounts();try {sps_record_read_bytes($recordPath,false,$db,strlen($raw)-1);throw new LogicException('Record budget accepted.');}
catch(LengthException $e) {mb_check($db->reads===1,'byte budget checked on same read');}
cms_query($db,"UPDATE core_page_blocks SET enabled=0 WHERE module_id='fixture-catalog' AND scope_key='catalog'");
mb_check(!cms_media_marks(DR,['z.pdf'],$db)['/files/z.pdf'],'catalog needs its own live placement');
cms_query($db,"UPDATE core_page_blocks SET enabled=1 WHERE module_id='fixture-catalog'");
cms_query($db,"UPDATE core_module_migrations SET sha256=? WHERE module_id='fixture-scope'",[str_repeat('0',64)]);
$marks=cms_media_marks(DR,$moduleFiles,$db);mb_check(!$marks['/files/scope.pdf']&&$marks['/files/z.pdf'],'damaged receipt isolated');
cms_query($db,"UPDATE core_records SET payload=? WHERE space='core' AND record_key='module-state.dat'",['{"fixture-scope":true,"fixture-catalog":false}']);
mb_check(!cms_media_marks(DR,['z.pdf'],$db)['/files/z.pdf'],'disabled module revoked');
// The actual archived-material delete must use the single reference writer
// for root and replies while retaining historical claims and unrelated owners.
require_once DR.'/system/core/content.php';
$rootId='c-'.str_repeat('1',32);$replyId='c-'.str_repeat('2',32);$otherId='c-'.str_repeat('3',32);
cms_transaction($db,static function(PDO $db) use($rootId,$replyId,$otherId): void {
    cms_query($db,"INSERT INTO core_content_types(type_key,title,comments) VALUES('purge-fixture','Purge fixture',1)");
    foreach([$rootId,$otherId] as $entry) cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'purge-fixture','Root','','en','archived',0,1,1)",[$entry]);
    cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no) VALUES(?,'purge-fixture','','Reply','en','published',0,1,1,?,1)",[$replyId,$rootId]);
    cms_media_owners_replace_inside($db,'@content','catalog',[$rootId=>['asset'=>['path'=>'/files/purge-root.pdf','public'=>false]],$replyId=>['asset'=>['path'=>'/files/purge-reply.pdf','public'=>false]],$otherId=>['asset'=>['path'=>'/files/purge-other.pdf','public'=>false]]]);
});
mb_check(cms_content_delete($db,['entry_id'=>$rootId,'revision'=>1,'confirm_remove'=>'1'])==='purge-fixture','actual material deletion');
mb_check((int)cms_query($db,"SELECT count(*) FROM core_content_entries WHERE type_key='purge-fixture'")->fetchColumn()===1,'root and replies deleted');
mb_check((int)cms_query($db,"SELECT count(*) FROM core_media_references WHERE module_id='@content' AND scope_key='catalog' AND record_key IN (?,?)",[$rootId,$replyId])->fetchColumn()===0,'root and reply references retired together');
mb_check((int)cms_query($db,"SELECT count(*) FROM core_media_references WHERE module_id='@content' AND scope_key='catalog' AND record_key=?",[$otherId])->fetchColumn()===1,'unrelated material preserved');
mb_check((int)cms_query($db,"SELECT count(*) FROM core_media_claims WHERE path IN ('/files/purge-root.pdf','/files/purge-reply.pdf')")->fetchColumn()===2,'claims survive archived material deletion');
// A stable controlled identity is claimed once; renames never need prefix
// copying or an invented alias. Register many distinct identities in one batch.
$claims=[];
for($i=0;$i<401;++$i) $claims[]='/files/'.str_pad(dechex($i+1000),32,'0',STR_PAD_LEFT).'.pdf';
cms_transaction($db,static function(PDO $db) use($claims): void {
    $db->resetCounts();cms_media_claim_many_inside($db,$claims);
    mb_check($db->reads===0&&$db->writes===1,'one set-wide claim registration');
    $marks=cms_media_marks(DR,array_map(static fn($p)=>substr($p,7),$claims),$db);
    mb_check(count($marks)===count($claims)&&!in_array(true,$marks,true),'claims never grant publication');
    cms_media_claim_many_inside($db,$claims);
    mb_check((int)cms_query($db,"SELECT count(*) FROM core_media_claims WHERE length(path)=43 AND path LIKE '/files/0000000000000000000000000000%.pdf'")->fetchColumn()>=count($claims),'stable claims retained');
    mb_check($db->inTransaction(),'outer snapshot retained');
});
// DATA-UNIFY-05: hundreds of paths owned by one material must not
ini_set("error_log", "");
// reload the same authorized document for every URL chunk.
require_once DR.'/system/core/record-inventory.php';
require_once DR.'/system/storage/media-usage.php';
require_once DR.'/system/core/content-author-picker.php';
require_once DR."/system/core/content-media.php";
$manyId='c-'.str_repeat('9',32);$manyFiles=[];$html='';
for($i=0;$i<801;++$i) {$file='shared-owner-'.$i.'.pdf';$manyFiles[]=$file;$html.='<a href="/files/'.$file.'">file</a>';}
cms_transaction($db,static function(PDO $db) use($manyId,$html): void {
    cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('media-many','Many media')");
    cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'media-many','Shared owner',?,'en','published',0,1,1)",[$manyId,$html]);
    $page=mb_page($db,901,sps_article_empty());
    $c=['type'=>'media-many','set'=>'','view'=>'list'];
    cms_query($db,"INSERT INTO core_page_blocks(page_uid,module_id,scope_key,position,config_json) VALUES(?,'@content',?,0,?)",[$page,cms_content_selection_scope($c),json_encode($c,JSON_THROW_ON_ERROR)]);
    cms_content_media_sync($db,$manyId);
});
$db->resetCounts();$all=cms_media_marks(DR,$manyFiles,$db);$manyReads=$db->reads;
mb_check(count($all)===801&&count(array_filter($all))===801,'one material, all three URL batches');
$db->resetCounts();$scalar=[];foreach(array_chunk($manyFiles,400) as $batch) $scalar+=cms_media_marks(DR,$batch,$db);$separateReads=$db->reads;
mb_check($scalar===$all&&$manyReads<$separateReads,'one live material projection across chunks');
cms_query($db,"UPDATE core_content_entries SET state='archived' WHERE entry_id=?",[$manyId]);
mb_check(count(array_filter(cms_media_marks(DR,$manyFiles,$db)))===0,'archive revokes every candidate path');
// Add a real rows record and digest record to the installed record table.
cms_transaction($db,static function(PDO $db): void {
    cms_query($db,"INSERT INTO mod_fixture_catalog__records(space,record_key,format,payload,updated_at) VALUES('module:fixture-catalog','inventory.dat','rows','',1),('module:fixture-catalog','inventory.json','digest',?,1)",['{"items":[]}']);
    cms_query($db,"INSERT INTO mod_fixture_catalog__record_rows VALUES('module:fixture-catalog','inventory.dat','a',0,?),('module:fixture-catalog','inventory.dat','b',1,?),('module:fixture-catalog','inventory.json','a',0,?)",['["a","/files/row-only.pdf"]','["b","Русский"]','{"title":"/files/digest-only.pdf"}']);
    cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('private','ai/connection.json','json',?,1)",['{"secret":"/files/secret.pdf"}']);
});
$inventoryMeasure=cms_transaction($db,static function(PDO $db) use($catalogIds): array {
    $keys=array_map(static fn($id)=>'z_'.$id.'.dat',$catalogIds);$keys[]='inventory.dat';$keys[]='inventory.json';
    $db->resetCounts();$scalar=[];
    foreach($keys as $key) {$path=DR.'/data/modules/fixture-catalog/'.$key;$scalar[$path]=cms_store_read(cms_store_address($path),$db);}
    $before=$db->reads;$db->resetCounts();
    $receipt=cms_module_installed($db,'fixture-catalog');cms_module_runtime_check($db,cms_module_package('fixture-catalog'),$receipt);
    $verified=$db->reads;$bulk=iterator_to_array(cms_inventory_record_table($db,DR,'fixture-catalog'));$after=$db->reads;
    mb_check(count(array_intersect_key($bulk,$scalar))===count($scalar),'inventory covers every requested record');
    foreach($scalar as $path=>$raw) mb_check(($bulk[$path]??null)===$raw,'exact logical bytes');
    mb_check($after-$verified===2&&$before>count($scalar),'two ordered inventory cursors after one module validation');
    return [$before,$after];
});
// Index absence is not evidence that an unindexed live/translated document
// or an archived material no longer owns its file. Private secrets omitted.
cms_query($db,'UPDATE core_content_documents SET body=? WHERE subject=?',['<a href="/files/body-only.pdf">file</a>',$otherId]);
cms_query($db,"INSERT INTO core_content_translations(subject,locale,body) VALUES(?,'de',?)",[$otherId,'<a href="/files/translation-only.pdf">file</a>']);
$scan=cms_transaction($db,static fn(PDO $db)=>sps_usage_references_snapshot(DR,['body-only.pdf','translation-only.pdf','row-only.pdf','digest-only.pdf','secret.pdf'],false,$db));
mb_check(!$scan['errors'],'complete inventory scan');
foreach(['body-only.pdf','translation-only.pdf','row-only.pdf','digest-only.pdf'] as $name) mb_check((bool)$scan['references'][$name],'index-independent source protected');
mb_check(!$scan['references']['secret.pdf'],'private secret excluded');
// Missing-link checks use the same materialized catalog for every document.
// A real media node proves presence while a nonexistent ID never resolves.
$actualMedia=cms_transaction($db,static function(PDO $db): array {
    $in=cms_file_stream_temp();try {cms_file_stream_write($in,'fixture');rewind($in);$prepared=CmsFilePreparedSource::prepare($in,7,true);}finally{fclose($in);}
    return cms_media_record_create_inside($db,'','audit.txt',1,$prepared,'text/plain',7);
});
$missingAddress=str_repeat('f',32).'.txt';
$knownAddress=$actualMedia['address'];
$db->resetCounts();
$inventory=cms_media_record_inventory($db);
mb_check($db->reads===1&&isset($inventory[$knownAddress]),'one file inventory query');
$db->resetCounts();
for($i=0;$i<401;++$i) {
    $links='<a href="/files/'.$knownAddress.'">actual</a><a href="/files/'.$missingAddress.'">missing</a>';
    if (sps_usage_missing_links(DR,$links,$inventory)!==[$missingAddress]) throw new LogicException('incorrect missing-link projection');
}
mb_check($db->reads===0,'401 link scans reuse the inventory without SQL');
// An unexpected physical shadow must cause an audit error, never a false
// assertion that the corresponding data has no references.
$shadow=DR.'/data/modules/fixture-catalog/inventory.dat';mkdir(dirname($shadow),0700,true);file_put_contents($shadow,'shadow');
$scan=cms_transaction($db,static fn(PDO $db)=>sps_usage_references_snapshot(DR,['body-only.pdf'],false,$db));
mb_check((bool)$scan['errors'],'shadow record fails closed');unlink($shadow);
// Keyset author-picker authorization: sparse search and hidden candidates
// must not truncate the catalogue or leak the identity of a rejected item.
cms_transaction($db,static function(PDO $db): void {
    for($i=1;$i<=130;++$i) {
        $id='c-'.sprintf('%032x',10000+$i);
        $state=$i%7===0?'draft':'published';$title=($i%3===0?'Needle ':'Other ').$i;
        cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'media-many',?,'','en',?,0,1,1)",[$id,$title,$state]);
    }
});
$pickerMeasure=cms_transaction($db,static function(PDO $db): array {
    $field=['field_type'=>'reference','target_type'=>'media-many'];$needle=sps_search_fold('Needle');
    $db->resetCounts();$old=[];
    [$from,$args]=cms_content_from($db,['type'=>'media-many'],true,null,'en',null);
    foreach(cms_query($db,"SELECT e.entry_id,coalesce(nullif(tr.title,''),e.title) AS title".$from.' AND e.entry_id>? ORDER BY e.entry_id',[...$args,'']) as $row) {
        $candidate=['value'=>$row['entry_id'],'label'=>$row['title']];
        if (cms_content_author_picker_match($candidate,$needle)&&cms_content_public_location($db,$row['entry_id'])!==null) $old[]=$candidate;
    }
    $before=$db->reads;$db->resetCounts();$new=iterator_to_array(cms_content_author_picker_candidates($db,$field,'en','','Needle'),false);$after=$db->reads;
    mb_check($old===$new&&count($new)>24,'picker authorized keyset projection matches scalar');
    mb_check($after<$before,'picker batch SQL budget');
    $page=cms_content_author_picker_page(cms_content_author_picker_candidates($db,$field,'en','','Needle'),'Needle');
    $next=cms_content_author_picker_page(cms_content_author_picker_candidates($db,$field,'en',$page['next'],'Needle'),'Needle');
    mb_check(array_merge($page['items'],$next['items'])===$new&&$next['next']===null,'picker cursor and no rejected IDs');
    return [$before,$after];
});
mb_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo 'PASS: '.$n.' media batch, ACL, provider and claim checks; authored page reads '.implode(', ',$measure).'; catalogue reads '.implode(', ',$catalogMeasure).'; catalogue write SQL '.implode(', ',$catalogWrites).'; one material/801 paths '.$separateReads.'->'.$manyReads.'; record inventory '.implode('->',$inventoryMeasure).'; author picker '.implode('->',$pickerMeasure).".\n";
