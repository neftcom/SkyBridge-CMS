<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require __DIR__.'/publication.php';
require_once $source.'/system/core/site-editor/model-client.php';
require_once $source.'/system/login-limit.php';
$private=DR.'/data/private/ai';
foreach (['SPS_NEWS_AI_MODEL','SPS_NEWS_AI_KEY','SPS_NEWS_AI_URL'] as $v) putenv($v);
try {
    $c=sps_ai_connection();
    check($c['deepseek'] && !$c['ready'] && $c['model']==='deepseek-flash','DeepSeek defaults');
    $entry=['model'=>'deepseek-flash','enabled'=>'1','api_key'=>'fixture-api-key'];
    sps_ai_save_settings($entry);
    check((fileperms($private.'/connection.json')&0777)===0600,'private key permissions');
    sps_ai_save_settings(['model'=>'deepseek-v4-pro','enabled'=>'1']);
    $c=sps_ai_connection();
    check($c['key']===$entry['api_key'] && $c['model']==='deepseek-v4-pro' && $c['ready'],'preserve key on edit');
    sps_ai_check($c,static function($config,$url) {
        check($url==='https://api.deepseek.com/models','non-generative connection check');
        return ['data'=>[['id'=>$config['model']]]];
    });
    sps_ai_verify_saved(static function($candidate) {});
    check(sps_ai_connection()['verified'],'verified state persisted');
    sps_ai_toggle(false);
    check(!sps_ai_connection()['enabled'] && sps_ai_connection()['verified'],'disabled preserves verification');
    try {sps_ai_save_settings(['model'=>'deepseek-flash','api_key'=>'bad-replacement'],static function($candidate) {throw new RuntimeException('provider rejected');});throw new LogicException('failed replacement saved');}
    catch(RuntimeException $e) {}
    check(sps_ai_connection()['key']===$entry['api_key'] && sps_ai_connection()['verified'],'failed replacement preserves existing key');
    sps_ai_replace_key('fixture-new-key',static function($c) {check($c['key']==='fixture-new-key','candidate key');});
    check(sps_ai_connection()['key']==='fixture-new-key' && !sps_ai_connection()['enabled'] && sps_ai_connection()['verified'],'key edit preserves disabled state');
    sps_ai_toggle(true);
    check(sps_ai_connection()['ready'],'enabled restored');
    putenv('SPS_NEWS_AI_URL=http://127.0.0.1:1234/v1/chat/completions');
    putenv('SPS_NEWS_AI_MODEL=other');
    check(sps_ai_connection()['key']==='', 'DeepSeek key bound to DeepSeek');
    putenv('SPS_NEWS_AI_KEY=fixture-server-key');
    check(sps_ai_connection()['key']==='fixture-server-key','hosting credentials');
    putenv('SPS_NEWS_AI_URL');putenv('SPS_NEWS_AI_MODEL');putenv('SPS_NEWS_AI_KEY');
    sps_ai_save_settings(['model'=>'deepseek-flash','remove_key'=>'1']);
    check(!sps_ai_connection()['enabled'] && sps_ai_connection()['key']==='', 'disable and remove');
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
