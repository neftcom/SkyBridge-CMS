<?php
if (PHP_SAPI!=='cli') exit;
define('DR',sys_get_temp_dir().'/cms-media-usage-'.bin2hex(random_bytes(12)));
require_once dirname(__DIR__).'/system/storage/media-usage.php';
$n=0;
function mu_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function mu_reject(callable $fn,string $type): void {
    try {$fn();}catch(Throwable $e) {mu_check($e instanceof $type,'expected '.$type);return;}
    throw new LogicException('Expected rejection: '.$type);
}
function mu_old(array $paths,string $text): array {
    $out=[];
    foreach($paths as $p) if (str_contains($text,'files/'.$p)||str_contains($text,'media/'.$p)||(str_contains($p,'/')&&str_contains($text,$p))) $out[$p]=true;
    return $out;
}
function mu_compare(array $paths,string $text): void {
    $old=mu_old($paths,$text);$new=(new CmsFileReferenceMatcher($paths))->matches($text);
    ksort($old,SORT_STRING);ksort($new,SORT_STRING);mu_check($old===$new,'exact reference matching');
}
$paths=['a','a/a','a/a/a','a/a.txt','0','0/1','files/a','media/a','Документы/Отчёт 1.txt','media/0','a/a','x+?.txt','Case.txt',''];
foreach(['',"\0\xff",'files/a/a/a.txt media/a/a a/a/a','files/0 0/1 media/media/0','files/Case.txt files/case.txt','files/x+?.txt',
    'https://example.test/files/'.rawurlencode('Документы').'/'.rawurlencode('Отчёт 1.txt'),
    "before\0media/Документы/Отчёт 1.txt\xff files/a\0", 'unrelated bytes'] as $text) mu_compare($paths,sps_usage_text($text));
mu_compare([],'files/a');
mu_reject(fn()=>new CmsFileReferenceMatcher(["bad\0path"]),InvalidArgumentException::class);
mu_reject(fn()=>new CmsFileReferenceMatcher([[]]),InvalidArgumentException::class);
// Deterministic adversarial samples: prefixes, suffixes, overlapping paths,
// arbitrary binary bytes, repeated patterns, escaped source text.
mt_srand(73);
for($case=0;$case<120;++$case) {
    $paths=[];for($i=0;$i<80;++$i) {
        $parts=[];for($j=0,$len=mt_rand(1,5);$j<$len;++$j) $parts[]=str_repeat(chr(97+mt_rand(0,3)),mt_rand(1,4));
        $paths[]=implode('/',$parts);
    }
    $text='';for($i=0;$i<150;++$i) $text.=["\0","\xff",'files/','media/','', ' unrelated '][mt_rand(0,5)].$paths[mt_rand(0,count($paths)-1)];
    mu_compare($paths,$text);
}
$paths=[];for($i=0;$i<10000;++$i) $paths[]='catalog/folder-'.intdiv($i,100).'/entry-'.$i.'.pdf';
// Use a sparse subset, including the last path (no truncation by batch size).
$text=str_repeat('unrelated document text ',10000);for($i=0;$i<10000;$i+=300) $text.=' /files/'.$paths[$i];$text.=' /files/'.$paths[9999];
mu_compare($paths,$text);
mkdir(DR.'/data/media/folder',0700,true);mkdir(DR.'/templates/site',0700,true);mkdir(DR.'/modules/fixture',0700,true);
try {
    require_once __DIR__.'/media-record-fixture.php';
    $db=fixture_media_database(DR);
    $a=fixture_media($db,'folder/a.txt','test')['address'];
    $unicode=fixture_media($db,'folder/Отчёт.txt','test')['address'];
    $free=fixture_media($db,'free.txt','test')['address'];
    $template=DR.'/templates/site/view.php';$module=DR.'/modules/fixture/view.html';
    file_put_contents($template,'<a href="'.cms_media_url($a).'">file</a>');
    file_put_contents($module,'<a href="/files/%'.bin2hex($unicode[0]).substr($unicode,1).'">file</a>');
    $scan=sps_usage_references(DR,[$a,$unicode,$free],true);
    mu_check(!$scan['errors']&&$scan['references'][$a]===['templates/site/view.php'],'template references protected');
    mu_check($scan['references'][$unicode]===['modules/fixture/view.html']&&!$scan['references'][$free],'encoded module path protected, unrelated file free');
    mu_reject(fn()=>sps_usage_assert_movable(DR,[DR.'/data/media/folder/a.txt']),DomainException::class);
    sps_usage_assert_movable(DR,[DR.'/data/media/free.txt']);mu_check(true,'unreferenced selection permitted');
    $big=DR.'/templates/site/oversized.html';$handle=fopen($big,'wb');ftruncate($handle,16*1024*1024+1);fclose($handle);
    $scan=sps_usage_references(DR,[$free]);mu_check(count($scan['errors'])===1&&str_contains($scan['errors'][0],'oversized.html'),'existing audit budget fails closed');
    mu_reject(fn()=>sps_usage_assert_movable(DR,[DR.'/data/media/free.txt']),RuntimeException::class);
    unlink($big);
    mu_check(sps_record_read_bytes($template,false,null,filesize($template))===file_get_contents($template),'bounded physical read exact bytes');
    mu_reject(fn()=>sps_record_read_bytes($template,false,null,1),LengthException::class);
    mu_check(sps_record_read_bytes($big,true,null,1)===null,'optional missing source');
    mu_reject(fn()=>sps_record_read_bytes($big,false,null,1),RuntimeException::class);
    file_put_contents($big,'');mu_check(sps_record_read_bytes($big,false,null,0)==='','empty source with zero budget');
    unlink($big);symlink($template,$big);mu_reject(fn()=>sps_record_read_bytes($big,false,null,1024),RuntimeException::class);
    unlink($big);file_put_contents($big,"a\0\xffb");mu_check(sps_record_read_bytes($big,false,null,4)==="a\0\xffb",'binary source preserved');
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e)
        $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir(DR);
}
echo "PASS: $n multi-pattern reference equivalence, bounded record and fail-closed usage checks.\n";
