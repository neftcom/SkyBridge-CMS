<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/ai/policy-format.php';
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('AI policy check '.($n+1));++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){ck(true);return;}throw new LogicException('Expected rejection');}
$contract=['search.evidence'=>['version'=>1,'fields'=>['question'=>'string'],'result'=>['sources'=>'array']]];
ck(cms_ai_contract_revision($contract)===cms_ai_contract_revision(['search.evidence'=>array_reverse($contract['search.evidence'],true)]));
$changed=$contract;$changed['search.evidence']['fields']['question']='integer';
ck(cms_ai_contract_revision($contract)!==cms_ai_contract_revision($changed));
$changed=$contract;$changed['search.evidence']['result']['sources']='string';
ck(cms_ai_contract_revision($contract)!==cms_ai_contract_revision($changed));
ck(cms_ai_contract_revision([])!==cms_ai_contract_revision($contract));
$decl=['data'=>'private-own','description'=>'Own dialogue'];
$request=['api'=>1,'tasks'=>['private-chat'=>$decl]];
ck(cms_ai_declaration($request)===$request);
foreach([[],['api'=>2,'tasks'=>$request['tasks']],['api'=>1,'tasks'=>[]],
    ['api'=>1,'tasks'=>['../bad'=>$decl]],['api'=>1,'tasks'=>['private-chat'=>$decl+['grant'=>true]]],
    ['api'=>1,'tasks'=>['private-chat'=>['data'=>'all','description'=>'All data']]],
    ['api'=>1,'tasks'=>['private-chat'=>['data'=>'private-own','description'=>"x\nsecret"]]]
] as $bad) reject(fn()=>cms_ai_declaration($bad));
ck(!cms_ai_master_enabled([])&&cms_ai_master_enabled(['master_enabled'=>true]));
reject(fn()=>cms_ai_master_enabled(['master_enabled'=>'yes']));
ck(cms_ai_epoch([])==='');reject(fn()=>cms_ai_epoch(['execution_epoch'=>'oops']));
ck(cms_ai_grants([])===[]);reject(fn()=>cms_ai_grants(['grants'=>null]));
$profile='ai-'.str_repeat('a',24);
$c=['provider'=>'openai','url'=>'https://api.openai.com/v1/chat/completions','model'=>'fixture','key'=>'test-key','ready'=>true];
$g=['profile'=>$profile,'declaration'=>cms_ai_declaration_hash('ai-chat','private-chat',$decl),
    'destination'=>sps_ai_fingerprint($c),'generation'=>str_repeat('b',32)];
$connections=[$profile=>$c,'host'=>array_replace($c,['key'=>'other-key'])];
ck(cms_ai_grants(['grants'=>['ai-chat'=>['private-chat'=>$g]]])['ai-chat']['private-chat']===$g);
reject(fn()=>cms_ai_grants(['grants'=>['ai-chat'=>['private-chat'=>$g+['key'=>'leak']]]]));
$bind=static fn($grant,$declaration,$active=true,$choices=null)=>cms_ai_binding('ai-chat','private-chat',$declaration,$grant,$choices??$connections,$active);
ck($bind($g,$decl)['connection']===$c);
ck($bind(null,$decl)===null&&$bind($g,null)===null&&$bind($g,$decl,false)===null);
ck(cms_ai_binding('other','private-chat',$decl,$g,$connections,true)===null);
ck(cms_ai_binding('ai-chat','mixed-chat',$decl,$g,$connections,true)===null);
ck($bind($g,array_replace($decl,['data'=>'explicit-message']))===null);
foreach(['url'=>'https://other.test/chat/completions','model'=>'other','key'=>'rotated','ready'=>false] as $key=>$v)
    ck($bind($g,$decl,true,[$profile=>array_replace($c,[$key=>$v])])===null);
