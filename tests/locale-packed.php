<?php
if (PHP_SAPI!=='cli') exit;
// The same positional dictionary on disk in readable and compact encodings.
$root=sys_get_temp_dir().'/cms-packed-locales-'.bin2hex(random_bytes(8));
foreach(['system/core','system/locales','modules/fixture/locales','templates/fixture/locales'] as $dir) mkdir($root.'/'.$dir,0700,true);
register_shutdown_function(static function()use($root){
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e)
        $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir($root);
});
copy(dirname(__DIR__).'/system/core/dictionary.php',$root.'/system/core/dictionary.php');
require $root.'/system/core/dictionary.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();}catch(RuntimeException|InvalidArgumentException|JsonException $e){ck(true,'rejected');return;}throw new LogicException('Invalid catalog accepted.');}
function packed(string $path,string $value): void {file_put_contents($path.'.gz',gzencode($value,9));}
$module=$root.'/modules/fixture/locales';$theme=$root.'/templates/fixture/locales';
$index='{"language_native":1,"language_english":2,"save":3,"reserved":4,"alias":3}';
packed(CMS_LOCALE_DIR.'/ids.json',$index);
$ru="Русский\nRussian\nСохранить\n\n";$de="Deutsch\nGerman\nSpeichern\n\n";$en="English\nEnglish\nSave\n\n";
packed(CMS_LOCALE_DIR.'/ru.txt',$ru);packed(CMS_LOCALE_DIR.'/de.txt',$de);file_put_contents(CMS_LOCALE_DIR.'/en.txt',$en);
packed(CMS_LOCALE_DIR.'/es.txt',"Español\nSpanish\nGuardar\n\n");
packed($module.'/ids.json','{"title":1,"save":-3}');packed($module.'/de.txt',"Modul\n");
file_put_contents($theme.'/ids.json','{"title":1}');file_put_contents($theme.'/en.txt',"Theme\n");
ck(cms_locale_read(CMS_LOCALE_DIR.'/ids.json')===$index,'index bytes exact');
ck(cms_locale_read(CMS_LOCALE_DIR.'/ru.txt')===$ru,'UTF-8 bytes and empty slot exact');
ck(cms_locale_rows(CMS_LOCALE_DIR,'de')===['Deutsch','German','Speichern',''],'row count unchanged');
ck(cms_core_text('alias','de')==='Speichern'&&cms_core_text('reserved','de','fallback')==='fallback','aliases and tombstones');
ck(cms_core_text('save','es')==='Guardar','packed extra language');
ck(cms_locale_text($module,'save','de')==='Speichern'&&cms_locale_text($module,'title','de')==='Modul','packed module index and negative core references');
ck(cms_locale_text($theme,'title','en')==='Theme','theme remains editable text');
ck(cms_locale_read(CMS_LOCALE_DIR.'/en.txt')===$en,'readable source uses same logical path');
// Metadata discovery also rejects unsafe or ambiguous encodings.
$valid="Name\nEnglish\nExample\n\n";
packed(CMS_LOCALE_DIR.'/xx.txt',$valid);file_put_contents(CMS_LOCALE_DIR.'/xx.txt',$valid);
packed(CMS_LOCALE_DIR.'/xy.txt',$valid);$path=CMS_LOCALE_DIR.'/xy.txt.gz';$raw=file_get_contents($path);file_put_contents($path,substr($raw,0,-6));
file_put_contents(CMS_LOCALE_DIR.'/xz.txt.gz',$valid); // not gzip
symlink(CMS_LOCALE_DIR.'/ru.txt.gz',CMS_LOCALE_DIR.'/xa.txt.gz');
packed(CMS_LOCALE_DIR.'/xb.txt',"Name\nEnglish\nWrong row count\n");
packed(CMS_LOCALE_DIR.'/xc.txt',$valid);file_put_contents(CMS_LOCALE_DIR.'/xc.txt.gz',gzencode($valid).gzencode($valid));
packed(CMS_LOCALE_DIR.'/xd.txt',$valid);file_put_contents(CMS_LOCALE_DIR.'/xd.txt.gz','trailing',FILE_APPEND);
foreach(['xx','xy','xz','xa','xb','xc','xd'] as $bad) reject(fn()=>cms_locale_rows(CMS_LOCALE_DIR,$bad));
ck(cms_core_text('save','xy')==='Сохранить','corrupt locale falls back without shifting positions');
$names=cms_locale_names();ck(array_keys($names)===['ru','en','de','es','xb'],'metadata excludes corrupt, linked and ambiguous files; rows validate separately');
ck($names['es']===['Español','Spanish'],'localized metadata decoded');
packed($theme.'/de.txt',"Theme DE\n");reject(fn()=>cms_locale_rows($theme,'de'));
ck(cms_locale_packable('system/locales/ru.txt')&&cms_locale_packable('system/core/mod.sitemap/locales/ids.json')&&cms_locale_packable('modules/news-digest/locales/pt-br.txt'),'only current readonly catalog paths');
foreach(['templates/fixture/locales/en.txt','system/core/locales/ru.txt','modules/../locales/en.txt','modules/fixture/locales/../ru.txt','modules/fixture/locales/en.txt.gz'] as $bad) ck(!cms_locale_packable($bad),'not a compressible logical path');
ck(!is_file(CMS_LOCALE_DIR.'/ru.txt')&&!is_file($module.'/ids.json'),'no extraction or source write');
echo "PASS: $n lossless catalog encoding, localization, corrupt data and path checks.\n";
