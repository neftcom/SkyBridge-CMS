<?php
// Synthetic rule text/editions only. Native core dispatcher, real SQL, ACL and
// session lookup. No model connection or classical-corpus qualification.
if(PHP_SAPI!=='cli') exit(2);
require __DIR__.'/astro-calculations-account.php';
require DR.'/modules/astro-interpretation/store.php';
require_once DR.'/modules/astro-interpretation/permissions.php';
require DR.'/modules/astro-interpretation/explain.php';
require_once DR.'/modules/astro-calculations/interpretation-facts.php';
function rules_check($ok,$msg): void {if(!$ok) throw new LogicException($msg);}
function rules_reject(callable $fn,string $code): void {
    try {$fn();}catch(AstroRulesInput|AstroRulesUnavailable $e){rules_check($e->getMessage()===$code,$code.' vs '.$e->getMessage());return;}
    throw new LogicException('Expected '.$code);
}
$package=cms_module_package('astro-interpretation');
$calcPackage=cms_module_package('astro-calculations');
rules_check($package['requires']===[]&&$package['group']==='ai'&&$package['storage']==='sql','Autonomous rules module');
rules_check(!cms_module_requested_state(cms_module_extension_definition($package),[],'astro-interpretation'),'Disabled by default');
rules_check($package['provides_operations']['evaluate']['fields']['facts']===$calcPackage['provides_operations']['interpretation_facts']['result']['facts'],'Typed core binding');
rules_check(!isset($package['capabilities']['ai']['tasks']['explain-reviewed']['operations']),'No model tools');
rules_check($package['permissions']===mod_astro_interpretation__permission_names(),'Every profile and topic declares a stable permission');
$tx(static function(PDO $db): void {
    cms_module_prepare_inside($db,'astro-interpretation');
    cms_query($db,"UPDATE core_records SET payload=? WHERE space='core' AND record_key='module-state.dat'",[json_encode(['astro-calculations'=>true,'astro-interpretation'=>true],JSON_THROW_ON_ERROR)]);
    foreach([1,2] as $i)foreach(mod_astro_interpretation__permission_names() as $permission)
        cms_query($db,'INSERT INTO core_account_individual_permissions(account_id,permission) VALUES(?,?)',[$i,'module.astro-interpretation.'.$permission]);
});
$_COOKIE['__Host-cms_user']=$tokens[1];
$source=['id'=>'fixture-source','work'=>'Synthetic test reference, not a classical text','edition'=>'Fixture version 1','locator'=>'Test 1','reference_url'=>'https://example.test/fixture','rights_basis'=>'Original synthetic fixture','ai_allowed'=>true];
$yes=['op'=>'position','body'=>'sun','field'=>'sign','equals'=>$a['positions'][0]['sign']];
$no=['op'=>'position','body'=>'sun','field'=>'sign','equals'=>($a['positions'][0]['sign']%12)+1];
$rule=static fn(string $id,array $when,string $polarity='context')=>['id'=>$id,'title'=>'Test '.$id,'when'=>$when,'meaning'=>'Synthetic test meaning '.$id,'source_ids'=>['fixture-source'],'polarity'=>$polarity];
$set=['format'=>1,'profile'=>'jyotish-natal','title'=>'Synthetic rule pack','sources'=>[$source],
    'rules'=>[$rule('matched',$yes,'support'),$rule('not-matched',$no),$rule('counter',['op'=>'not','child'=>$no],'counter'),
        $rule('nested',['op'=>'all','children'=>[$yes,['op'=>'any','children'=>[$no,$yes]]]])]];
$facts=mod_astro_calculations__interpretation_facts($a);
rules_check(cms_core_api_type($facts,$package['provides_operations']['evaluate']['fields']['facts']),'Projection matches contract');
$raw=json_encode($facts,JSON_THROW_ON_ERROR);
foreach(['local_time','latitude','longitude','chart_id','account_id','snapshot_sha256','Fixture <script>','2024-10-27'] as $private)
    rules_check(!str_contains($raw,$private),'No private field '.$private);