ck($bind($g,$decl,true,['host'=>$connections['host']])===null);
ck(cms_ai_choice_revision($decl,$connections)===cms_ai_choice_revision($decl,array_reverse($connections,true)));
ck(cms_ai_choice_revision($decl,$connections)!==cms_ai_choice_revision($decl,[$profile=>array_replace($c,['key'=>'new'])]));
ck(cms_ai_permission_revision($g)!==cms_ai_permission_revision(array_replace($g,['generation'=>str_repeat('c',32)])));
$reply=['choices'=>[['message'=>['content'=>'{"answer":"ok"}']]]];$called=0;
$send=static function($conn,$url,$payload) use(&$called,$reply,$c) {
    ++$called;ck($conn===$c&&$url===$c['url']&&$payload['model']===$c['model']);return $reply;
};
ck(cms_ai_exchange([],static fn()=>$bind($g,$decl),$send)==='{"answer":"ok"}');
reject(fn()=>cms_ai_exchange([],static fn()=>null,$send));ck($called===1);
foreach([null,$bind(array_replace($g,['generation'=>str_repeat('d',32)]),$decl)] as $after) {
    $phase=0;$resolve=static function() use(&$phase,$bind,$after,$g,$decl) {return ++$phase===1?$bind($g,$decl):$after;};
    reject(fn()=>cms_ai_exchange([],$resolve,$send));
}
reject(fn()=>cms_ai_exchange([],static fn()=>$bind($g,$decl),static fn()=>['choices'=>[]]));
// DeepSeek blank JSON is retried once, with a live grant check per attempt.
$deep=array_replace($c,['provider'=>'deepseek','url'=>'https://api.deepseek.com/chat/completions','model'=>'deepseek-flash']);
$deepBinding=['connection'=>$deep,'stamp'=>str_repeat('e',64)];
$blank=['choices'=>[['finish_reason'=>'stop','message'=>['content'=>'   ']]]];
$valid=['choices'=>[['finish_reason'=>'stop','message'=>['content'=>'{"answer":"ok"}']]]];
$attempts=0;$resolves=0;
$live=static function() use(&$resolves,$deepBinding) {++$resolves;return $deepBinding;};
$retrySend=static function() use(&$attempts,$blank,$valid) {return ++$attempts===1?$blank:$valid;};
ck(cms_ai_exchange([],$live,$retrySend)==='{"answer":"ok"}'&&$attempts===2&&$resolves===4);
$attempts=0;
$sendBlank=static function() use(&$attempts,$blank) {++$attempts;return $blank;};
reject(fn()=>cms_ai_exchange([],static fn()=>$deepBinding,$sendBlank));ck($attempts===2);
foreach([null,['connection'=>$deep,'stamp'=>str_repeat('f',64)],['connection'=>array_replace($deep,['key'=>'rotated']),'stamp'=>$deepBinding['stamp']]] as $changedBinding) {
    $attempts=0;$resolves=0;
    $resolver=static function() use(&$resolves,$deepBinding,$changedBinding) {return ++$resolves<=2?$deepBinding:$changedBinding;};
    reject(fn()=>cms_ai_exchange([],$resolver,$sendBlank));ck($attempts===1);
}
$attempts=0;reject(fn()=>cms_ai_exchange([],static fn()=>$bind($g,$decl),$sendBlank));ck($attempts===1);
// A source revocation between a confirmed blank response and its retry
// prevents the second transmission, even while the provider grant stays live.
$attempts=0;$guardChecks=0;
$sourceGuard=static function()use(&$guardChecks): void {if(++$guardChecks===3) throw new DomainException('Source revoked.');};
reject(fn()=>cms_ai_exchange([],static fn()=>$deepBinding,$sendBlank,$deepBinding['stamp'],$sourceGuard));
ck($attempts===1&&$guardChecks===3);
// One verified provider can serve the entire explicitly reviewed catalog.
$catalog=['ai-chat'=>['private-chat'=>$decl],'news-digest'=>['draft'=>['data'=>'editorial','description'=>'Draft']]];
$verified=array_replace($c,['verified'=>true]);
$choices=[$profile=>$verified,'host'=>$connections['host']];
$batch=cms_ai_primary_grants($catalog,$choices,$profile);
ck(count($batch)===2);
foreach($catalog as $owner=>$tasks) foreach($tasks as $task=>$d) {
    ck($batch[$owner][$task]['profile']===$profile);
    ck(cms_ai_binding($owner,$task,$d,$batch[$owner][$task],$choices,true)['connection']===$verified);
}
ck(!isset($batch['news-digest']['selection']));
ck(cms_ai_binding('ai-chat','private-chat',$decl,$batch['ai-chat']['private-chat'],$choices,false)===null);
reject(fn()=>cms_ai_primary_grants($catalog,$connections,$profile));
reject(fn()=>cms_ai_primary_grants($catalog,$choices,'none'));
reject(fn()=>cms_ai_primary_grants([],$choices,$profile));
$rev=cms_ai_primary_revision($catalog,$choices,$profile,'epoch');
ck($rev===cms_ai_primary_revision(array_reverse($catalog,true),array_reverse($choices,true),$profile,'epoch'));
ck($rev!==cms_ai_primary_revision($catalog,$choices,'host','epoch'));
ck($rev!==cms_ai_primary_revision($catalog,$choices,$profile,'changed'));
ck($rev!==cms_ai_primary_revision($catalog,[$profile=>array_replace($verified,['key'=>'rotated']),'host'=>$choices['host']],$profile,'epoch'));
$changed=$catalog;$changed['news-digest']['selection']=$catalog['news-digest']['draft'];
ck($rev!==cms_ai_primary_revision($changed,$choices,$profile,'epoch'));
ck(cms_ai_binding('ai-chat','private-chat',$decl,$batch['ai-chat']['private-chat'],[$profile=>array_replace($verified,['key'=>'rotated'])],true)===null);
ck(cms_ai_permission_revision($batch['ai-chat']['private-chat'])!==cms_ai_permission_revision(cms_ai_primary_grants($catalog,$choices,$profile)['ai-chat']['private-chat']));
$attempts=0;
$expectedSend=static function() use(&$attempts,$valid) {++$attempts;return $valid;};
reject(fn()=>cms_ai_exchange([],static fn()=>$deepBinding,$expectedSend,str_repeat('1',64)));
ck($attempts===0);
ck(cms_ai_exchange([],static fn()=>$deepBinding,$expectedSend,$deepBinding['stamp'])==='{"answer":"ok"}'&&$attempts===1);
echo "PASS: $n declaration, approval, destination and revocation checks.\n";
