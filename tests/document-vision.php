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
foreach([null,[],"https://example.test$url",$url.'?x=1','/files/../'.$address,'/files/'.str_repeat('a',32).'.txt','/files/filename.png'] as $bad) dv_reject(fn()=>cms_document_vision_address($bad));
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
$t=$prepare($access);$bad=static fn()=>['blocks'=>[['type'=>'html','text'=>'x','uncertain'=>false]]];dv_reject(fn()=>$run($t,$t['token'],'1',1,$origin,null,null,$bad));
$t=$prepare($access);$live=$access;$read=static function()use(&$live){return $live;};
$revoke=static function()use(&$live,$reply){$live=null;return $reply;};
dv_reject(fn()=>$run($t,$t['token'],'1',1,$origin,$read,null,$revoke));
$t=$prepare($access);$stillOwner=true;$liveOwner=static function()use(&$stillOwner){return $stillOwner;};$logout=static function()use(&$stillOwner,$reply){$stillOwner=false;return $reply;};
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
// Two real PDF pages with different orientations, so a wrong page cannot
// satisfy the dimension and digest checks. No external provider is contacted.
function dv_pdf_fixture(): string {
    $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 72 144] /Resources << >> >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 144 72] /Resources << >> >>'];
    $pdf="%PDF-1.4\n";$offsets=[];
    foreach($objects as $i=>$object) {$offsets[]=strlen($pdf);$num=$i+1;$pdf.="$num 0 obj\n$object\nendobj\n";}
    $xref=strlen($pdf);$pdf.="xref\n0 5\n0000000000 65535 f \n";
    foreach($offsets as $o) $pdf.=sprintf("%010d 00000 n \n",$o);
    return $pdf."trailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}
