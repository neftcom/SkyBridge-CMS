<?php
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
    cms_query($db,'INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,\'\',\'\',?,?,1,0,1,?)',[$uid,'fixture-'.$i,$access,$published,$body]);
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
                $pagePaths[$uid]??=cms_page_media_public_paths(cms_query($db,'SELECT body_json FROM core_pages WHERE uid=?',[$uid])->fetchColumn(),DR);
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
    mb_check($before===2*$count+2*(int)ceil($count/400)+1&&$after===3*(int)ceil($count/400)+1,'authored page read budget');
    $measure[]="$count:$before->$after";
}
$uid=sprintf('%032x',1);
cms_query($db,'UPDATE core_pages SET published=0 WHERE uid=?',[$uid]);mb_check(cms_media_marks(DR,['page-1.pdf'],$db)===['/files/page-1.pdf'=>false],'unpublished page');
cms_query($db,'UPDATE core_pages SET published=1,body_json=? WHERE uid=?',[json_encode(sps_article_empty(),JSON_THROW_ON_ERROR),$uid]);
mb_check(cms_media_marks(DR,['page-1.pdf'],$db)===['/files/page-1.pdf'=>false],'stale reference cannot publish');
mb_check(cms_media_marks(DR,['missing.pdf'],$db)===[],'unclaimed path remains unclaimed');
$record=array_replace(sps_article_empty('<a href="/files/inactive.pdf">source</a>'),['page_view'=>'tabs','page_tabs'=>[
    ['uid'=>str_repeat('c',32),'id'=>'tab-one','title'=>'Tab','html'=>'<a href="/files/active.pdf">active</a>','blocks'=>[],'appearance'=>'standard']]]);
$tab=cms_transaction($db,fn(PDO $db)=>mb_page($db,500,$record));
mb_check(cms_media_marks(DR,['active.pdf','inactive.pdf'],$db)===['/files/active.pdf'=>true,'/files/inactive.pdf'=>false],'active authored tab');
// Page-level session and live material-scope permissions are independent.
cms_access_initialize($db);
cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'member','member@example.test','fixture',1,1)");
cms_query($db,"INSERT INTO core_account_groups VALUES(1,'members')");
cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('private','Private')");
cms_query($db,"INSERT INTO core_content_sets(set_key,title,kind) VALUES('private','Private','catalog')");
cms_query($db,"UPDATE core_content_access SET visibility='assigned' WHERE type_key='private'");
$restricted=cms_transaction($db,fn(PDO $db)=>mb_page($db,501,sps_article_empty('<a href="/files/private.pdf">private</a>'),2));
cms_query($db,"INSERT INTO core_page_blocks(id,page_uid,module_id,position,config_json) VALUES(501,?,'@content',0,?)",[$restricted,'{"type":"private","set":"private","view":"list"}']);
cms_query($db,"INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,route_path) VALUES(?,501,'news','private','private','/fixture-private')",[$restricted]);
$token=str_repeat('a',64);$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true];$_COOKIE['__Host-cms_user']=$token;
cms_query($db,'INSERT INTO core_user_sessions VALUES(?,?,?,?)',[hash('sha256',$token),1,'https://example.test',time()+300]);
mb_check(!cms_media_marks(DR,['private.pdf'],$db,true)['/files/private.pdf'],'type scope denies signed-in user');
cms_query($db,"INSERT INTO core_content_account_roles VALUES('private',1,'reader')");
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
cms_query($db,"UPDATE core_page_blocks SET enabled=0 WHERE module_id='fixture-catalog' AND scope_key='catalog'");
mb_check(!cms_media_marks(DR,['z.pdf'],$db)['/files/z.pdf'],'catalog needs its own live placement');
cms_query($db,"UPDATE core_page_blocks SET enabled=1 WHERE module_id='fixture-catalog'");
cms_query($db,"UPDATE core_module_migrations SET sha256=? WHERE module_id='fixture-scope'",[str_repeat('0',64)]);
$marks=cms_media_marks(DR,$moduleFiles,$db);mb_check(!$marks['/files/scope.pdf']&&$marks['/files/z.pdf'],'damaged receipt isolated');
cms_query($db,"UPDATE core_records SET payload=? WHERE space='core' AND record_key='module-state.dat'",['{"fixture-scope":true,"fixture-catalog":false}']);
mb_check(!cms_media_marks(DR,['z.pdf'],$db)['/files/z.pdf'],'disabled module revoked');
// A directory rename copies the controlled identity set, never owner rows.
$claims=['/files/folder','/files/folder/a.pdf','/files/folder/%D0%B0.pdf','/files/folder/nested/b.pdf','/files/folder0/a.pdf','/files/folder-other/a.pdf'];
for($i=0;$i<401;++$i) $claims[]='/files/folder/item-'.$i.'.pdf';
cms_transaction($db,static function(PDO $db) use($claims): void {
    cms_insert_batches($db,'INSERT INTO core_media_claims(path) VALUES',array_map(static fn($path)=>[$path],$claims));
    $db->resetCounts();cms_media_copy_claims_inside($db,'/files/folder','/files/renamed',true);
    mb_check($db->reads===0&&$db->writes===1,'one set-wide claim copy');
    $actual=cms_query($db,"SELECT path FROM core_media_claims WHERE path='/files/renamed' OR path LIKE '/files/renamed/%' ORDER BY path")->fetchAll(PDO::FETCH_COLUMN);
    $expected=array_map(static fn($path)=>'/files/renamed'.substr($path,strlen('/files/folder')),array_values(array_filter($claims,static fn($p)=>$p==='/files/folder'||str_starts_with($p,'/files/folder/'))));sort($expected,SORT_STRING);
    mb_check($actual===$expected,'exact prefix and encoded names');
    mb_check((int)cms_query($db,"SELECT count(*) FROM core_media_claims WHERE path='/files/folder' OR path LIKE '/files/folder/%'")->fetchColumn()===count($expected),'old controlled identities retained');
    cms_media_copy_claims_inside($db,'/files/folder','/files/renamed',true);
    mb_check((int)cms_query($db,"SELECT count(*) FROM core_media_claims WHERE path='/files/renamed' OR path LIKE '/files/renamed/%'")->fetchColumn()===count($expected),'idempotent claim copy');
    cms_media_copy_claims_inside($db,'/files/logo.png','/files/copied-logo.png',false);
    cms_media_copy_claims_inside($db,'/files/missing.pdf','/files/not-created.pdf',false);
    mb_check(cms_media_marks(DR,['copied-logo.png','not-created.pdf'],$db)===['/files/copied-logo.png'=>false],'no publication and no invented claim');
    mb_check($db->inTransaction(),'outer snapshot retained');
});
mb_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo 'PASS: '.$n.' media batch, ACL, provider and claim checks; authored page reads '.implode(', ',$measure).".\n";
