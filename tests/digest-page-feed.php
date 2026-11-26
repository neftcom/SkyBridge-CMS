<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/news-digest/feeds.php';
function page_check($ok,$message){if(!$ok)throw new LogicException($message);}
page_check(sps_digest_page_url('/docs/123','https://www.minstroyrf.gov.ru/docs/')==='https://www.minstroyrf.gov.ru/docs/123','relative doc');
page_check(sps_digest_page_url('https://evil.example/docs/123','https://www.minstroyrf.gov.ru/docs/')==='','foreign host rejected');
page_check(sps_digest_page_date('2026-11-26T10:00:00+03:00')==='2026-11-26','explicit event date');
page_check(sps_digest_page_date('26 ноября')==='','unknown year not invented');
page_check(sps_digest_page_date('26 ноября 2026 г.')==='2026-11-26','explicit Russian date');
page_check(sps_digest_page_date('31 февраля 2026')==='','invalid Russian date');
page_check(sps_digest_page_date('2026-02-30')==='','invalid date');
page_check(sps_digest_document_identity('https://publication.pravo.gov.ru/document/0001202503180008')==='pravo:0001202503180008' && sps_digest_document_identity('http://publication.pravo.gov.ru/file/pdf?eoNumber=0001202503180008')==='pravo:0001202503180008','same official act identity');
page_check(sps_digest_document_identity('https://www.minstroyrf.gov.ru/docs/')==='','list is not a publication identity');
page_check(sps_digest_text('<p> А &amp; Б </p>',500)==='А & Б','normalized text');
page_check(sps_digest_text('АБВ',2)==='АБ','multibyte truncation');
$long=str_repeat('Я',100001);
page_check(sps_digest_text($long,100000)===str_repeat('Я',100000),'PCRE quantifier limit must not truncate large page text');
if (!class_exists('DOMDocument')) {echo "SKIP: page parsing requires DOM; URL/date checks passed.\n";exit;}
$g='https://protect.gost.ru/gost/';
$html='<table><tr><td><a href="/gost/details/18546629-c4ea-4b12-82e7-7db3b7d3b4a6">ПНСТ 1026-2025</a></td><td>Рекультивация</td><td>Принят</td></tr></table>';
$r=sps_digest_page_parse($html,$g,'https://protect.gost.ru/');
page_check(count($r)===1 && str_contains($r[0]['title'],'Рекультивация'),'standards table');
$e='<article><h3>Инженерный вебинар</h3><time datetime="2026-11-26T10:00:00+03:00"></time><a href="/webinars/test">Подробнее</a></article>';
$r=sps_digest_page_parse($e,'https://nelin.ru/','https://nelin.ru/',true);
page_check(count($r)===1 && $r[0]['kind']==='event' && $r[0]['date']==='' && $r[0]['event_date']==='2026-11-26','event and publication dates separate');
try{sps_digest_page_parse('<html><body>Ошибка</body></html>',$g,$g);throw new LogicException('unexpected silent empty result');}catch(RuntimeException $expected){}
echo "PASS: page parser fixtures, URL scope, event date and failure handling.\n";
