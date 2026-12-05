<?php
if (PHP_SAPI!=='cli') exit;
$site=sys_get_temp_dir().'/cms-media-probe-'.bin2hex(random_bytes(12));
mkdir($site,0700);define('DR',$site);
register_shutdown_function(static function() use($site): void {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($site,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)
        $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir($site);
});
require_once dirname(__DIR__).'/system/core/content-feeds.php';
require_once dirname(__DIR__).'/system/media-resume.php';
trait MediaProbeCounter {
    public int $payloadReads=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (str_starts_with($query,'SELECT p.sha256,p.bytes,c.ordinal,c.data')) ++$this->payloadReads;
        return parent::prepare($query,$options);
    }
}
if (($argv[1]??'')==='--bridge') {
    require __DIR__.'/sqlite-bridge.php';
    class ProbePDO extends CmsFixturePDO {use MediaProbeCounter;}
    $db=new ProbePDO();
} else {
    class ProbePDO extends PDO {use MediaProbeCounter;}
    $db=new ProbePDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_STRINGIFY_FETCHES=>false]);
}
$n=0;
function mp_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function mp_reject(callable $fn): void {try {$fn();}catch(RuntimeException|InvalidArgumentException|LogicException $e){mp_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
foreach([
    'CREATE TABLE core_file_payloads(sha256 TEXT PRIMARY KEY,bytes INTEGER NOT NULL)',
    'CREATE TABLE core_file_payload_chunks(sha256 TEXT,ordinal INTEGER,data BLOB,PRIMARY KEY(sha256,ordinal))',
    'CREATE TABLE core_workspace_versions(workspace_id TEXT,node_id TEXT,version INTEGER,sha256 TEXT,bytes INTEGER,PRIMARY KEY(workspace_id,node_id,version))'
] as $sql) $db->exec($sql);
// Small physical fixture isolates the real hash/stream/MIME mechanism from
// installation and routing. Integration ACL coverage lives in content-feeds.
function mp_file(PDO $db,string $node,string $name,string $mime,string $bytes,bool $corrupt=false): array {
    $sha=hash('sha256',$bytes);$size=strlen($bytes);
    if (cms_query($db,'INSERT INTO core_file_payloads VALUES(?,?) ON CONFLICT(sha256) DO NOTHING',[$sha,$size])->rowCount()===1) {
        $q=$db->prepare('INSERT INTO core_file_payload_chunks VALUES(?,?,?)');
        foreach(str_split($bytes,CMS_FILE_BLOCK_BYTES) as $ordinal=>$part) {
            $q->bindValue(1,$sha,PDO::PARAM_STR);$q->bindValue(2,$ordinal,PDO::PARAM_INT);
            $q->bindValue(3,$corrupt?str_repeat('x',strlen($part)):$part,PDO::PARAM_LOB);$q->execute();
        }
    }
    cms_query($db,'INSERT INTO core_workspace_versions VALUES(?,?,?,?,?)',[CMS_MEDIA_WORKSPACE,$node,1,$sha,$size]);
    return ['workspace_id'=>CMS_MEDIA_WORKSPACE,'node_id'=>$node,'kind'=>'file','name'=>$name,'head_version'=>1,'sha256'=>$sha,'bytes'=>$size,'mime'=>$mime];
}
mp_reject(fn()=>new CmsMediaMimeProbe($db,$site));
$db->beginTransaction();
$bytes=str_repeat("Verified attachment line.\n",25000);
$first=mp_file($db,str_repeat('a',32),'one.txt','text/plain',$bytes);
$alias=mp_file($db,str_repeat('b',32),'alias.txt','text/plain',$bytes);
$fake=mp_file($db,str_repeat('c',32),'fake.pdf','application/pdf','not a PDF');
$broken=mp_file($db,str_repeat('d',32),'broken.txt','text/plain','damaged receipt',true);
$probe=new CmsMediaMimeProbe($db,$site);
mp_check($probe->mime($first)==='text/plain','real MIME from verified bytes');
mp_check($db->payloadReads===1,'first payload scan');
mp_check($probe->mime($alias)==='text/plain'&&$db->payloadReads===1,'alias reuses payload receipt');
$dir=$site.'/data/temp/media-projection';
mp_check((glob($dir.'/*')?:[])===[],'immediate cleanup');
$a=$first['node_id'].'.txt';$b=$alias['node_id'].'.txt';$c=$fake['node_id'].'.pdf';
$canonical=['/files/'.$a=>[$a,'Explicit title'],'/files/'.$b=>[$b,''],'/files/'.$c=>[$c,'Wrong MIME']];
$access=[$a=>['allowed'=>true,'record'=>$first],$b=>['allowed'=>false,'record'=>null],$c=>['allowed'=>true,'record'=>$fake]];
$items=cms_content_feed_attachments($canonical,$access,'https://example.test',$probe->mime(...));
mp_check(count($items)===1&&$items[0]['title']==='Explicit title'&&$items[0]['size_in_bytes']===strlen($bytes),'denied alias and mismatched MIME excluded');
mp_check($db->payloadReads===2,'second unique payload only');
$access[$b]=['allowed'=>true,'record'=>$alias];
$items=cms_content_feed_attachments($canonical,$access,'https://example.test',$probe->mime(...));
mp_check(count($items)===2&&$items[1]['title']==='alias.txt'&&$items[0]['url']!==$items[1]['url'],'logical URLs and titles remain separate');
mp_check($db->payloadReads===2,'repeat feed rows do not rescan');
mp_reject(fn()=>$probe->mime($broken));
mp_check((glob($dir.'/*')?:[])===[],'corrupt payload leaves no projection');
mp_reject(fn()=>cms_media_with_projection($db,$first,$site,static function(string $path) {throw new RuntimeException('fixture callback failure');}));
mp_check((glob($dir.'/*')?:[])===[],'callback failure releases projection');
$open=cms_file_record_open($db,$first+['version'=>1]);
try {
    foreach([13,1024,CMS_FILE_BLOCK_BYTES] as $block) {
        rewind($open['stream']);
        $expected=hash('sha256',implode('',array_map(static fn($v)=>hash('sha256',$v,true),str_split($bytes,$block))));
        mp_check(sps_resume_stream_digest($open['stream'],$block)===$expected,'resumable signature across block sizes');
    }
} finally {fclose($open['stream']);}
mp_check((glob($dir.'/*')?:[])===[],'stream retry creates no named projection');
$db->commit();
mp_reject(fn()=>$probe->mime($first));
$db->beginTransaction();
$fresh=new CmsMediaMimeProbe($db,$site);$before=$db->payloadReads;
mp_check($fresh->mime($alias)==='text/plain'&&$db->payloadReads===$before+1,'new snapshot verifies again');
$db->rollBack();
echo "PASS: $n media probe, payload reuse, integrity, cleanup and resumable signature checks.\n";
