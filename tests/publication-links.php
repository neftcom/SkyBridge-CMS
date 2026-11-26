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
// All authored bodies share this resolver. No CMS or external network needed.
$root=sys_get_temp_dir().'/sps-link-test-'.bin2hex(random_bytes(8));
mkdir($root.'/data/media/news',0700,true);
mkdir($root.'/data/modules/newstape',0700,true);
$old='news/news_123.pdf';$new='news/news_123__'.str_repeat('a',32).'.pdf';
file_put_contents($root.'/data/media/'.$new,'fixture');
$map=$root.'/data/modules/newstape/media-aliases.json';
file_put_contents($map,json_encode(['schema'=>'sps.media.aliases','version'=>1,'aliases'=>[$old=>$new]]));
$previous=getenv('SPS_SITE_URL');putenv('SPS_SITE_URL=https://example.test');
try {
    $markup='<a href="https://sps-expert.com/files/'.$old.'?x=1&amp;y=2#page=3">PDF</a>';
    $expected='<a href="/files/'.$new.'?x=1&amp;y=2#page=3">PDF</a>';
    check_link(sps_publication_local_media_html($markup,$root)===$expected,'alias and PDF fragment');
    check_link(sps_publication_local_media_html($expected,$root)===$expected,'idempotent output');
    foreach (['https://example.test/files/','http://www.sps-expert.com/files/','/files/','files/'] as $prefix)
        check_link(sps_publication_local_media_html('<a href="'.$prefix.$old.'">A</a>',$root)==='<a href="/files/'.$new.'">A</a>','same-site media');
    foreach (['https://else.test/files/'.$old,'https://sps-expert.com.evil.test/files/'.$old,
        'https://sps-expert.com:444/files/'.$old,'https://user@sps-expert.com/files/'.$old,'/files/%2e%2e/config.dat',
        '/news?id-news=one','#top'] as $url) {
        $html='<a href="'.$url.'">A</a>';
        check_link(sps_publication_local_media_html($html,$root)===$html,'unrelated or invalid URL not rewritten');
    }
    check_link(sps_publication_local_media_html('<a href="https://sps-expert.com/files/paper/missing.pdf">A</a>',$root)==='<a href="/files/paper/missing.pdf">A</a>','missing file remains local');
    check_link(sps_publication_local_media_html('<a href="files/paper/Отчет 1.pdf#page=2">A</a>',$root)==='<a href="/files/paper/%D0%9E%D1%82%D1%87%D0%B5%D1%82%201.pdf#page=2">A</a>','encoded path');
    $literal='<!-- '.$markup.' --><script>'.$markup.'</script><div data-href="https://sps-expert.com/files/'.$old.'">text</div>';
    check_link(sps_publication_local_media_html($literal,$root)===$literal,'ignore inactive markup');
    unlink($root.'/data/media/'.$new);
    check_link(sps_publication_local_media_html($markup,$root)==='<a href="/files/'.$old.'?x=1&amp;y=2#page=3">PDF</a>','missing alias target remains local');
} finally {
    $previous===false?putenv('SPS_SITE_URL'):putenv('SPS_SITE_URL='.$previous);
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $entry) $entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir($root);
}
echo "PASS: $n publication link checks\n";