$evaluated=mod_astro_interpretation__evaluate($facts,$set);
rules_check($evaluated['counts']===['matched'=>3,'not_matched'=>1,'unknown'=>0],'Nested rule truth');
rules_check($evaluated['rules'][1]['meaning']===''&&$evaluated['rules'][1]['source_ids']===[],'Unmatched rule does not claim interpretation');
$west=$set;$west['profile']='western-horary';
$unknown=['op'=>'position','body'=>'moon','field'=>'nakshatra','equals'=>1];
$west['rules']=[$rule('unknown',['op'=>'not','child'=>$unknown]),$rule('all',['op'=>'all','children'=>[$unknown,['op'=>'asc_sign','equals'=>(mod_astro_calculations__sign((float)$b['ascendant'])%12)+1]]]),$rule('any',['op'=>'any','children'=>[$unknown,['op'=>'asc_sign','equals'=>mod_astro_calculations__sign((float)$b['ascendant'])]]])];
$westernFacts=mod_astro_calculations__interpretation_facts($b);
rules_check(mod_astro_interpretation__evaluate($westernFacts,$west)['counts']===['matched'=>1,'not_matched'=>1,'unknown'=>1],'Three-valued logic including NOT');
// Same-version rule graph: forward references, exceptions, provenance.
$refRule=static fn(string $id):array=>['op'=>'rule','id'=>$id];
$depSet=$set;$depSet['sources'][]=array_replace($source,['id'=>'restricted','ai_allowed'=>false]);
$depSet['rules']=[
    $rule('derived',['op'=>'all','children'=>[$refRule('base'),['op'=>'not','child'=>$refRule('excluded')]]],'support'),
    $rule('chain',$refRule('derived')),
    $rule('base',$yes),
    array_replace($rule('excluded',$no),['source_ids'=>['restricted']]),
    $rule('blocked',$refRule('excluded')),
    $rule('alternate',['op'=>'any','children'=>[$yes,$refRule('excluded')]])
];
$dependent=mod_astro_interpretation__evaluate($facts,$depSet);
rules_check(array_column($dependent['rules'],'id')===array_column($depSet['rules'],'id'),'Presentation order unchanged');
rules_check(array_column($dependent['rules'],'state')===['matched','matched','matched','not_matched','not_matched','matched'],'Forward, transitive, negative and alternate dependencies');
foreach([0,1,5] as $i) rules_check($dependent['rules'][$i]['source_ids']===['fixture-source','restricted'],'Conservative source closure');
rules_check($dependent['rules'][2]['source_ids']===['fixture-source']&&$dependent['rules'][3]['source_ids']===[],'Independent and unmatched rules');
rules_reject(fn()=>mod_astro_interpretation__ai_messages($dependent,'ru'),'ai_rights_denied');
$westDep=$west;$westDep['rules']=[
    $rule('negative',['op'=>'not','child'=>$refRule('missing-fact')]),
    $rule('missing-fact',$unknown),
    $rule('or-true',['op'=>'any','children'=>[$refRule('missing-fact'),['op'=>'asc_sign','equals'=>$westernFacts['asc_sign']]]]),
    $rule('and-false',['op'=>'all','children'=>[$refRule('missing-fact'),['op'=>'asc_sign','equals'=>($westernFacts['asc_sign']%12)+1]]])
];
rules_check(array_column(mod_astro_interpretation__evaluate($westernFacts,$westDep)['rules'],'state')===
    ['unknown','unknown','matched','not_matched'],'Unknown propagated through dependencies');
foreach([
    [$rule('first',$refRule('missing'))],
    [$rule('first',$refRule('first'))],
    [$rule('first',$refRule('second')),$rule('second',['op'=>'not','child'=>$refRule('first')])],
    [$rule('first',['op'=>'any','children'=>[$yes,$refRule('first')]])]
] as $invalid) {
    $bad=$set;$bad['rules']=$invalid;
    rules_reject(fn()=>mod_astro_interpretation__ruleset($bad),'invalid_condition');
}
$conflictSet=$set;
$conflictSet['rules']=[
    $rule('contextual',['op'=>'context','field'=>'ayanamsa','equals'=>$facts['ayanamsa']],'support'),
    $rule('counter',$yes,'counter'),
    $rule('collision',['op'=>'conflict','a'=>'contextual','b'=>'counter'],'conflict')
];
$conflictResult=mod_astro_interpretation__evaluate($facts,$conflictSet);
rules_check(array_column($conflictResult['rules'],'state')===['matched','matched','matched'],'Explicit simultaneous conflict');
rules_check($conflictResult['conflicts']===[['rule_id'=>'collision','a'=>'contextual','b'=>'counter','state'=>'matched']],
    'Explicit conflict edge returned without model inference');
