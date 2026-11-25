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
foreach (['https://sps-expert.com/files/news/a.pdf','http://www.sps-expert.com/files/news/a.pdf'] as $url)
    check_link(sps_publication_legacy_media_host(parse_url($url)),$url);
foreach (['https://sps-expert.com.evil.test/files/a','https://sps-expert.com:444/files/a','https://user@sps-expert.com/files/a','https://sps-expert.com/vid/'] as $url)
    check_link(!sps_publication_legacy_media_host(parse_url($url)),$url);
$resolve=static fn($raw)=>str_starts_with($raw,'https://sps-expert.com/files/')?'/files/canonical.pdf':null;
$before='<p>Original</p><!-- <a href="https://sps-expert.com/files/old.pdf">comment</a> --><a title="href=abc" data-href="https://sps-expert.com/files/old.pdf" href="https://sps-expert.com/files/old.pdf">Document</a><a href="https://example.org/x?a=1&amp;b=2">External</a>';
$want=str_replace(' href="https://sps-expert.com/files/old.pdf">Document',' href="/files/canonical.pdf">Document',$before);
check_link(sps_publication_render_media_links($before,$resolve)===$want,'only real href updated');
check_link(sps_publication_render_media_links("<a href='https://sps-expert.com/files/old.pdf'>x</a>",$resolve)==='<a href="/files/canonical.pdf">x</a>','single quotes');
check_link(sps_publication_render_media_links('<script>"<a href=\'https://sps-expert.com/files/old.pdf\'>"</script>',$resolve)==='<script>"<a href=\'https://sps-expert.com/files/old.pdf\'>"</script>','script ignored');
echo "PASS: $n publication link checks\n";
