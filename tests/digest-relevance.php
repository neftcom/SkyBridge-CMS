<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/news-digest/relevance.php';
$n=0;
function relevance_check($ok,$message) {global $n;if (!$ok) throw new LogicException($message);++$n;}
$item=['title'=>'Расчет крепи шахтного ствола','excerpt'=>'Модель устойчивости крепи методом конечных элементов.',
    'source_text'=>'Предложена методика инструментального мониторинга.'];
$source=sps_digest_selection_input($item);
relevance_check(SPS_DIGEST_MIN_RELEVANCE===85,'strict cutoff');
relevance_check(sps_digest_evidence_supported($source,$item['title']),'title evidence');
relevance_check(sps_digest_evidence_supported($source,'Модель устойчивости крепи'),'excerpt evidence');
relevance_check(sps_digest_evidence_supported($source,'методика инструментального мониторинга'),'source evidence');
foreach ([null,[],123,'крепь','проектирование','Расчет крепи шахты','Устойчивость борта карьера',str_repeat('x',501),"Расчет крепи\nшахтного ствола"] as $bad)
    relevance_check(!sps_digest_evidence_supported($source,$bad),'invalid or invented citation');
$old=$item+['review'=>['matches'=>['engineering'=>['score'=>95,'reason'=>'No quote']]]];
relevance_check(!sps_digest_review_supported($old),'old review cannot authorize a draft');
$base=$item+['review'=>['matches'=>['engineering'=>['score'=>85,'reason'=>'Profile match','evidence'=>$item['title']]]]];
relevance_check(sps_digest_review_supported($base),'minimum accepted review');
foreach ([84,60,101,'95',null] as $bad) {
    $candidate=$base;$candidate['review']['matches']['engineering']['score']=$bad;
    relevance_check(!sps_digest_review_supported($candidate),'invalid score blocks draft');
}
$changed=$base;$changed['title']='Общий порядок предоставления субсидий';
relevance_check(!sps_digest_review_supported($changed),'changed source invalidates old evidence');
$bad=$base;$bad['review']['matches']['other']=['score'=>98,'evidence'=>'Геомеханическая модель отсутствует'];
relevance_check(!sps_digest_review_supported($bad),'all selected topics require evidence');
relevance_check(!sps_digest_review_supported($item),'no review no automatic draft');
relevance_check(sps_digest_selection_input(['title'=>[],'excerpt'=>null])===['title'=>'','excerpt'=>'','source_text'=>''],'malformed source fields');
echo "PASS: $n strict relevance and evidence checks.\n";
