<?php
if (PHP_SAPI!=='cli') exit(2);
$root=dirname(__DIR__);define('DR',sys_get_temp_dir().'/cms-document-vision-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function(){
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return $id==='file_manager';}
}
require $root.'/system/core/blocks.php';
require $root.'/system/core/site-editor/document-vision.php';
require __DIR__.'/media-record-fixture.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {
    if (!cms_sqlite_supported(cms_sqlite_version())) {fwrite(STDERR,"BLOCKED: target PDO_SQLITE required.\n");exit(1);}
    $db=fixture_media_database(DR);
}
$n=0;function dv_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function dv_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){dv_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
foreach([1,2] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'u'.$i,'u'.$i.'@example.test','fixture']);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)');
$bytes=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC',true);
$file=fixture_media($db,'documents/scan.png',$bytes);$address=$file['address'];$url=cms_media_url($address);
dv_check(cms_document_vision_address($url)===$address,'managed image');
foreach([null,[],"https://example.test$url",$url.'?x=1','/files/../'.$address,'/files/'.str_repeat('a',32).'.pdf','/files/filename.png'] as $bad) dv_reject(fn()=>cms_document_vision_address($bad));
$binding=['capability'=>'vision-json','stamp'=>str_repeat('a',64),'connection'=>['ready'=>true,'verified'=>true,'provider'=>'openai','model'=>'gpt-4.1','key'=>'FIXTURE_SECRET','url'=>'https://api.example.test/private']];
$access=cms_document_vision_access($binding);dv_check($access===['provider'=>'openai','model'=>'gpt-4.1','stamp'=>str_repeat('a',64)],'only approved public metadata');
foreach([null,array_replace($binding,['capability'=>'json-text']),array_replace($binding,['stamp'=>'bad']),array_replace($binding,['connection'=>array_replace($binding['connection'],['ready'=>false])])] as $bad) dv_check(cms_document_vision_access($bad)===null,'unavailable binding');
$origin='https://example.test';$now=100;$clock=static fn()=>$now;
$prepare=static fn(?array $a,int $actor=1,string $o='https://example.test')=>cms_document_vision_prepare($db,$actor,$o,$address,$a,$now);
$t=$prepare($access);dv_check($t['source']['sha256']===hash('sha256',$bytes)&&$t['width']===1&&$t['height']===1,'verified source image receipt');
dv_check(!str_contains(json_encode($t),'FIXTURE_SECRET')&&!isset($t['bytes'])&&!str_contains(json_encode($t),'api.example.test'),'session does not contain credentials or image bytes');
dv_reject(fn()=>$prepare(null));dv_reject(fn()=>$prepare($access,2));dv_reject(fn()=>$prepare($access,1,'http://example.test'));
$calls=0;$reply=['blocks'=>[['type'=>'heading','text'=>'Scan','uncertain'=>false],['type'=>'table','rows'=>[['A','<script>unsafe</script>'],['B','']], 'uncertain'=>true]]];
$send=static function($prompt,$image,$stamp,$guard)use($db,$bytes,$access,$reply,&$calls){
    ++$calls;dv_check(!$db->inTransaction(),'provider outside database transaction');
    dv_check($image===$bytes&&$stamp===$access['stamp']&&$prompt===cms_document_structure_vision_prompt(),'exact page and common task prompt');
    $guard();return $reply;
};
$resolve=static fn()=>$access;$owner=static fn()=>true;
$run=static fn($ticket,$token,$consent,$actor=1,$o='https://example.test',$r=null,$g=null,$s=null,$c=null)=>cms_document_vision_run($db,$actor,$o,$ticket,$token,$consent,$r??$resolve,$g??$owner,$s??$send,$c??$clock);
foreach([[$t,null,'1'],[$t,str_repeat('f',64),'1'],[$t,$t['token'],'0'],[$t,$t['token'],true],[$t,$t['token'],'1',2],[$t,$t['token'],'1',1,'https://other.test'],[$t,$t['token'],'1',1,'http://example.test']] as $args) dv_reject(fn()=>$run(...$args));
dv_reject(fn()=>$run($t,$t['token'],'1',1,$origin,static fn()=>null));
dv_reject(fn()=>$run($t,$t['token'],'1',1,$origin,static fn()=>array_replace($access,['model'=>'other'])));
dv_reject(fn()=>$run($t,$t['token'],'1',1,$origin,null,static fn()=>false));
dv_reject(fn()=>$run($t,$t['token'],'1',1,$origin,null,null,null,static fn()=>1000));
dv_check($calls===0,'no transfer without current consent, model and owner');
$result=$run($t,$t['token'],'1');dv_check($calls===1&&$result['document']===cms_document_structure_vision_page(1,$reply),'structured candidate');
dv_check($result['source']===$t['source']&&!isset($result['stamp']),'source provenance and no grant secret');
$status='admin';$h='cms_h';$tLabel=static fn($k)=>cms_h($k);$savedTicket=$t;$t=$tLabel;
ob_start();require $root.'/system/core/site-editor/document-vision-result.php';$html=ob_get_clean();$t=$savedTicket;
dv_check(str_contains($html,'&lt;script&gt;unsafe&lt;/script&gt;')&&!str_contains($html,'<script>unsafe</script>')&&str_contains($html,'<table class="tables">'),'escaped result and responsive table');
$bad=static fn()=>['blocks'=>[['type'=>'html','text'=>'x','uncertain'=>false]]];dv_reject(fn()=>$run($t,$t['token'],'1',1,$origin,null,null,$bad));
$live=$access;$read=static function()use(&$live){return $live;};
$revoke=static function()use(&$live,$reply){$live=null;return $reply;};
dv_reject(fn()=>$run($t,$t['token'],'1',1,$origin,$read,null,$revoke));
$stillOwner=true;$liveOwner=static function()use(&$stillOwner){return $stillOwner;};$logout=static function()use(&$stillOwner,$reply){$stillOwner=false;return $reply;};
dv_reject(fn()=>$run($t,$t['token'],'1',1,$origin,null,$liveOwner,$logout));
// A real new logical version of the same byte object is still a new source.
fixture_media_replace($db,$address,$bytes);dv_reject(fn()=>$run($t,$t['token'],'1'));dv_check($calls===1,'changed source never sent');
$t=$prepare($access);$mutate=static function()use($db,$address,$bytes,$reply){fixture_media_replace($db,$address,$bytes);return $reply;};
dv_reject(fn()=>$run($t,$t['token'],'1',1,$origin,null,null,$mutate));
$t=$prepare($access);cms_query($db,'UPDATE core_accounts SET banned_until=? WHERE id=1',[time()+3600]);dv_reject(fn()=>$run($t,$t['token'],'1'));cms_query($db,'UPDATE core_accounts SET banned_until=0 WHERE id=1');
$t=$prepare($access);cms_transaction($db,static function(PDO $db)use($address){$row=cms_media_record_by_address($db,$address);cms_media_record_trash_inside($db,$row['node_id'],(int)$row['revision'],false);});
dv_reject(fn()=>$run($t,$t['token'],'1'));dv_reject(fn()=>$prepare($access));
$badImage=fixture_media($db,'documents/invalid.png','not a PNG');dv_reject(fn()=>cms_document_vision_prepare($db,1,$origin,$badImage['address'],$access,$now));
$oversize=fixture_media($db,'documents/large.png',str_repeat('x',CMS_DOCUMENT_VISION_BYTES+1));dv_reject(fn()=>cms_document_vision_prepare($db,1,$origin,$oversize['address'],$access,$now));
dv_check((int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn()===0&&(int)$db->query('SELECT count(*) FROM core_content_import_receipts')->fetchColumn()===0,'recognition does not write or publish materials');
dv_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n document Vision source, consent, revocation, schema and rendering checks (mock recognition).\n";
