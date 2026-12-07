<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/modules/news-digest/source-catalog.php';
require_once dirname(__DIR__).'/modules/news-digest/dedup.php';
require_once dirname(__DIR__).'/modules/news-digest/queue-state.php';
// Isolated fixtures for policy and identity rules, not a live feed/model test.
function sps_digest_manual(array $item): bool {return ($item['kind'] ?? '')==='manual-text';}
function sps_digest_import_keys(array $item): array {return sps_digest_fingerprints($item);}
function sps_digest_document_identity(string $url): string {
    return preg_match('~^https://publication\.pravo\.gov\.ru/document/(\d+)$~',$url,$m)?'pravo:'.$m[1]:'';
}
$n=0;function check_policy($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$state=['sources'=>['https://protect.gost.ru/','https://example.test/feed'],'source_types'=>['https://protect.gost.ru/'=>'page']];
$state['search_policy']=sps_digest_policy_input(['sections'=>['sp','science','other','minstroy'],'include_words'=>'геомехан*;rock mass;steel truss*','exclude_words'=>'real estate','keyword_mode'=>'any']);
$p=$state['search_policy'];
check_policy(sps_digest_listing_pages('https://protect.gost.ru/',$state)===['https://protect.gost.ru/sp/','https://protect.gost.ru/sp/changes'],'only SP listing endpoints');
check_policy(sps_digest_filter_reason(['title'=>'Поправка к ГОСТ Р 12345-2024','excerpt'=>'геомеханика'],$state)!=='','GOST title rejected');
check_policy(sps_digest_filter_reason(['url'=>'https://protect.gost.ru/gost/changesdetails/abc','title'=>'Новая редакция','excerpt'=>'геомеханика'],$state)!=='','GOST URL rejected');
check_policy(sps_digest_filter_reason(['title'=>'Изменение СП 22.13330.2016','excerpt'=>'геомеханика'],$state)==='','SP allowed');
check_policy(sps_digest_filter_reason(['title'=>'Приказ Ростехнадзора № 41','excerpt'=>'геомеханика'],$state)!=='','disabled agency');
check_policy(sps_digest_filter_reason(['title'=>'Приказ Минстроя № 41','excerpt'=>'геомеханика'],$state)==='','enabled agency');
check_policy(sps_digest_filter_reason(['title'=>'ГЕОМЕХАНИЧЕСКИЕ расчёты'],$state)==='','case-insensitive stems');
check_policy(sps_digest_filter_reason(['title'=>'Rock mass and real estate'],$state)!=='','exclusion wins');
check_policy(sps_digest_filter_reason(['title'=>'Birock massing'],$state)!=='','word boundaries');
check_policy(sps_digest_filter_reason(['title'=>'Test'],$state)!=='','placeholder rejected');
check_policy(sps_digest_filter_reason(['kind'=>'manual-text','title'=>'Test'],$state)==='','manual selection remains explicit');
$disabled=$state;$disabled['disabled_sources']=['https://example.test/feed','@engineering'];
check_policy(!sps_digest_source_active($disabled,'https://example.test/feed'),'disabled source');
check_policy(!sps_digest_telegram_source_active($disabled,'-100123456','engineering'),'disabled Telegram alias');
check_policy(count($disabled['sources'])===2 && count(sps_digest_active_source_lines($disabled))===1,'configuration preserved');
check_policy(sps_digest_policy_revision($state)!==sps_digest_policy_revision($disabled),'disable changes revision');
$all=$state;$all['search_policy']['mode']='all';
check_policy(sps_digest_filter_reason(['title'=>'Rock mass'],$all)!=='','all keyword mode');
check_policy(sps_digest_filter_reason(['title'=>'Rock mass and steel trusses: геомеханика'],$all)==='','all keywords present');
check_policy(sps_digest_filter_reason(['source'=>'https://regulation.gov.ru/api/public/Rss/','title'=>'тест','excerpt'=>'ID проекта: 01/02/11-26/00173330'],[])!=='','actual test entry rejected');
check_policy(sps_digest_filter_reason(['source'=>'https://regulation.gov.ru/api/public/Rss/','title'=>'Порядок назначения выплат','excerpt'=>'ID проекта: 123 Процедура: Независимая антикоррупционная экспертиза'],$state)!=='','explicit policy filters unrelated material');
check_policy(sps_digest_filter_reason(['title'=>'A recipe for bread','kind'=>'rss'],[])==='','no imposed subject filter');
check_policy(sps_digest_filter_reason(['kind'=>'crossref','title'=>'Stiffness Reduction in Steel Trusses','source'=>'https://www.mdpi.com/rss/journal/buildings'],$state)==='','configured subject retained for AI');
$a=['url'=>'https://example.test/news/1?utm_source=a','title'=>'Новый способ расчета устойчивости крепи горных выработок','date'=>'2026-11-27','added'=>1];
$b=array_replace($a,['url'=>'http://example.test/news/1#fragment','added'=>2]);
$c=array_replace($a,['url'=>'https://another.test/news/123','added'=>3]);
$d=array_replace($a,['url'=>'https://another.test/news/124','date'=>'2026-11-28','added'=>4]);
check_policy(sps_digest_canonical_url($a['url'])===sps_digest_canonical_url($b['url']),'canonical link');
check_policy(sps_digest_duplicate_ids(['a'=>$a,'b'=>$b,'c'=>$c,'d'=>$d],[])===['b'=>true,'c'=>true],'cross source duplicate and independent date');
check_policy(sps_digest_duplicate_ids(['a'=>$a,'b'=>$b],['b'=>'receipt'])===['a'=>true],'published wins');
check_policy(sps_digest_duplicate_ids(['a'=>$a],[],array_fill_keys(sps_digest_fingerprints($a),true))===['a'=>true],'archive wins');
$e=array_replace($a,['url'=>'https://publication.pravo.gov.ru/document/100']);$g=array_replace($a,['url'=>'https://publication.pravo.gov.ru/document/101']);
check_policy(sps_digest_duplicate_ids(['e'=>$e,'g'=>$g],[])===[],'different official IDs retained');
$q=sps_digest_queue_partition(['a'=>$a,'b'=>$b,'c'=>$c,'d'=>$d],['a'=>'receipt'],static fn($item)=>$item['added']===4,static fn($item,$id)=>$id==='b'?'Повтор':'');
check_policy(isset($q['transferred']['a'],$q['excluded']['b'],$q['pending']['c'],$q['ready']['d']),'separate editorial stages');
$samples=[
    [['source'=>'https://example.test/feed','title'=>'Rock mass'],$disabled,'probe_disabled'],
    [['title'=>'Test'],[],'filter_service'],
    [['title'=>'Rock mass and real estate'],$state,'filter_excluded_word'],
    [['title'=>'Birock massing'],$state,'filter_missing_words'],
    [['title'=>'Приказ Ростехнадзора № 41'],$state,'filter_section']
];
foreach(['ru','en','de','fr','it','be'] as $lang) {
    $labels=sps_digest_sections_labels($lang);
    check_policy(array_keys($labels)===sps_digest_section_keys(),'stable section keys '.$lang);
    foreach($labels as $key=>$label) check_policy($label!==''&&$label!=='section_'.$key,'translated section '.$lang);
    foreach($samples as [$item,$settings,$code]) {
        $issue=sps_digest_filter_issue($item,$settings);
        check_policy(($issue[0]??null)===$code,'stable filter identity '.$lang);
        $message=sps_digest_filter_reason($item,$settings,$lang);
        check_policy($message!==''&&$message!==$code&&!str_contains($message,'%s'),'localized filter reason '.$lang);
        if($code==='filter_excluded_word') check_policy(str_contains($message,'real estate'),'keyword retained');
    }
}
echo "PASS: $n policy, source, duplicate, queue and locale checks.\n";
