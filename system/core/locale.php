<?php
require_once dirname(__DIR__).'/storage/paths.php';
require_once __DIR__.'/dictionary.php';
// Discovered catalogs extend the selectable content languages.
$cmsNames=cms_locale_names();
define('CMS_UI_LANGUAGES',array_map(static fn($v)=>$v[0],$cmsNames));
$cmsDataNames=array_combine(CMS_DATA_LOCALES,CMS_DATA_LOCALES);
define('CMS_LANGUAGES',array_replace($cmsDataNames,CMS_UI_LANGUAGES));
define('CMS_AI_LANGUAGES',array_replace($cmsDataNames,array_map(static fn($v)=>$v[1],$cmsNames)));
unset($cmsNames,$cmsDataNames);
function cms_ui_languages(): array {return CMS_UI_LANGUAGES;}
function cms_ui_language($value): string {
    if (!is_string($value)||(!isset(CMS_UI_LANGUAGES[$value])&&!isset(CMS_LANGUAGES[$value]))) throw new InvalidArgumentException('Unsupported UI language.');
    return $value;
}
function cms_language_pick(array $languages,...$candidates): ?string {
    foreach($candidates as $value) if (is_string($value)&&isset($languages[$value])) return $value;
    return null;
}
function cms_request_locale(array $languages,bool $preference=true): string {
    $chosen=cms_language_pick($languages,$_GET['lang']??null,$preference?($_COOKIE['cms_lang']??null):null);
    if ($chosen!==null) return $chosen;
    $host=$GLOBALS['cms_host']['locale']??null;
    return cms_locale_code($host)?$host:cms_language_settings()['default'];
}
function cms_ui_locale(): string {
    try {return cms_request_locale(CMS_UI_LANGUAGES+CMS_LANGUAGES);}
    catch(RuntimeException|JsonException|InvalidArgumentException $e) {return 'ru';}
}

