<?php
// Exercise the real renderer and module adapter, using an isolated theme root.
// The ordinary tests/avatars.php uses the actual registered active theme.
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require DR.'/modules/avatars/model.php';
require_once DR.'/system/core/theme-contract.php';
$n=0;
function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$base=DR.'/templates/base-minimal';
$owned='modules/avatars';
$root=sys_get_temp_dir().'/cms-avatar-theme-'.bin2hex(random_bytes(12));
mkdir($root.'/'.$owned.'/gender',0700,true);
register_shutdown_function(static function()use($root) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir($root);
});
$manifest=json_decode(file_get_contents(DR.'/modules/avatars/module.json'),true,32,JSON_THROW_ON_ERROR);
$expected=['templates/base-minimal/modules/avatars/render.php','templates/admin/modules/avatars/panel.php'];$seen=[];
foreach(cms_avatars_collections() as $collection=>$items) foreach($items as $key=>$label) {
    if (str_starts_with((string)$key,'decade-')) continue;
    $path=$owned.'/'.$collection.'/'.$key.'.svg';
    $expected[]='templates/base-minimal/'.$path;
    $svg=cms_avatars_theme_svg($base,(string)$key);
    ck(is_string($svg)&&$svg===file_get_contents($base.'/'.$path),'exact theme asset');
    ck(!isset($seen[$svg])&&!preg_match('/<(?:script|image|foreignObject)|\bhref=|\bon[a-z]+=/i',$svg),'distinct static vector');
    $seen[$svg]=true;
}
sort($expected,SORT_STRING);$declared=$manifest['template_files'];sort($declared,SORT_STRING);
ck(count($seen)===41&&$expected===$declared,'all 41 static images, renderer and admin panel declared');
foreach(['catalog.php','model.php','planets.php'] as $file)
    ck(!preg_match('/<(?:circle|path|rect|g|text)\b|<svg\s+xmlns=/i',file_get_contents(DR.'/modules/avatars/'.$file)),'no embedded artwork in module');
ck(cms_avatars_theme_svg($base,'decade-1890')!==null&&str_contains(cms_avatars_theme_svg($base,'decade-1890'),'>1890</text>'),'dynamic old decade remains');
ck(cms_avatars_theme_svg($base,'decade-1891')===null&&cms_avatars_theme_svg($base,'../profile')===null,'unknown keys rejected');
ck(cms_avatars_theme_svg($root,'male')===null,'missing theme renderer does not use base');
$renderer=$root.'/'.$owned.'/render.php';copy($base.'/'.$owned.'/render.php',$renderer);
ck(cms_avatars_theme_svg($root,'male')===null,'missing asset does not use base');
$asset=$root.'/'.$owned.'/gender/male.svg';
$alternate='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" fill="#123456"/></svg>';
file_put_contents($asset,$alternate);
ck(cms_avatars_theme_svg($root,'male')===$alternate,'alternate theme owns artwork');
ck(cms_avatars_theme_svg($base,'male')!==$alternate,'base theme independent');
file_put_contents($asset,'not SVG');
ck(cms_avatars_theme_svg($root,'male')===null,'invalid response fails closed');
file_put_contents($asset,str_repeat('x',65537));
ck(cms_avatars_theme_svg($root,'male')===null,'oversize response rejected');
unlink($asset);symlink($base.'/'.$owned.'/gender/male.svg',$asset);
ck(cms_avatars_theme_svg($root,'male')===null,'symlink asset rejected');
unlink($asset);
file_put_contents($renderer,'<?php echo "unexpected"; return static fn($collection,$key)=>"<svg viewBox=\"0 0 32 32\"></svg>";');
$level=ob_get_level();
ck(cms_avatars_theme_svg($root,'male')===null&&ob_get_level()===$level,'direct output suppressed and buffer restored');
unlink($renderer);symlink($base.'/'.$owned.'/render.php',$renderer);
ck(cms_avatars_theme_svg($root,'male')===null,'symlink renderer rejected');
// Count renderer loads and distinct renders with the actual batch adapter.
unlink($renderer);
file_put_contents($renderer, <<<'PHP'
<?php
++$GLOBALS['fixture_loads'];
return static function($collection,$key) {
    ++$GLOBALS['fixture_renders'];
    if($key==='female') echo 'unexpected';
    return '<svg viewBox="0 0 32 32"></svg>';
};
PHP);
$GLOBALS['fixture_loads']=0;$GLOBALS['fixture_renders']=0;
$batch=cms_avatars_theme_svgs($root,['male','male','female','unknown']);
ck(array_keys($batch)===['male','female','unknown']&&is_string($batch['male'])&&$batch['female']===null&&$batch['unknown']===null,'batch deduplicates and isolates failed renders');
ck($GLOBALS['fixture_loads']===1&&$GLOBALS['fixture_renders']===2,'one load and one call per valid key');
ck(cms_avatars_theme_svg($root,'male')!==null&&$GLOBALS['fixture_loads']===2,'no persistent renderer cache');
ck(cms_avatars_theme_svg($root,'decade-0190')===null&&cms_avatars_theme_svg($root,'decade-1900')===null,'noncanonical decade aliases rejected');
echo "PASS: $n avatar template ownership, asset, fallback and render-contract checks.\n";
