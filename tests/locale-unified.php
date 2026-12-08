<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);$root=sys_get_temp_dir().'/cms-locale-unified-'.bin2hex(random_bytes(8));
mkdir($root.'/system/locales',0700,true);mkdir($root.'/system/core',0700,true);mkdir($root.'/system/storage',0700,true);
register_shutdown_function(static function()use($root){
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir($root);
});
mkdir($root.'/templates/base-minimal',0700,true);
file_put_contents($root.'/templates/themes.json','{"base-minimal":"Minimal theme"}');
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source.'/templates/base-minimal',FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST) as $entry) {
    $target=$root.substr($entry->getPathname(),strlen($source));
    if ($entry->isLink()) throw new LogicException('Unexpected fixture link.');
    if ($entry->isDir()) mkdir($target,0700);else copy($entry->getPathname(),$target);
}
// Copy the complete current service graph; replace only the locale data and
// the storage reader with synthetic fixtures. A missing dependency must not
// masquerade as a localization defect.
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source.'/system',FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST) as $entry) {
    $relative=substr($entry->getPathname(),strlen($source)+1);
    // Both the common and internal module locale catalogues are synthetic
    // below; do not copy installed translations into either fixture.
    if ($relative==='system/locales'||str_starts_with($relative,'system/locales/')||
        $relative==='system/core/diagnostics/locales'||str_starts_with($relative,'system/core/diagnostics/locales/')) continue;
    if ($entry->isLink()) throw new LogicException('Unexpected fixture link.');
    $target=$root.'/'.$relative;
    if ($entry->isDir()) {if(!is_dir($target)) mkdir($target,0700);}
    elseif(!copy($entry->getPathname(),$target)) throw new RuntimeException('Cannot copy service fixture.');
}
file_put_contents($root.'/system/storage/paths.php',<<<'STUB'
<?php
function sps_data_path($path,$site=null): string {return ($site??'fixture').'/'.$path;}
function sps_storage_json_read($path,$default=[]): array {++$GLOBALS['settings_reads'];return $GLOBALS['settings_value'];}
STUB);
$core=$root.'/system/locales';
file_put_contents($core.'/ids.json','{"language_native":1,"language_english":2,"save":3,"title":4,"common":5,"retired":6}');
foreach(['ru'=>['Русский','Russian','Сохранить','Заголовок','Общее',''],'en'=>['English','English','Save','Title','Common',''],'de'=>['Deutsch','German','Speichern','Titel','Gemeinsam',''],'es'=>['Español','Spanish','Guardar','Título','Común','']] as $lang=>$rows)
    file_put_contents($core.'/'.$lang.'.txt',implode("\n",$rows)."\n");
