<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/publication-links.php';
$n=0;function check_link($ok,$label) {global $n;if (!$ok) throw new LogicException($label);++$n;}
$cases=[
 'https://example.org/Раздел%20№1.zip'=>'https://example.org/%D0%A0%D0%B0%D0%B7%D0%B4%D0%B5%D0%BB%20%E2%84%961.zip',
 'https://example.org/Пояснительная%20записка.zip'=>'https://example.org/%D0%9F%D0%BE%D1%8F%D1%81%D0%BD%D0%B8%D1%82%D0%B5%D0%BB%D1%8C%D0%BD%D0%B0%D1%8F%20%D0%B7%D0%B0%D0%BF%D0%B8%D1%81%D0%BA%D0%B0.zip',
 'https://example.org/p?x=1&amp;y=2'=>'https://example.org/p?x=1&y=2',
 ' https://example.org/a%20b.pdf '=>'https://example.org/a%20b.pdf',
 'https://rst.gov.ru:8443/file-service/file/load/123'=>'https://rst.gov.ru:8443/file-service/file/load/123',
 'https://example.org/doc?x=тест'=>'https://example.org/doc?x=%D1%82%D0%B5%D1%81%D1%82',
 'javascript:alert(1)'=>'','https://user:pass@example.org/a'=>'','//example.org/a'=>'',
 'https://example.org/a"onclick="x'=>'','https://example.org/a\\b'=>'','https://пример.рф/a'=>'',
];
foreach ($cases as $input=>$want) check_link(sps_publication_external_url($input)===$want,$input);
$resolve=static fn($raw)=>str_starts_with($raw,'https://example.test/files/')?'/files/canonical.pdf':null;
$before='<p>Original</p><!-- <a href="https://example.test/files/old.pdf">comment</a> --><a title="href=abc" data-href="https://example.test/files/old.pdf" href="https://example.test/files/old.pdf">Document</a><a href="https://example.org/x?a=1&amp;b=2">External</a>';
$want=str_replace(' href="https://example.test/files/old.pdf">Document',' href="/files/canonical.pdf">Document',$before);
check_link(sps_publication_render_media_links($before,$resolve)===$want,'only real href updated');
check_link(sps_publication_render_media_links("<a href='https://example.test/files/old.pdf'>x</a>",$resolve)==='<a href="/files/canonical.pdf">x</a>','single quotes');
check_link(sps_publication_render_media_links('<script>"<a href=\'https://example.test/files/old.pdf\'>"</script>',$resolve)==='<script>"<a href=\'https://example.test/files/old.pdf\'>"</script>','script ignored');
$root=sys_get_temp_dir().'/cms-links-'.bin2hex(random_bytes(8));
mkdir($root.'/data/media',0700,true);
$previous=getenv('SPS_SITE_URL');putenv('SPS_SITE_URL=https://example.test');
try {
    foreach (['https://example.test/files/a.pdf','/files/a.pdf','files/a.pdf'] as $url)
        check_link(sps_publication_local_media_html('<a href="'.$url.'">A</a>',$root)==='<a href="/files/a.pdf">A</a>','local file identity');
    foreach (['https://else.test/files/a.pdf','/files/%2e%2e/config.dat'] as $url) {
        $html='<a href="'.$url.'">A</a>';check_link(sps_publication_local_media_html($html,$root)===$html,'foreign or invalid link unchanged');
    }
} finally { $previous===false?putenv('SPS_SITE_URL'):putenv('SPS_SITE_URL='.$previous);rmdir($root.'/data/media');rmdir($root.'/data');rmdir($root); }
echo "PASS: $n publication link checks\n";