foreach([0,-1,'0','01','1e2','1.0','2147483648',2147483648,[],null,true] as $bad) dv_reject(fn()=>cms_pdf_raster_page($bad));
dv_check(cms_pdf_raster_page('2')===2&&cms_pdf_raster_page(2147483647)===2147483647,'bounded canonical page identity');
if (!cms_pdf_raster_binary()||!function_exists('proc_open')) {fwrite(STDERR,"BLOCKED: pdftoppm or proc_open unavailable.\n");exit(1);}
$pdfBytes=dv_pdf_fixture();$pdf=fixture_media($db,'documents/multipage.pdf',$pdfBytes);$pa=$pdf['address'];
dv_check(cms_document_vision_address(cms_media_url($pa))===$pa,'managed PDF selector');
$project=static function(bool $materialize)use($db,$pa) {
    return cms_transaction($db,static function(PDO $db)use($pa,$materialize) {
        $row=cms_media_record_by_address($db,$pa);if (!$row) return null;
        $source=sps_derived_cache_descriptor($row,$pa,'pdf-raster');
        if ($source&&$materialize) $source['path']=cms_media_materialize($db,$row,DR);
        return $source;
    });
};
$current=static fn(array $source)=>$project(false)===$source;
$preparePdf=static fn(int $page)=>cms_document_vision_prepare($db,1,$origin,$pa,$access,$now,$page);
$build=static fn(int $page)=>cms_pdf_raster_prepare(DR,$pa,$page,$project,$current);
$desc=$project(false);
dv_check($desc!==null&&cms_pdf_raster_cached(DR,$desc,2)===null&&!is_dir(sps_derived_cache_dir(DR,'pdf-raster')),'cache miss without write');
dv_reject(fn()=>$preparePdf(2));
dv_check($build(1)==='created'&&$build(2)==='created','actual Poppler rasterization of two pages');
dv_check($build(2)==='ready'&&$build(3)==='failed','cache reuse and out-of-range refusal');
$r1=cms_pdf_raster_cached(DR,$desc,1);$r2=cms_pdf_raster_cached(DR,$desc,2);
dv_check($r1['info']['width']===900&&$r1['info']['height']===1800&&$r2['info']['width']===1800&&$r2['info']['height']===900&&$r1['info']['sha256']!==$r2['info']['sha256'],'exact page and scale');
dv_check($r2['info']['sha256']===hash('sha256',$r2['image']),'raster digest');
dv_check(fixture_media_read($db,$pa)===$pdfBytes,'original unchanged');
dv_check(!glob(DR.'/data/temp/media-projection/*'),'private projections released');
foreach(['',substr($r2['image'],0,-1),$r2['image'].'trailing',substr_replace($r2['image'],"\0",29,1),str_repeat('x',CMS_PDF_RASTER_BYTES+1)] as $bad) dv_check(cms_pdf_raster_info($bad)===null,'corrupt raster refused');
$cache=sps_derived_cache_file(DR,'pdf-raster',$desc,'2');
foreach(['0','01','../2','2147483648'] as $bad) dv_reject(fn()=>sps_derived_cache_file(DR,'pdf-raster',$desc,$bad));
$ticket=$preparePdf(2);$selector=hash('sha256',$ticket['token']);
$preview=static fn($ticket,$selector,$actor=1,$grant=null,$clock=100)=>cms_document_vision_preview($db,$actor,$origin,$ticket,$selector,$grant??$access,$clock);
dv_check($ticket['source']['page']===2&&$ticket['source']['sha256']===hash('sha256',$pdfBytes)&&$ticket['source']['raster']===$r2['info'],'PDF and exact raster bound together');
dv_check($preview($ticket,$selector)['bytes']===$r2['image'],'preview returns exactly consented bytes');
dv_reject(fn()=>$preview($ticket,$ticket['token']));dv_reject(fn()=>$preview($ticket,$selector,2));
dv_reject(fn()=>$preview($ticket,$selector,1,array_replace($access,['model'=>'changed'])));
dv_reject(fn()=>$preview($ticket,$selector,1,null,1000));
$pdfCalls=0;$sendPdf=static function($prompt,$image,$stamp,$guard)use($r2,$access,$reply,&$pdfCalls,$db){
    ++$pdfCalls;dv_check(!$db->inTransaction()&&$image===$r2['image']&&$stamp===$access['stamp'],'send only exact selected raster, not PDF');
    $guard();return $reply;
};
$runPdf=static fn($ticket,$consent='1',$send=null)=>$run($ticket,$ticket['token'],$consent,1,$origin,null,null,$send??$sendPdf);
dv_reject(fn()=>$runPdf($ticket,'0'));dv_check($pdfCalls===0,'no raster transfer without consent');
$result=$runPdf($ticket);dv_check($pdfCalls===1&&$result['document']['pages'][0]['number']===2,'result retains original page number');
sps_storage_atomic($cache,$r1['image']);dv_reject(fn()=>$preview($ticket,$selector));dv_reject(fn()=>$runPdf($ticket));dv_check($pdfCalls===1,'changed cached image never sent');
sps_storage_atomic($cache,$r2['image']);
$ticket=$preparePdf(2);$selector=hash('sha256',$ticket['token']);
$changedDuring=static function()use($cache,$r1,$reply){sps_storage_atomic($cache,$r1['image']);return $reply;};
dv_reject(fn()=>$runPdf($ticket,'1',$changedDuring));sps_storage_atomic($cache,$r2['image']);
unlink($cache);dv_reject(fn()=>$preview($ticket,$selector));dv_reject(fn()=>$runPdf($ticket));
$checkCount=0;$stale=static function(array $source)use(&$checkCount){return ++$checkCount===1;};
dv_check(cms_pdf_raster_prepare(DR,$pa,2,$project,$stale)==='changed'&&!file_exists($cache),'stale raster is not published');
dv_check($build(2)==='created','missing raster can be rebuilt');
fixture_media_replace($db,$pa,$pdfBytes);dv_reject(fn()=>$preview($ticket,$selector));dv_reject(fn()=>$runPdf($ticket));dv_reject(fn()=>$preparePdf(2));
$new=$project(false);dv_check($new['key']!==$desc['key']&&cms_pdf_raster_cached(DR,$new,2)===null,'new source version uses new cache key');
$dir=sps_derived_cache_dir(DR,'pdf-raster');$foreign=$dir.'/foreign.png';file_put_contents($foreign,'preserve');
$linked=$dir.'/'.str_repeat('c',64).'-p1.png';symlink($foreign,$linked);
dv_check(iterator_count(sps_derived_cache_entries($dir,'pdf-raster'))===2,'only recognized regular page derivatives enumerated');
$clean=sps_derived_cache_clean(DR,'pdf-raster',true);
dv_check($clean['removed']===2&&is_file($foreign)&&is_link($linked),'explicit raster cleanup preserves foreign file and symlink');
// Check bounded common process output and timeout without invoking a shell.
dv_check(cms_pdf_process_output([PHP_BINARY,'-r','echo str_repeat("x",1024);'],128,2.0)===null,'subprocess output bounded');
dv_check(cms_pdf_process_output([PHP_BINARY,'-r','usleep(500000);'],128,0.05)===null,'subprocess timeout bounded');

require __DIR__.'/document-vision-archive-fixture.php';

dv_check((int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn()===0&&(int)$db->query('SELECT count(*) FROM core_content_import_receipts')->fetchColumn()===0,'recognition does not write or publish materials');
dv_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n document Vision source, consent, revocation, schema and rendering checks (mock recognition).\n";