foreach(['modules/example','modules/other','system/core/diagnostics','modules/broken','modules/empty'] as $package) mkdir($root.'/'.$package.'/locales',0700,true);
$module=$root.'/modules/example/locales';$other=$root.'/modules/other/locales';$internal=$root.'/system/core/diagnostics/locales';
foreach([$module,$other,$internal] as $dir) file_put_contents($dir.'/ids.json','{"title":1,"description":2,"save":-3,"common":3}');
file_put_contents($module.'/ru.txt',"Модуль\nОписание\nСвое\n");file_put_contents($module.'/en.txt',"Module\nDescription\nLocal\n");
file_put_contents($other.'/ru.txt',"Другой\nОписание\nДругие\n");
file_put_contents($internal.'/ru.txt',"Диагностика\nПроверки\nКонтроль\n");
file_put_contents($root.'/modules/broken/locales/ids.json','{broken');
file_put_contents($root.'/modules/empty/locales/ids.json','{"title":1}');
file_put_contents($root.'/modules/empty/locales/ru.txt',"\n");
mkdir($root.'/modules/linked',0700);symlink($module,$root.'/modules/linked/locales');
$GLOBALS['settings_reads']=0;$GLOBALS['settings_value']=['default'=>'fr','digest'=>'it'];
require $root.'/system/core/locale.php';
require $root.'/system/ai/language.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
ck(cms_ui_languages()['es']==='Español'&&!isset(cms_ui_languages()['fr']),'discovery independent of missing file');
ck(array_keys(cms_languages())===[...CMS_DATA_LOCALES,'es']&&cms_language('fr')==='fr'&&cms_language('es')==='es','missing UI file does not invalidate saved language');
ck(CMS_AI_LANGUAGES['fr']==='fr','missing language metadata retains code');
ck(cms_t('j0003','fr')==='Сохранить','known but missing UI language falls back');
ck(cms_t('j0003','es')==='Guardar','new language UI');
ck(cms_t('j0003','es-mx')==='Guardar'&&cms_dictionary_lookup(['x'=>['es'=>'Sí','ru'=>'Да']],'x','es-mx')==='Sí','regional parent fallback');
ck(cms_t('save','es')===cms_t('j0003','es'),'dynamic core key and direct ID');
foreach(['ru','en','de','es','fr'] as $lang) {
    ck(cms_mt('example','j0003','',$lang)===cms_t('j0003',$lang),'explicit core reference');
    ck(cms_mt('example','save','',$lang)===cms_t('j0003',$lang),'module alias shares core row');
    ck(cms_mt('missing','j0003','',$lang)===cms_t('j0003',$lang),'core reference independent of absent module');
    ck(cms_mt('broken','j0003','',$lang)===cms_t('j0003',$lang),'core reference independent of broken module');
    ck(cms_mt('example','m0001','',$lang)===($lang==='en'?'Module':'Модуль'),'local row in selected/fallback language');
    ck(cms_mt('other','m0001','',$lang)==='Другой','local ID scoped to module');
    ck(cms_mt('diagnostics','m0001','',$lang)==='Диагностика','internal package same loader');
    ck(cms_mt('example','common','',$lang)===($lang==='en'?'Local':'Свое'),'local meaning does not inherit same core key');
    ck(cms_mt('example','j0005','',$lang)===cms_t('common',$lang),'explicit common translation bypasses local meaning');
    ck(cms_mt('missing','common','',$lang)===cms_t('common',$lang),'missing module inherits generic semantic key');
}
$_GET=['lang'=>'es'];$_COOKIE=[];
$client=cms_client_locale('example',['extra'=>'<img src=x>']);
$payload=json_decode(html_entity_decode($client,ENT_QUOTES|ENT_HTML5,'UTF-8'),true,32,JSON_THROW_ON_ERROR);
ck($payload['save']==='Guardar'&&$payload['extra']==='<img src=x>'&&!str_contains($client,'<img'),'safe selected-language client payload');
ck(cms_client_locale('broken')==='{}','broken module client payload is safe empty object');
ck(cms_client_locale('missing')==='{}','missing module client payload is safe empty object');
ck(cms_client_locale('broken',['close'=>'Close'])==='{&quot;close&quot;:&quot;Close&quot;}','explicit fallback retained');
ck(cms_mt('broken','common','SAFE','en')==='SAFE','broken local index cannot select unrelated core row');
ck(cms_mt('missing','title','Manifest name','en')==='Manifest name','manifest metadata fallback');
ck(cms_mt('empty','title','Specific','en')==='Specific','empty local slot does not fall through to core title');
ck(cms_mt('linked','m0001','SAFE','en')==='SAFE','symlinked module directory rejected');
ck(cms_mt('../example','m0001','SAFE','en')==='SAFE','invalid module ID rejected');
ck(cms_mt('example','m9999','SAFE','en')==='SAFE','invalid local position');
ck(cms_t('m0001','en')==='m0001','local position requires module');
ck(cms_t('j0006','en')==='j0006','reserved empty row');
ck(cms_locale_text($module,PHP_INT_MIN,'en','SAFE')==='SAFE','negative integer overflow avoided');
ck(cms_core_text('j9223372036854775808','en','SAFE')==='SAFE','oversize identifier rejected');
ck(cms_t('j0003','pt-br')==='Сохранить','removed catalog renders fallback');
try {cms_ui_language('xx');throw new LogicException('invalid language accepted');} catch(InvalidArgumentException $e){ck(true,'uninstalled UI selection rejected');}
$_GET=['lang'=>'es'];$_COOKIE=['cms_lang'=>'de'];$GLOBALS['cms_host']=['locale'=>'en'];
for($i=0;$i<30;++$i) {
    ck(cms_t('j0003')==='Guardar'&&cms_mt('example','save')==='Guardar','explicit UI priority');
    ck(cms_locale()==='es'&&cms_content_locale()==='es','discovered language applies to data too');
}
ck(cms_ai_language('chat')==='es'&&cms_ai_language('assistant','es')==='es','interactive AI follows UI language');
ck(cms_ai_language('translation')==='es','translation follows data language');
ck(cms_language('pt-br')==='pt-br'&&cms_language_tag('ES-MX')==='es','stored regional code and installed parent');
try {cms_language('../es');throw new LogicException('invalid code accepted');} catch(InvalidArgumentException $e){ck(true,'invalid data code rejected');}
ck($GLOBALS['settings_reads']===0,'no settings read for explicit/cookie/host');
$_GET=[];ck(cms_ui_locale()==='de','cookie priority');
$_GET=['lang'=>[]];ck(cms_ui_locale()==='de','invalid request value ignored');
$_COOKIE=[];ck(cms_ui_locale()==='en'&&cms_content_locale()==='en','host language');
$GLOBALS['cms_host']=[];$_GET=[];
ck(cms_ui_locale()==='fr'&&cms_locale()==='fr'&&cms_content_locale()==='fr','persisted default still accepted');
ck(cms_t('j0003')==='Сохранить','default missing file safe fallback');
ck($GLOBALS['settings_reads']===4,'settings read only when needed');
ck(cms_language_resolve('fr','en','de','ru')==='fr','direct resolver respects stored code');
ck(cms_language_query(['token'=>'secret','q'=>'test'],'es')==='?q=test&lang=es','new interface language and secret exclusion');
$pid='c-'.str_repeat('a',32);$parameter='@p-'.str_repeat('b',32);
$query=['mc_7'=>'parent','mf_7'=>$parameter,'mv_7'=>'42','pi_7'=>$pid,'bp_7'=>'2','mc_8'=>'other','pi_8'=>'old.slug','mc_9'=>'../x','mv_9'=>[],'token'=>'secret'];
$valid=array_slice($query,0,6,true);
ck(cms_block_query($query)===$valid,'only current block identifiers and selectors');
parse_str(substr(cms_language_query($query,'es'),1),$translated);
ck($translated===$valid+['lang'=>'es'],'language retains canonical filters and detail');
ck(cms_content_browse_request($query,7)===['category'=>'parent','field'=>$parameter,'value'=>'42'],'exact scoped request');
ck(cms_content_browse_request($query,8)===['category'=>'other','field'=>'','value'=>''],'independent block request');
ck(cms_content_browse_request([],7)===['category'=>'','field'=>'','value'=>''],'empty browse');
foreach([['mc_7'=>[]],['mf_7'=>'name'],['mv_7'=>'42'],['mc_7'=>'../a'],['mf_7'=>'name','mv_7'=>"a\nb"],['mc_7'=>null]] as $bad) {
    try {cms_content_browse_request($bad,7);throw new LogicException('invalid browse accepted');} catch(InvalidArgumentException $e){ck(true,'reject instead of widening');}
}
$_GET=['lang'=>'es','view'=>'content_records','ctype'=>'forum','cset'=>'group-a','language'=>'de','q'=>'<test>','token'=>'secret','snapshot'=>'20261130000000-0000000000000000'];
$switch=cms_language_switch();
ck(str_contains($switch,'<select name="lang"')&&str_contains($switch,'value="es" selected'),'native dropdown with current language');
ck(str_contains($switch,'name="ctype" value="forum"')&&str_contains($switch,'name="cset" value="group-a"')&&str_contains($switch,'name="language" value="de"'),'structure and editing locale retained');
ck(str_contains($switch,'name="q" value="&lt;test&gt;"')&&str_contains($switch,'name="snapshot"')&&!str_contains($switch,'secret'),'safe query fields only');
$_GET=[];$GLOBALS['cms_host']=['locale'=>'zz-zz'];
ck(str_contains(cms_language_switch(),'<option value="" disabled selected>zz-zz</option>'),'missing host language cannot block dropdown');
$GLOBALS['cms_host']=[];
ck(cms_language_query_params(['act'=>'editor','folder'=>'docs','file'=>'docs/a.txt','size'=>'8','type'=>'documents','order'=>'name','token'=>'private'])===['act'=>'editor','folder'=>'docs','type'=>'documents','order'=>'name','size'=>'8','file'=>'docs/a.txt'],'file manager context retained');
ck(cms_language_query_params(['view'=>'content_records','new_entry'=>'1','token'=>'private'])===['view'=>'content_records','new_entry'=>'1'],'new material context retained');
$GLOBALS['settings_value']=['default'=>'../bad','digest'=>'ru'];
ck(cms_ui_locale()==='ru'&&cms_t('save')==='Сохранить','UI remains available when language settings are invalid');
try {cms_language_settings();throw new LogicException('invalid saved language accepted');} catch(InvalidArgumentException $e){ck(true,'settings validation remains strict');}
echo "PASS: $n shared loader, namespace, fallback, missing-language and request-selection checks.\n";