$conflictMessages=json_decode(mod_astro_interpretation__ai_messages($conflictResult,'ru')[1]['content'],true,32,JSON_THROW_ON_ERROR);
rules_check($conflictMessages['active_conflicts']===[['rule_id'=>'collision','a'=>'contextual','b'=>'counter']],
    'Only active conflict edges sent to AI');
$conflictPayload=['items'=>[],'synthesis'=>['rule_ids'=>['contextual','counter','collision'],
    'conflict_rule_ids'=>['collision'],'text'=>'Synthetic unresolved conflict.']];
foreach($conflictResult['rules'] as $row) $conflictPayload['items'][]=['rule_id'=>$row['id'],'text'=>'Synthetic explanation.'];
rules_check(mod_astro_interpretation__ai_result(json_encode($conflictPayload),$conflictResult)['synthesis']['conflict_rule_ids']===['collision'],
    'Active conflict identifiers preserved');
$bad=$conflictPayload;$bad['synthesis']['conflict_rule_ids']=[];
rules_reject(fn()=>mod_astro_interpretation__ai_result(json_encode($bad),$conflictResult),'invalid_ai_response');
$classicalDraft=mod_astro_interpretation__ruleset(json_decode(file_get_contents(DR.'/docs/veda/rule-drafts/phaladipika-7-26-29.json'),
    true,32,JSON_THROW_ON_ERROR));
rules_check(count($classicalDraft['rules'])===14&&!$classicalDraft['sources'][0]['ai_allowed'],
    'Classical draft validates without automatic AI rights or approval');
$topicSet=$set;$topicSet['rules']=[$rule('topic',['op'=>'context','field'=>'question_topic','equals'=>'work'])];
$unfocused=mod_astro_interpretation__evaluate($facts,$topicSet);
$focused=mod_astro_interpretation__evaluate($facts,$topicSet,'work');
rules_check($unfocused['counts']['unknown']===1&&$focused['counts']['matched']===1&&
    $unfocused['facts_sha256']===$focused['facts_sha256']&&$unfocused['context_sha256']!==$focused['context_sha256'],
    'Question focus is explicit and independent of the chart digest');
rules_check(mod_astro_interpretation__evaluate($facts,$topicSet,'travel')['counts']['not_matched']===1,'Different question topic');
rules_reject(fn()=>mod_astro_interpretation__evaluate($facts,$topicSet,'free-text-question'),'invalid_rule_value');
$conflictSet['rules'][1]['when']=$no;
rules_check(mod_astro_interpretation__evaluate($facts,$conflictSet)['rules'][2]['state']==='not_matched','Conflict requires both');
$conflictSet['rules'][2]['when']['b']='missing';
rules_reject(fn()=>mod_astro_interpretation__ruleset($conflictSet),'invalid_condition');
$unknownConflict=$west;
$unknownConflict['rules']=[$rule('contextual',['op'=>'context','field'=>'zodiac','equals'=>'tropical'],'support'),
    $rule('missing-fact',$unknown,'counter'),
    $rule('collision',['op'=>'conflict','a'=>'contextual','b'=>'missing-fact'],'conflict')];
