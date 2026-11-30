<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require __DIR__.'/publication.php';
require_once $source.'/system/ai/client.php';
require_once $source.'/system/login-limit.php';
$private=DR.'/data/private/ai';
foreach (['SPS_NEWS_AI_MODEL','SPS_NEWS_AI_KEY','SPS_NEWS_AI_URL'] as $v) putenv($v);
try {
    $state=sps_ai_saved();check($state['profiles']===[],'empty catalog');
    $verify=static fn($c)=>sps_ai_check($c,static function($config,$url) {
        check($url===cms_ai_models_endpoint($config),'non-generative connection check');
        return ['data'=>[['id'=>$config['model']]]];
    });
    sps_ai_profile_change('profile-add',['provider'=>'deepseek','model'=>'deepseek-flash','api_key'=>'fixture-api-key'],$verify);
    $id=sps_ai_profile_state()['active'];
    sps_ai_profile_change('profile-model',['connection_id'=>$id,'model'=>'deepseek-v4-pro'],$verify);
    $c=sps_ai_active_connection();check($c['key']==='fixture-api-key'&&$c['model']==='deepseek-v4-pro'&&$c['ready'],'preserve key on edit');
    sps_ai_profile_change('profile-toggle',['connection_id'=>$id,'enabled'=>'0'],$verify);
    check(!sps_ai_active_connection()['enabled']&&sps_ai_active_connection()['verified'],'disabled preserves verification');
    putenv('SPS_NEWS_AI_URL=http://127.0.0.1:1234/v1/chat/completions');putenv('SPS_NEWS_AI_MODEL=other');
    check(sps_ai_profile_state()['profiles']['host']['key']==='','no local key fallback');
    putenv('SPS_NEWS_AI_KEY=fixture-server-key');
    sps_ai_profile_change('profile-test',['connection_id'=>'host'],$verify);
    check(sps_ai_profile_state()['profiles']['host']['ready']&&!str_contains(json_encode(sps_ai_saved()),'fixture-server-key'),'host key not stored');
    foreach(['SPS_NEWS_AI_URL','SPS_NEWS_AI_MODEL','SPS_NEWS_AI_KEY'] as $name) putenv($name);
    sps_ai_profile_change('profile-remove',['connection_id'=>$id],$verify);
    check(!sps_ai_active_connection()['ready'],'removal stops execution');
    require_once $source.'/system/private-storage.php';
    try {sps_site_private_path(DR.'/public-secret-test');throw new LogicException('public storage accepted');} catch(RuntimeException $e) {}
    check(!file_exists(DR.'/public-secret-test'),'reject public storage');

    $dir=DR.'/data/temp/admin-login';
    for ($i=0;$i<8;$i++) check(sps_login_window($dir,'192.0.2.1',1000)===0,'allowed window');
    check(sps_login_window($dir,'192.0.2.1',1001)===599,'bounded retry');
    check(sps_login_window($dir,'192.0.2.2',1001)===0,'independent clients');
    check(sps_login_window($dir,'192.0.2.1',1600)===0,'window expiry');
    sps_login_window($dir,'192.0.2.1',1601,true);
    for ($i=0;$i<8;$i++) check(sps_login_window($dir,'192.0.2.1',1602)===0,'successful login resets attempts');
    echo "OK: settings, key scope, model check and login window.\n";
} finally {
    foreach (glob($private.'/*') ?: [] as $f) unlink($f);
    if (is_dir($private)) rmdir($private);
}
