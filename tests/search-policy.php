<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/search-policy.php';
require dirname(__DIR__).'/system/page-composition.php';
$count=0;
function policy_check(bool $ok): void {global $count;if (!$ok) throw new LogicException('Search policy check failed.');++$count;}
function policy_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException $e){policy_check(true);return;}throw new LogicException('Invalid policy accepted.');}
$registry=[
    'alpha'=>['files'=>true,'types'=>['alpha'=>['fields'=>['title','summary','text'],'label'=>'title']]],
    'beta'=>['files'=>false,'types'=>['beta'=>['fields'=>['title'],'label'=>'title']]]
];
$catalog=cms_search_policy_catalog($registry);
policy_check($catalog===['disabled'=>['alpha','beta'],'files_off'=>['alpha'],'omit'=>['alpha|alpha|summary','alpha|alpha|text']]);
$policy=cms_search_policy_normalize(['disabled'=>['beta','beta'],'files_off'=>['alpha'],'omit'=>['alpha|alpha|text']],$catalog);
policy_check($policy['disabled']===['beta']);
$effective=cms_search_policy_effective($registry,$policy);
policy_check(array_keys($effective)===['alpha']&&!$effective['alpha']['files']);
policy_check($effective['alpha']['types']['alpha']['fields']===['title','summary']);
policy_check($registry['alpha']['files']&&count($registry)===2);
foreach([['disabled'=>['other']],['files_off'=>['beta']],['omit'=>['alpha|alpha|title']],['omit'=>['alpha|alpha|secret']],['omit'=>[['text']]],['unknown'=>[]],['disabled'=>'alpha']] as $bad)
    policy_reject(fn()=>cms_search_policy_normalize($bad,$catalog));
policy_check(cms_search_policy_normalize(['disabled'=>['removed','beta']],$catalog,false)['disabled']===['beta']);
policy_check(cms_search_policy_revision($registry,$policy)!==cms_search_policy_revision($registry,cms_search_policy_normalize([],$catalog)));
$tab=['id'=>'news','title'=>'My tab','html'=>'<p>Text</p>','blocks'=>[],'appearance'=>'standard','uid'=>str_repeat('a',32)];
$record=['composition_version'=>1,'page_view'=>'tabs','page_tabs'=>[$tab],'page_blocks'=>[]];
policy_check(cms_page_authored_tabs($record)===[$tab]);
$record['page_view']='simple';policy_check(cms_page_authored_tabs($record)===[]);
echo "PASS: $count manifest policy and authored page checks.\n";