rules_check(mod_astro_interpretation__evaluate($westernFacts,$unknownConflict)['rules'][2]['state']==='unknown','Unknown conflict is not false');
$chain=$set;$chain['rules']=[];
for($i=0;$i<255;++$i) $chain['rules'][]=$rule('r-'.$i,$refRule('r-'.($i+1)));
$chain['rules'][]=$rule('r-255',$yes);
rules_check(mod_astro_interpretation__evaluate($facts,$chain)['counts']['matched']===256,'Bounded long chain');
rules_reject(fn()=>mod_astro_interpretation__evaluate($westernFacts,$set),'profile_mismatch');
$bad=$facts;$bad['birth_date']='2000-01-01';rules_reject(fn()=>mod_astro_interpretation__evaluate($bad,$set),'invalid_facts');
$bad=$set;$bad['rules'][0]['when']=['op'=>'execute','command'=>'echo'];rules_reject(fn()=>mod_astro_interpretation__ruleset($bad),'invalid_condition');
$bad=$set;$bad['sources'][]=$source;rules_reject(fn()=>mod_astro_interpretation__ruleset($bad),'invalid_source');
$bad=$set;$bad['rules'][0]['source_ids']=['missing'];rules_reject(fn()=>mod_astro_interpretation__ruleset($bad),'invalid_source');
$bad=$set;$bad['rules'][0]['when']=['op'=>'aspect','a'=>'sun','b'=>'moon','angle'=>60,'max_orb_micros'=>9000000,'phase'=>'any'];rules_reject(fn()=>mod_astro_interpretation__ruleset($bad),'invalid_rule_value');
$catalog=static fn()=>cms_core_api_call('module.astro-interpretation.catalog',['profile'=>'jyotish-natal','page'=>1],$context,1);
$version=$tx(fn($db)=>mod_astro_interpretation__create($db,'fixture',0,$set));
rules_check($catalog()['total']===0,'Draft omitted from account catalog');
rules_check($version===1,'Draft creation');
rules_reject(fn()=>$tx(fn($db)=>mod_astro_interpretation__evaluate_approved($db,'fixture',1,$facts)),'ruleset_unavailable');
rules_reject(fn()=>$tx(fn($db)=>mod_astro_interpretation__create($db,'fixture',0,$set)),'ruleset_changed');
rules_reject(fn()=>$tx(fn($db)=>mod_astro_interpretation__review($db,'fixture',1,1,'approve','0')),'review_required');
$tx(fn($db)=>mod_astro_interpretation__review($db,'fixture',1,1,'approve','1'));
require_once DR.'/templates/veda/site/astro-workflows.php';
$solarRow=['id'=>$one['id'],'revision'=>1,'chart'=>$a];
foreach(['geometric-centre','standard-upper-limb'] as $convention) {
    $solarJob=veda_astro_solar_job($solarRow,$convention.':1');
    rules_check($solarJob===['strength'=>['operation'=>'module.astro-calculations.solar_strength','input'=>[
        'chart_id'=>$one['id'],'revision'=>1,'sunrise_convention'=>$convention]]],'Solar-strength typed graph');
    rules_check(cms_core_api_compile_read_job($solarJob)['layers']===[['strength']],'One explicit solar read');
    $denied=cms_core_api_read_jobs(['job'=>$solarJob],$context);
    rules_check(isset($denied['failed']['job'])&&!isset($denied['results']['job']),'Solar strength requires separate candidate permission');
}
foreach(['geometric-centre:2','geometric-centre:01','custom:1','standard-upper-limb:1:extra'] as $bad) {
    try {veda_astro_solar_job($solarRow,$bad);throw new LogicException('Invalid solar token accepted');}
    catch(InvalidArgumentException $e) {}
}
$badRow=$solarRow;$badRow['chart']['profile']['id']='western-natal';
try {veda_astro_solar_job($badRow,'geometric-centre:1');throw new LogicException('Wrong solar profile accepted');}
catch(InvalidArgumentException $e) {}

foreach([
    'panchang'=>['date'=>'2024-06-21','zone'=>'Europe/London','latitude'=>'51.4779','longitude'=>'0','ayanamsa'=>'lahiri','sunrise_convention'=>'standard-upper-limb'],
    'lunar'=>['start_utc'=>'2000-01-01T12:00:00Z','end_utc'=>'2000-01-03T12:00:00Z','zone'=>'Asia/Kolkata','ayanamsa'=>'lahiri'],
    'month'=>['anchor_utc'=>'2026-06-01T12:00:00Z','zone'=>'Asia/Kolkata','ayanamsa'=>'lahiri']
] as $kind=>$input) {
    $calendarJob=veda_astro_calendar_job($kind,$input+['window'=>'untrusted','operation'=>'other']);
    $compiled=cms_core_api_compile_read_job($calendarJob);
    rules_check($compiled['layers']===[['calculate'],['render']],'Typed calendar graph '.$kind);
    $denied=cms_core_api_read_jobs(['job'=>$calendarJob],$context);
    rules_check(isset($denied['failed']['job'])&&!isset($denied['results']['job']),'Account cannot run owner calendar '.$kind);
}
$graph=static function(string $chart,int $revision=1,int $version=1)use($context): array {
    return cms_core_api_read_jobs(['job'=>veda_astro_interpretation_job($chart,$revision,'fixture',$version)],$context);
};
$approvedCatalog=$catalog();
rules_check($approvedCatalog['total']===1&&$approvedCatalog['items'][0]['set_key']==='fixture'&&$approvedCatalog['items'][0]['version']===1,'Approved metadata only');
rules_check(!isset($approvedCatalog['items'][0]['payload_json']),'No source or payload in catalog');
rules_check($approvedCatalog['question_topics']===mod_astro_interpretation__question_topics(),
    'Question topic catalogue is owned by interpretation module');
