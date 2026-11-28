<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
$root=sys_get_temp_dir().'/sps-theme-'.bin2hex(random_bytes(8));
mkdir($root,0700);define('DR',$root);
class System {
    public static function validPath($path) {return is_string($path) && preg_match('/^[a-zA-Z0-9]+([._-][a-zA-Z0-9]+)*$/D',$path)===1;}
}
require $source.'/modules/sps-expert/settings-records.php';
$n=0;
function check($ok,$message) {global $n;if (!$ok) throw new LogicException($message);++$n;}
function reject(callable $fn) {try {$fn();}catch (RuntimeException|InvalidArgumentException|JsonException $e) {check(true,'rejected');return;}throw new LogicException('Accepted invalid action');}
try {
    check(sps_theme_settings_image('linkLogo','https://example.test/logo.svg')==='https://example.test/logo.svg','explicit image');
    reject(fn()=>sps_theme_settings_image('linkFavicon1','/favicon.svg'));
    foreach (['javascript:bad.png','/templates/sps-expert/assets/images/../missing.png','/data/config/secret.png','//remote.test/x.png','https://user:password@remote.test/x.png'] as $bad) reject(fn()=>sps_theme_settings_image('linkLogo',$bad));
    $config=(object)array_fill_keys(array_merge(sps_theme_settings_fields('main'),sps_theme_settings_fields('advanced')),'');
    $config->txtBtn='A &amp; B';$config->adminPassword='fixture-hash';
    $post=[];foreach (sps_theme_settings_fields('main') as $field) $post[$field]=sps_theme_settings_display($config,$field);
    $post['theme_revision']=sps_theme_settings_revision($config,'main');
    check(sps_theme_settings_update($config,'main',$post)==$config,'unchanged roundtrip');
    $post['imgBanner1']='https://example.test/banner.webp';$post['txtBtn']='New & text';
    $next=sps_theme_settings_update($config,'main',$post);
    check($next->txtBtn==='New &amp; text' && $next->adminPassword==='fixture-hash','group isolated');
    check($config->txtBtn==='A &amp; B','original untouched');
    reject(fn()=>sps_theme_settings_update($next,'main',$post));
    reject(fn()=>sps_theme_settings_update($config,'main',array_replace($post,['linkLogo'=>[]])));
    reject(fn()=>sps_theme_settings_update($config,'main',array_replace($post,['emailAddress'=>'invalid'])));
    $advanced=['theme_revision'=>sps_theme_settings_revision($next,'advanced'),'blockUp'=>'<meta name="fixture">','blockDown'=>''];
    $updated=sps_theme_settings_update($next,'advanced',$advanced);
    check($updated->blockUp===$advanced['blockUp'] && $updated->txtBtn===$next->txtBtn,'trusted integration preserved');
    echo "PASS: $n checks, theme configuration.\n";
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $entry) $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir(DR);
}
