<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-prompts-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
require $source.'/system/ai/prompts.php';
$n=0;function prompt_check($ok,$label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function prompt_reject(callable $fn): void {try {$fn();}catch (InvalidArgumentException|RuntimeException|DomainException $e){return;}throw new LogicException('Invalid input accepted');}
$seen=[];
foreach(sps_ai_prompt_registry() as $id=>$def) foreach(cms_languages() as $lang=>$name) {
    $p=sps_ai_prompt($id,$lang,$lang);
    prompt_check($p['language']===$lang && $p['prompt_language']===$lang && !$p['custom'],'default language '.$id.'/'.$lang);
    prompt_check(str_contains($p['contract_text'],CMS_AI_LANGUAGES[$lang].' ('.$lang.')'),'output language');
    prompt_check(str_contains($p['contract_text'],'evidence verbatim'),'preserve source evidence');
    prompt_check(str_starts_with($p['text'],$p['contract_text']) && str_ends_with($p['text'],$p['standard']),'contract and editable text');
    prompt_check(!isset($seen[$p['revision']]),'distinct revision');$seen[$p['revision']]=true;
}
prompt_check(count($seen)===count(sps_ai_prompt_registry())*count(cms_languages()),'all task-language combinations');
$regional=sps_ai_prompt('chat','en-gb','en-gb');
prompt_check($regional['standard']===sps_ai_prompt('chat','en','en')['standard']&&$regional['language']==='en-gb','regional prompt fallback preserves output language');
$extra=sps_ai_prompt('chat','pt-br','pt-br');
prompt_check($extra['standard']===sps_ai_prompt('chat','ru','ru')['standard']&&str_contains($extra['contract_text'],'pt-br (pt-br)'),'new language without deployed prompt variant');
$custom=sps_ai_prompt_save('chat','Responda em português.',$extra['revision'],false,'pt-br','pt-br');
prompt_check($custom['custom']&&$custom['language']==='pt-br','custom additional-language prompt');
$regionalPath=sps_ai_prompt_path('chat','pt-br');
prompt_check(cms_store_address($regionalPath)['key']==='ai/prompts/pt-br/chat.json'&&!file_exists($regionalPath)&&cms_record_is_file($regionalPath),'additional-language override stays in protected SQLite');
prompt_reject(fn()=>cms_store_address(DR.'/data/private/ai/prompts/en-a/chat.json'));
prompt_check(sps_ai_prompt_save('chat',null,$custom['revision'],true,'pt-br','pt-br')===$extra,'reset only additional language');
$de=sps_ai_prompt('page','de');$en=sps_ai_prompt('page','en');$ru=sps_ai_prompt('page','ru');
$saved=sps_ai_prompt_save('page','Nur belegte Angaben.',$de['revision'],false,'de','de');
prompt_check($saved['custom']&&$saved['editable']==='Nur belegte Angaben.'&&$saved['revision']!==$de['revision'],'complete replacement');
prompt_check($saved['contract_text']===$de['contract_text'],'contract unchanged');
prompt_check(sps_ai_prompt('page','en')===$en&&sps_ai_prompt('page','ru')===$ru,'other languages unchanged');
prompt_check((fileperms(cms_db_path())&0077)===0&&!file_exists(sps_ai_prompt_path('page','de'))&&cms_record_is_file(sps_ai_prompt_path('page','de')),'private prompt stored in protected SQLite');
prompt_reject(fn()=>sps_ai_prompt_save('page','Stale',$de['revision'],false,'de','de'));
prompt_reject(fn()=>sps_ai_prompt_save('page','',$saved['revision'],false,'de','de'));
prompt_reject(fn()=>sps_ai_prompt_save('page',"\0bad",$saved['revision'],false,'de','de'));
prompt_reject(fn()=>sps_ai_prompt_save('page',str_repeat('a',32001),$saved['revision'],false,'de','de'));
prompt_reject(fn()=>sps_ai_prompt('page','../de'));
prompt_reject(fn()=>sps_ai_prompt('../page','de'));
prompt_reject(fn()=>sps_ai_prompt_save('page','Wrong language',$saved['revision'],false,'en','en'));
prompt_check(sps_ai_prompt_save('page',null,$saved['revision'],true,'de','de')===$de,'reset one variant');
prompt_check(!cms_record_is_file(sps_ai_prompt_path('page','de')),'reset removes override');
$settings=cms_language_settings();$old=sps_ai_prompt('digest');
cms_language_save('fr','it',cms_language_revision($settings));
$_COOKIE['cms_lang']='de';$_GET['lang']='en';
$new=sps_ai_prompt('digest');
prompt_check($new['language']==='it'&&$new['prompt_language']==='it'&&$new['revision']!==$old['revision'],'background language independent of UI');
$auto=sps_ai_prompt('page');
prompt_check($auto['language']==='auto'&&$auto['prompt_language']==='fr','article preserves source language; stable default template');
prompt_check(sps_ai_prompt('chat')['language']==='en','interactive follows user');
prompt_reject(fn()=>cms_language_save('de','en',cms_language_revision($settings)));
prompt_reject(fn()=>sps_ai_result_object('{"answer":"ok","extra":true}',['answer']));
echo "PASS: $n prompt checks, all language variants, isolated updates, reset and language policy.\n";
