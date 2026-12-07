<?php
// Verify a synthetic, explicitly registered recipe without seeding demonstration records.
if (PHP_SAPI!=='cli') exit(2);
$source=dirname(__DIR__);
require $source.'/system/install-site.php';
$root=sys_get_temp_dir().'/cms-recipe-install-test-'.bin2hex(random_bytes(8));mkdir($root,0700);
define('DR',$root);
register_shutdown_function(static function() use($root) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}rmdir($root);
});
function ck($v,$msg): void {if (!$v) throw new LogicException($msg);}
$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source.'/data',FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
foreach ($it as $file) {
    ck(!$file->isLink(),'No symlink');
    $dest=$root.'/'.substr($file->getPathname(),strlen($source)+1);
    if ($file->isDir()) {if (!is_dir($dest)) mkdir($dest,0700,true);}
    else {if (!is_dir(dirname($dest))) mkdir(dirname($dest),0700,true);copy($file->getPathname(),$dest);}
}

// The real profile installs a module page. Copy only trusted source code to
// the isolated root; never copy live records or real owner credentials.
foreach (['system','templates','modules'] as $dir) {
    $tree=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source.'/'.$dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
    foreach($tree as $file) {
        if ($file->isLink()) throw new LogicException('Unexpected fixture symlink.');
        $dest=$root.'/'.substr($file->getPathname(),strlen($source)+1);
        if ($file->isDir()) {if (!is_dir($dest)) mkdir($dest,0700,true);}
        else {if (!is_dir(dirname($dest))) mkdir(dirname($dest),0700,true);copy($file->getPathname(),$dest);}
    }
}
$password='fixture-'.bin2hex(random_bytes(12));
try {sps_install_site($root,'Fixture','owner@example.test','https://example.test',$password,null,['news'=>[]]);throw new LogicException('Demo accepted');}
catch (InvalidArgumentException $expected) {ck(!is_file($root.'/data/private/core/site.sqlite3'),'Rejected demo before database creation');}
sps_install_site($root,'Recipe fixture','owner@example.test','https://example.test',$password,null,['mode'=>'theme','theme'=>'fixture-theme']);
$db=cms_db();
ck(cms_site_config($db)['template']==='fixture-theme','Selected fixture theme active');
$rows=array_column(cms_site_builder_rows($db),null,'preset');
$profile=cms_theme_setup('fixture-theme');
ck(count($rows)===count($profile['profiles']),'All configured sections created');
foreach ($profile['profiles'] as $name=>$section) ck(($rows[$name]['route_path']??null)===$section['address'],'Expected real site section '.$name);
ck((int)$db->query('SELECT count(*) FROM core_accounts')->fetchColumn()===1,'Only owner account');
ck(Module::enabled('text-library'),'Library activated by real profile');
$lib=cms_query($db,"SELECT p.slug,b.config_json FROM core_pages p JOIN core_page_blocks b ON b.page_uid=p.uid WHERE p.slug=? AND b.module_id=?",['library','text-library'])->fetch();
ck($lib!==false&&$lib['slug']==='library','Library page and registered module block');
$settings=json_decode($lib['config_json'],true,32,JSON_THROW_ON_ERROR);
ck(str_contains($settings['collection_labels'],'books|Книги'),'Localized collections configured');
ck((int)$db->query('SELECT count(*) FROM mod_text_library__works')->fetchColumn()===0,'No invented library content');
ck((int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn()===0,'No demo records');
$homeUid=cms_page_seed()['uid'];
$libraryUid=cms_query($db,'SELECT uid FROM core_pages WHERE slug=?',['library'])->fetchColumn();
foreach(CMS_LOCALE_IDS as $lang) if ($lang!==$profile['default_locale']) {
    $tr=cms_translation_record_read($db,'page',$homeUid,$lang);
    ck($tr!==null&&$tr['title']===cms_t('settings_homepage',$lang)&&$tr['body']===$profile['home'][$lang],'Stored home translation '.$lang);
    foreach($profile['profiles'] as $name=>$section) {
        $tr=cms_translation_record_read($db,'page',$rows[$name]['page_uid'],$lang);
        ck($tr!==null&&$tr['title']===$section['titles'][$lang],'Stored section translation '.$name.'/'.$lang);
    }
    $tr=cms_translation_record_read($db,'page',$libraryUid,$lang);
    ck($tr!==null&&$tr['title']===$profile['module_pages'][0]['titles'][$lang],'Stored module page translation '.$lang);
}
echo "CMS_RECIPE_INSTALL=PASS\n";
