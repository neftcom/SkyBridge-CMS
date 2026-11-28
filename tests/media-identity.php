<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/media-identity.php';
$n=0;
function media_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Media identity check '.($n+1));++$n;}
$cases=['/files/a%20b.pdf'=>'/files/a%20b.pdf','/files/a b.pdf'=>'/files/a%20b.pdf','/files/%D0%B0.pdf'=>'/files/%D0%B0.pdf',
    '/files/folder%2Fa.pdf'=>'/files/folder/a.pdf','/files/a%2Bb.txt'=>'/files/a%2Bb.txt','/files/a%26b.txt'=>'/files/a%26b.txt'];
foreach($cases as $input=>$expected) media_check(cms_media_reference_key($input)===$expected);
foreach(['/files/','/files/../a.pdf','/files/%2e%2e/a.pdf','/files/.hidden/a','/files/a//b','/files/%2Fa',
    '/files/a%00.txt','/files/a%25.txt','/files/a%5c.txt','/files/a%3f.txt','/files/a%23.txt','/files/a%ff.txt',
    '/files/a%2','/files/a.pdf?x=1','/files/a.pdf#x','https://example.test/files/a.pdf','/files/a/'] as $bad) {
    try {cms_media_reference_key($bad);throw new LogicException('Invalid path accepted: '.$bad);}
    catch(InvalidArgumentException $e) {media_check(true);}
}
foreach(['0','collection-a','a/b','/files/a%20b.pdf','Имя'] as $key) media_check(cms_media_owner_key($key));
foreach(['',"a\0b","a\nb","\xff",null,[]] as $key) media_check(!cms_media_owner_key($key));
echo "PASS: $n canonical file identity and ownership checks.\n";