$focusGraph=static fn(string $chart,int $revision=1,string $topic='work'):array=>
    cms_core_api_read_jobs(['job'=>veda_astro_interpretation_job($chart,$revision,'fixture',1,$topic)],$context);
$focusedJob=$focusGraph($one['id']);
rules_check(empty($focusedJob['failed'])&&$focusedJob['results']['job']['chart']['snapshot_sha256']===$a['sha256']&&
    $focusedJob['results']['job']['interpret']['question_topic']==='work','Focused workflow preserves chart identity');
$job=$graph($one['id']);
rules_check(empty($job['failed'])&&$job['results']['job']['chart']['snapshot_sha256']===$a['sha256'],'Core-owned chart projection');
$r=$job['results']['job']['interpret'];
rules_check($r['counts']===$evaluated['counts']&&$r['version']===1&&$r['review_revision']===2,'Core read graph evaluation');
$failed=static fn(array $r)=>isset($r['failed']['job'])&&!isset($r['results']['job']);
rules_check($failed($graph($two['id'])),'Foreign chart denies whole graph');
rules_check($failed($graph($one['id'],999)),'Stale chart revision denies whole graph');
rules_check($failed($focusGraph($two['id']))&&$failed($focusGraph($one['id'],999))&&
    $failed($focusGraph($one['id'],1,'free-text-question')),'Focused workflow rejects foreign, stale and invalid input');
$changeGrant=static function(string $permission,bool $allowed)use($db):void {
    $key='module.astro-interpretation.'.$permission;
    if($allowed)cms_query($db,'INSERT INTO core_account_individual_permissions(account_id,permission) VALUES(1,?)',[$key]);
    else cms_query($db,'DELETE FROM core_account_individual_permissions WHERE account_id=1 AND permission=?',[$key]);
};
$changeGrant('topic_work',false);
rules_check(!in_array('work',$catalog()['question_topics'],true)&&$failed($focusGraph($one['id'])),'Revoked question hidden and denied by read graph');
$directDenied=false;
try {cms_core_api_call('module.astro-interpretation.evaluate_context',['set_key'=>'fixture','version'=>1,'facts'=>$facts,'question_topic'=>'work'],$context,1);}
catch(Throwable $e){$directDenied=true;}
rules_check($directDenied,'Direct evaluation cannot bypass topic permission');
$changeGrant('topic_work',true);
$changeGrant('topic_general',false);
rules_check($failed($graph($one['id']))&&!$failed($focusGraph($one['id'])),'Omitted topic requires general grant, other permitted topics remain available');
$changeGrant('topic_general',true);
$changeGrant('profile_jyotish-natal',false);
rules_check($catalog()['total']===0&&$catalog()['question_topics']===[]&&$failed($graph($one['id']))&&$failed($focusGraph($one['id'])),'Profile denial hides catalogue and denies both operations');
$changeGrant('profile_jyotish-natal',true);
rules_check(!$failed($graph($one['id']))&&!$failed($focusGraph($one['id'])),'Regrant checked in next live read');
echo "ASTRO_INTERPRETATION_TOPIC_ACL=PASS\n";
$_COOKIE['__Host-cms_user']=$tokens[2];rules_check($failed($graph($one['id'])),'Other account cannot interpret foreign snapshot');
$_COOKIE['__Host-cms_user']=$tokens[1];
cms_query($db,'DELETE FROM core_account_individual_permissions WHERE account_id=1 AND permission=?',['module.astro-interpretation.evaluate']);
rules_check($failed($graph($one['id']))&&$failed($focusGraph($one['id'])),'Evaluation permission independently required');
cms_query($db,'INSERT INTO core_account_individual_permissions(account_id,permission) VALUES(1,?)',['module.astro-interpretation.evaluate']);
cms_query($db,'DELETE FROM core_account_individual_permissions WHERE account_id=1 AND permission=?',['module.astro-calculations.interact']);
rules_check($failed($graph($one['id']))&&$failed($focusGraph($one['id'])),'Source permission independently required');
cms_query($db,'INSERT INTO core_account_individual_permissions(account_id,permission) VALUES(1,?)',['module.astro-calculations.interact']);
$messages=mod_astro_interpretation__ai_messages($r,'ru');$body=$messages[1]['content'];
rules_check(!str_contains($body,'facts_sha256')&&!str_contains($body,'positions')&&!str_contains($body,'rights_basis')&&!str_contains($body,'https://')&&!str_contains($body,$a['sha256']),'AI data minimization');
$payload=['items'=>[]];foreach($r['rules'] as $row) if($row['state']==='matched') $payload['items'][]=['rule_id'=>$row['id'],'text'=>'Synthetic explanation.'];
$payload['synthesis']=['rule_ids'=>array_column($payload['items'],'rule_id'),'conflict_rule_ids'=>[],'text'=>'Synthetic qualified synthesis.'];
$draft=mod_astro_interpretation__ai_result(json_encode($payload,JSON_THROW_ON_ERROR),$r);
rules_check(count($draft['items'])===3&&$draft['items'][0]['source_ids']===['fixture-source']&&$draft['synthesis']['source_ids']===['fixture-source'],'Verified IDs on AI draft');
$bad=$payload;$bad['items'][0]['rule_id']='unknown';rules_reject(fn()=>mod_astro_interpretation__ai_result(json_encode($bad),$r),'invalid_ai_response');
$bad=$payload;$bad['items'][0]['source_ids']=['forged'];rules_reject(fn()=>mod_astro_interpretation__ai_result(json_encode($bad),$r),'invalid_ai_response');
$bad=$payload;$bad['synthesis']['rule_ids']=['unknown'];
rules_reject(fn()=>mod_astro_interpretation__ai_result(json_encode($bad),$r),'invalid_ai_response');
$bad=$payload;$bad['synthesis']['source_ids']=['forged'];
rules_reject(fn()=>mod_astro_interpretation__ai_result(json_encode($bad),$r),'invalid_ai_response');
$denied=$r;$denied['sources'][0]['ai_allowed']=false;rules_reject(fn()=>mod_astro_interpretation__ai_messages($denied,'ru'),'ai_rights_denied');
$contextResult=cms_core_api_call('module.astro-interpretation.evaluate_context',
    ['set_key'=>'fixture','version'=>1,'facts'=>$facts,'question_topic'=>'work'],$context,1);