function cms_languages(): array {return CMS_LANGUAGES;}
function cms_language($value): string {
    // Stored translations remain readable even when a language pack is removed.
    if (!cms_locale_code($value)) throw new InvalidArgumentException('Invalid language code.');
    return $value;
}
function cms_language_tag($tag): ?string {
    if (!is_string($tag)) return null;
    $code=strtolower(str_replace('_','-',$tag));
    return cms_locale_code($code)?cms_accept_language(CMS_LANGUAGES,$code):null;
}
function cms_language_settings(?string $site=null): array {
    $site ??=defined('DR')?DR:dirname(__DIR__,2);
    $value=sps_storage_json_read(sps_data_path('config/languages.json',$site),['default'=>'ru','digest'=>'ru']);
    return ['default'=>cms_language($value['default'] ?? null),'digest'=>cms_language($value['digest'] ?? null)];
}
function cms_language_revision(array $settings): string {
    return hash('sha256',json_encode($settings,JSON_THROW_ON_ERROR));
}
function cms_language_save($default,$digest,$revision,?string $site=null): void {
    $site ??=defined('DR')?DR:dirname(__DIR__,2);
    $next=['default'=>cms_ui_language($default),'digest'=>cms_ui_language($digest)];
    require_once dirname(__DIR__).'/storage-atomic.php';
    $path=sps_data_path('config/languages.json',$site);$lock=sps_storage_lock($path.'.lock',true);
    try {
        if (!is_string($revision) || !hash_equals(cms_language_revision(cms_language_settings($site)),$revision))
            throw new DomainException('Language settings changed. Reload the page.');
        sps_storage_json_write($path,$next);
    } finally {fclose($lock);}
}
function cms_language_resolve($explicit,$preference,$host,string $default): string {
    return cms_language_pick(CMS_LANGUAGES,$explicit,$preference)??(cms_locale_code($host)?$host:(cms_locale_code($default)?$default:'ru'));
}
function cms_locale(): string {
    return cms_request_locale(CMS_LANGUAGES);
}
function cms_content_locale(): string {
    // A cookie never silently changes the indexed content of an ordinary URL.
    return cms_request_locale(CMS_LANGUAGES,false);
}
function cms_locale_http(): void {
    if (PHP_SAPI==='cli' || headers_sent()) return;
    $value=$_GET['lang'] ?? null;
    if (($_SERVER['REQUEST_METHOD'] ?? '')==='GET' && is_string($value) && isset(CMS_UI_LANGUAGES[$value]) && ($_COOKIE['cms_lang'] ?? null)!==$value) {
        setcookie('cms_lang',$value,['expires'=>time()+31536000,'path'=>'/','secure'=>defined('HTTPS')&&HTTPS,'httponly'=>true,'samesite'=>'Lax']);
    }
    if (isset($_COOKIE['cms_lang']) || is_string($value)&&isset(CMS_UI_LANGUAGES[$value])) header('Cache-Control: private, no-store');
}
function cms_h($value): string {return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function cms_t(int|string $id,?string $locale=null): string {
    return cms_core_text($id,$locale===null?cms_ui_locale():cms_language($locale));
}
function cms_module_locale_dir(string $module): ?string {
    if (!preg_match('/^[a-z0-9]+(?:[._-][a-z0-9]+)*$/D',$module)) return null;
    require_once __DIR__.'/services.php';
    $root=dirname(__DIR__,2);$dir=$root.(cms_core_package($module)?'/system/core/':'/modules/').$module.'/locales';
    return is_dir($dir)&&realpath($dir)===$dir&&is_file($dir.'/ids.json')?$dir:null;
}
function cms_module_dictionary(string $module): array {
    $dir=cms_module_locale_dir($module);
    return $dir===null?[]:cms_position_dictionary($dir);
}
function cms_mt(string $module,int|string $key,string $fallback='',?string $locale=null): string {
    return cms_locale_text(cms_module_locale_dir($module),$key,$locale===null?cms_ui_locale():cms_language($locale),$fallback);
}
// Serialize only the selected locale, using the same resolver as PHP views.
function cms_client_locale(string $module,array $extra=[]): string {
    $dir=cms_module_locale_dir($module);$out=[];$lang=cms_ui_locale();
    if ($dir!==null) try {
        foreach(cms_locale_index($dir)['ids'] as $key=>$id) $out[$key]=cms_locale_text($dir,$key,$lang);
    } catch(RuntimeException|JsonException|InvalidArgumentException $e) {}
    return cms_h(json_encode((object)($out+$extra),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
// Only known route parameters are retained. Never copy a token or arbitrary URL.
// Public browse parameters are scoped to a block and are never authority.
function cms_material_browse_query(array $query): array {
    $out=[];
    foreach($query as $key=>$v) {
        if (!is_string($key)||!is_string($v)||$v===''||!preg_match('/^(mc|mf|mv)_[1-9]\d*$/D',$key,$m)) continue;
        $valid=match($m[1]) {
            'mc'=>preg_match('/^k-[a-f0-9]{32}$/D',$v),
            'mf'=>preg_match('/^[a-z][a-z0-9_-]{0,62}$/D',$v),
            default=>strlen($v)<=1024&&preg_match('//u',$v)&&!preg_match('/[\x00-\x1f\x7f]/',$v)
        };
        if ($valid) $out[$key]=$v;
    }
    return $out;
}
function cms_language_query(array $query,string $locale): string {
    $keep=['act','view','module','group','state','filter','q','kind','p','tab','id','new_page','page','uid','prompt_lang','collection','profile','page_uid','language','album','g0','translation_locale','scope','ctype','entry_id','cset','cp','hr','new_type','create_page','manage_type','structure','section_uid','block_id'];
    $out=[];
    foreach ($keep as $key) if (isset($query[$key]) && is_string($query[$key]) && strlen($query[$key])<=1024) $out[$key]=$query[$key];
    foreach ($query as $key=>$value) if (is_string($key)&&preg_match('/^(?:bp|ft)_[1-9]\d*$/D',$key)&&is_string($value)&&preg_match('/^[1-9]\d*$/D',$value)) $out[$key]=$value;
    foreach($query as $key=>$value) if (is_string($key)&&preg_match('/^pi_[1-9]\d*$/D',$key)&&is_string($value)&&strlen($value)<=180&&preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$value)) $out[$key]=$value;
    foreach($query as $key=>$value) if (is_string($key)&&preg_match('/^ch_[1-9]\\d*$/D',$key)&&is_string($value)&&preg_match('/^[a-f0-9]{32}$/D',$value)) $out[$key]=$value;
    $out+=cms_material_browse_query($query);
    $out['lang']=cms_ui_language($locale);
    return '?'.http_build_query($out,'','&',PHP_QUERY_RFC3986);
}
function cms_language_switch(): string {
    $current=cms_ui_locale();
    $html='<details class="cms-language"><summary>'.cms_h(CMS_UI_LANGUAGES[$current]??$current).'</summary><nav aria-label="'.cms_h(cms_t('language')).'">';
    foreach (CMS_UI_LANGUAGES as $id=>$name)
        $html.='<a lang="'.$id.'" hreflang="'.$id.'" href="'.cms_h(cms_language_query($_GET,$id)).'"'.($id===$current?' aria-current="true"':'').'>'.cms_h($name).'</a> ';
    return $html.'</nav></details>';
}
function cms_local_path(string $path,?string $language=null): string {
    if (!str_starts_with($path,'/') || str_starts_with($path,'//') || preg_match('/[\x00-\x20\x7f\\\\]/',$path)) return $path;
    $language ??=cms_content_locale();
    if ($language===cms_language_settings()['default'] && !isset($_GET['lang'])) return $path;
    $parts=explode('#',$path,2);
    $url=$parts[0];$fragment=isset($parts[1])?'#'.$parts[1]:'';
    if (preg_match('/(?:\?|&)lang=/',$url)) return $path;
    return $url.(str_contains($url,'?')?'&':'?').'lang='.rawurlencode(cms_language($language)).$fragment;
}
