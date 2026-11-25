<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
$root=sys_get_temp_dir().'/sps-fragment-theme-'.bin2hex(random_bytes(8));
mkdir($root,0700);define('DR',$root);
class System {
    public static function validPath($path) {return is_string($path) && preg_match('/^[a-zA-Z0-9]+([._-][a-zA-Z0-9]+)*$/D',$path)===1;}
}
require $source.'/modules/snippets/records.php';
require $source.'/modules/sps-expert/settings-records.php';
$n=0;
function check($ok,$message) {global $n;if (!$ok) throw new LogicException($message);++$n;}
function reject(callable $fn) {try {$fn();}catch (RuntimeException|InvalidArgumentException|JsonException $e) {check(true,'rejected');return;}throw new LogicException('Accepted invalid action');}
try {
    mkdir(DR.'/data/modules/snippets',0700,true);
    $path=DR.'/data/modules/snippets/snippets.dat';
    $base=[['id'=>'presentation','name'=>'Presentation','type'=>'text','snippet'=>'/files/documents/presentation.pdf'],['id'=>'referencing','name'=>'References','type'=>'text','snippet'=>'/files/documents/ref.pdf']];
    file_put_contents($path,json_encode($base));
    check(sps_snippet_read()===$base,'existing catalog');
    check(sps_snippet_values($base)->presentation===$base[0]['snippet'],'public resource preserved');
    $revision=sps_snippet_revision($base);
    $add=['revision'=>$revision,'id'=>'sample','name'=>'A & B','type'=>'color','snippet_c'=>'#142563'];
    check(sps_snippet_write('add2',$add)==='sample','create');
    check(count(sps_snippet_read())===3,'created row');
    reject(fn()=>sps_snippet_write('add2',$add));
    $revision=sps_snippet_revision(sps_snippet_read());
    reject(fn()=>sps_snippet_write('add2',array_replace($add,['revision'=>$revision])));
    $edit=['old_id'=>'sample','id'=>'sample','name'=>'A & B','snippet'=>'#ffffff','revision'=>$revision];
    reject(fn()=>sps_snippet_write('edit2',array_replace($edit,['id'=>'other'])));
    reject(fn()=>sps_snippet_write('edit2',array_replace($edit,['snippet'=>'red'])));
    check(sps_snippet_write('edit2',$edit)==='sample','edit by ID');
    check(sps_snippet_values(sps_snippet_read())->sample==='#ffffff','updated');
    reject(fn()=>sps_snippet_write('dell',['old_id'=>'sample','revision'=>$revision]));
    check(sps_snippet_write('dell',['old_id'=>'sample','revision'=>sps_snippet_revision(sps_snippet_read())])===null,'delete');
    check(sps_snippet_read()===$base,'original rows unchanged');
    check(sps_snippet_value('textarea',"line one\nline two")==="line one\nline two",'multiline');
    check(sps_snippet_value('pic','/templates/sps-expert/assets/images/scientific/patent-natural-v4.webp')!=='','preset');
    foreach (['javascript:alert(1)','//remote.test/a.png','/files/document.pdf'] as $bad) reject(fn()=>sps_snippet_value('pic',$bad));
    file_put_contents($path,json_encode([$base[0],$base[0]]));reject(fn()=>sps_snippet_read());
    file_put_contents($path,'{broken');reject(fn()=>sps_snippet_read());
    file_put_contents($path,json_encode($base));
    mkdir(DR.'/templates/sps-expert/assets/images',0700,true);
    file_put_contents(DR.'/templates/sps-expert/assets/images/favicon.svg','<svg/>');
    check(sps_theme_settings_image('linkFavicon1','/favicon.svg')==='/templates/sps-expert/assets/images/favicon.svg','old favicon alias');
    check(sps_theme_settings_image('imgBanner1',sps_home_hero_catalog()[0].'?preset=1')===sps_home_hero_catalog()[0].'?preset=1','explicit banner');
    foreach (['javascript:bad.png','/templates/sps-expert/assets/images/../missing.png','/data/config/secret.png','//remote.test/x.png','https://user:password@remote.test/x.png'] as $bad) reject(fn()=>sps_theme_settings_image('linkLogo',$bad));
    $config=(object)array_fill_keys(array_merge(sps_theme_settings_fields('main'),sps_theme_settings_fields('advanced')),'');
    $config->txtBtn='A &amp; B';$config->adminPassword='fixture-hash';
    $post=[];foreach (sps_theme_settings_fields('main') as $field) $post[$field]=sps_theme_settings_display($config,$field);
    $post['theme_revision']=sps_theme_settings_revision($config,'main');
    check(sps_theme_settings_update($config,'main',$post)==$config,'unchanged roundtrip');
    $post['imgBanner1']=sps_home_hero_catalog()[0].'?preset=1';$post['txtBtn']='New & text';
    $next=sps_theme_settings_update($config,'main',$post);
    check($next->txtBtn==='New &amp; text' && $next->adminPassword==='fixture-hash','group isolated');
    check($config->txtBtn==='A &amp; B','original untouched');
    reject(fn()=>sps_theme_settings_update($next,'main',$post));
    reject(fn()=>sps_theme_settings_update($config,'main',array_replace($post,['linkLogo'=>[]])));
    reject(fn()=>sps_theme_settings_update($config,'main',array_replace($post,['emailAddress'=>'invalid'])));
    $advanced=['theme_revision'=>sps_theme_settings_revision($next,'advanced'),'blockUp'=>'<meta name="fixture">','blockDown'=>''];
    $updated=sps_theme_settings_update($next,'advanced',$advanced);
    check($updated->blockUp===$advanced['blockUp'] && $updated->txtBtn===$next->txtBtn,'trusted integration preserved');
    echo "PASS: $n checks, fragment storage and theme configuration.\n";
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $entry) $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir(DR);
}