rules_check($contextResult['question_topic']==='work'&&$contextResult['facts_sha256']===$r['facts_sha256']&&
    $contextResult['context_sha256']!==$r['context_sha256'],'Typed question focus operation, same chart facts');
$focusedMessages=json_decode(mod_astro_interpretation__ai_messages($contextResult,'ru')[1]['content'],true,32,JSON_THROW_ON_ERROR);
rules_check(!array_key_exists('question_topic',$focusedMessages)&&!array_key_exists('context_sha256',$focusedMessages),
    'No explicit question focus or digest transmitted to external model');
$set2=$depSet;$set2['title']='Second immutable version with dependencies';
rules_check($tx(fn($db)=>mod_astro_interpretation__create($db,'fixture',1,$set2))===2,'New version, no overwrite');
rules_check($tx(fn($db)=>mod_astro_interpretation__read($db,'fixture',1))['set']===$set,'First version unchanged');
rules_check($tx(fn($db)=>mod_astro_interpretation__read($db,'fixture',2))['set']===$set2,'Dependency graph SQL round trip');
$tx(fn($db)=>mod_astro_interpretation__review($db,'fixture',1,2,'withdraw','1'));
rules_check($failed($graph($one['id']))&&$failed($graph($one['id'],1,2)),'Withdrawn and draft versions cannot evaluate');
rules_check($catalog()['total']===0,'Withdrawn/draft versions omitted');
rules_reject(fn()=>$tx(fn($db)=>mod_astro_interpretation__review($db,'fixture',1,3,'approve','1')),'ruleset_changed');
cms_query($db,"UPDATE core_records SET payload=? WHERE space='core' AND record_key='module-state.dat'",[json_encode(['astro-calculations'=>true,'astro-interpretation'=>false],JSON_THROW_ON_ERROR)]);
rules_check($failed($graph($one['id']))&&$failed($focusGraph($one['id'])),'Disabled evaluator unavailable');
require_once __DIR__.'/locale-module-contract.php';
foreach(CMS_LOCALE_IDS as $lang)
    rules_check(cms_test_locale_module_contract('astro-interpretation',$lang),'Locale contract '.$lang);
echo "ASTRO_INTERPRETATION_CORE_GRAPH=PASS\n";
