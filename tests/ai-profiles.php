<?php
if (PHP_SAPI!=='cli') exit;
$root=sys_get_temp_dir().'/sps-ai-profiles-'.bin2hex(random_bytes(8));
mkdir($root,0700);mkdir($root.'/data',0700);
define('DR',$root);
require dirname(__DIR__).'/system/core/site-editor/model-client.php';
foreach (['SPS_NEWS_AI_URL','SPS_NEWS_AI_MODEL','SPS_NEWS_AI_KEY'] as $name) putenv($name);
function profile_check($ok,$message) {if (!$ok) throw new LogicException($message);}
function profile_reject(callable $fn) {try {$fn();} catch(RuntimeException|InvalidArgumentException $e) {return;}throw new LogicException('Expected rejection');}
$verify=static function($c) {profile_check($c['configured'] && $c['key']!=='' && str_starts_with($c['url'],'https://'),'candidate');};
$bad=static function($c) {throw new RuntimeException('provider rejected');};
$add=static fn($provider,$model,$key)=>sps_ai_profile_change('profile-add',['provider'=>$provider,'model'=>$model,'api_key'=>$key],$verify);
$action=static fn($action,$id,$post=[])=>sps_ai_profile_change($action,['connection_id'=>$id]+$post,$verify);
try {
    profile_check(!sps_ai_active_connection()['ready'],'no initial connection');
    $add('deepseek','deepseek-flash','fixture-first');
    $state=sps_ai_profile_state();$first=array_key_first($state['profiles']);
    profile_check($state['active']===$first && sps_ai_active_connection()['key']==='fixture-first','first selected');
    $add('openai','fixture-model','fixture-second');
    $state=sps_ai_profile_state();$second=array_key_last($state['profiles']);
    profile_check(count($state['profiles'])===2 && $state['active']===$first,'independent profiles');
    profile_check($state['profiles'][$second]['url']==='https://api.openai.com/v1/chat/completions','bound destination');
    $action('profile-select',$second);
    $action('profile-toggle',$second,['enabled'=>'0']);
    profile_check(!sps_ai_active_connection()['ready'] && sps_ai_active_connection()['key']==='fixture-second','no automatic fallback');
    profile_reject(fn()=>sps_ai_profile_change('profile-replace',['connection_id'=>$second,'api_key'=>'fixture-bad'],$bad));
    profile_check(sps_ai_profile_state()['profiles'][$second]['key']==='fixture-second','rollback');
    $action('profile-replace',$second,['api_key'=>'fixture-new']);
    profile_check(!sps_ai_active_connection()['enabled'] && sps_ai_active_connection()['verified'],'preserve disabled');
    $action('profile-toggle',$second,['enabled'=>'1']);
    profile_check(sps_ai_active_connection()['key']==='fixture-new' && sps_ai_active_connection()['ready'],'new key');
    profile_reject(fn()=>$add('arbitrary','a','secret'));
    profile_reject(fn()=>$add('openai','invalid model','secret'));
    $action('profile-remove',$second);
    profile_check(sps_ai_profile_state()['active']==='none' && !sps_ai_active_connection()['ready'],'removal stops requests');
    $action('profile-select',$first);
    profile_check(sps_ai_active_connection()['key']==='fixture-first','other key intact');
    profile_check((fileperms($root.'/data/private/ai/connection.json')&0777)===0600,'private settings');
    $messages=[['role'=>'user','content'=>'fixture']];
    $reply=['choices'=>[['message'=>['content'=>'{"ok":true}']]]];
    profile_check(sps_editor_model($messages,static function($c,$url,$payload) use($reply,$messages) {
        profile_check($url===SPS_DEEPSEEK_URL && $payload['messages']===$messages && $payload['model']==='deepseek-flash','selected connection payload');
        return $reply;
    })==='{"ok":true}','stable connection accepts response');
    profile_reject(fn()=>sps_editor_model($messages,static function() use($action,$first,$reply) {
        $action('profile-toggle',$first,['enabled'=>'0']);return $reply;
    }));
    profile_check(!sps_ai_active_connection()['ready'],'disable during request');
    $action('profile-toggle',$first,['enabled'=>'1']);
    profile_reject(fn()=>sps_editor_model($messages,static function() use($action,$first,$reply) {
        $action('profile-replace',$first,['api_key'=>'fixture-rotated']);return $reply;
    }));
    profile_check(sps_ai_active_connection()['key']==='fixture-rotated','rotation preserved, response rejected');
    $file=$root.'/data/private/ai/connection.json';$lock=dirname($file).'/write.lock';
    $bytes=file_get_contents($file);unlink($lock);symlink($file,$lock);
    profile_reject(fn()=>$action('profile-toggle',$first,['enabled'=>'0']));
    profile_check(file_get_contents($file)===$bytes,'linked lock preserves key');
    unlink($lock);mkdir($lock);profile_reject(fn()=>$action('profile-toggle',$first,['enabled'=>'0']));rmdir($lock);
    profile_check(file_get_contents($file)===$bytes,'directory lock preserves key');
    rename($file,$file.'.saved');mkdir($file,0700);
    profile_reject(fn()=>sps_ai_saved());
    rmdir($file);rename($file.'.saved',$file);
    echo "PASS: multi-provider profiles, explicit selection, key isolation, rollback and removal.\n";
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $entry) $entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir($root);
}
