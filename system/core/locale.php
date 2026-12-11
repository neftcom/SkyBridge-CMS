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
    return cms_locale_code($host)?$host:cms_language_view_settings()['default'];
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
// Content keeps the complete language and script tag independently of installed UI packs.
function cms_content_language_code($value): string {
    return cms_language(is_string($value)?strtolower($value):$value);
}
function cms_language_tag($tag): ?string {
    if (!is_string($tag)) return null;
    $code=strtolower(str_replace('_','-',$tag));
    return cms_locale_code($code)?cms_accept_language(CMS_LANGUAGES,$code):null;
}
function cms_language_settings_decode(array $value): array {
    return ['default'=>cms_language($value['default']??null),'digest'=>cms_language($value['digest']??null)];
}
function cms_language_settings(?string $site=null): array {
    $site ??=defined('DR')?DR:dirname(__DIR__,2);
    $value=sps_storage_json_read(sps_data_path('config/languages.json',$site),['default'=>'ru','digest'=>'ru']);
    return cms_language_settings_decode($value);
}
// Only presentation reads in an explicitly initialized HTTP request reuse
// this snapshot. Settings forms, writes and background work keep live reads.
// A transaction never publishes a provisional value into the view cache.
final class CmsLanguageView {
    private static bool $active=false;
    private static ?array $value=null;
    public static function begin(): void {self::$active=true;self::$value=null;}
    public static function invalidate(): void {self::$value=null;}
    public static function read(): array {
        if (!self::$active) return cms_language_settings();
        if (!cms_db_exists()||cms_db()->inTransaction()) {
            self::invalidate();
            return cms_language_settings();
        }
        return self::$value??=cms_language_settings();
    }
}
function cms_language_view_settings(): array {return CmsLanguageView::read();}
function cms_language_revision(array $settings): string {
    return hash('sha256',json_encode($settings,JSON_THROW_ON_ERROR));
}
function cms_language_settings_snapshot(PDO $db): array {
    return cms_language_settings_decode(sps_storage_json_read(sps_data_path('config/languages.json'),['default'=>'ru','digest'=>'ru'],$db));
}
function cms_language_save_inside(PDO $db,$default,$digest,$revision): void {
    if(!$db->inTransaction()) throw new LogicException('Language settings transaction required.');
    require_once __DIR__.'/module-store.php';
    $next=['default'=>cms_ui_language($default),'digest'=>cms_ui_language($digest)];
    cms_store_reserve_inside($db);
    $current=cms_language_settings_snapshot($db);
    if(!is_string($revision)||!hash_equals(cms_language_revision($current),$revision))
        throw new DomainException('Language settings changed. Reload the page.');
    if($current!==$next) cms_store_write_inside($db,cms_store_address(sps_data_path('config/languages.json')),json_encode($next,JSON_THROW_ON_ERROR));
}
function cms_language_save($default,$digest,$revision,?string $site=null): void {
    $local=defined('DR')?DR:dirname(__DIR__,2);
    if($site!==null&&$site!==$local) throw new DomainException('Cannot write another site.');
    require_once __DIR__.'/db.php';
    cms_transaction(cms_db(),static fn(PDO $db)=>cms_language_save_inside($db,$default,$digest,$revision));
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
// A returning visitor on a clean HTML URL may be redirected to an explicit
// content language. Never vary the canonical content projection by cookie.
function cms_preferred_public_language_query(string $method,array $query): ?string {
    if (!in_array($method,['GET','HEAD'],true)||$query!==[]) return null;
    $preference=cms_language_pick(CMS_UI_LANGUAGES,$_COOKIE['cms_lang']??null);
    return $preference!==null&&$preference!==cms_content_locale()?cms_language_query([],$preference):null;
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
    return is_dir($dir)&&realpath($dir)===$dir&&cms_locale_storage_path($dir.'/ids.json')!==null?$dir:null;
}
function cms_module_dictionary(string $module): array {
    $dir=cms_module_locale_dir($module);
    return $dir===null?[]:cms_position_dictionary($dir);
}
function cms_mt(string $module,int|string $key,string $fallback='',?string $locale=null): string {
    return cms_locale_text(cms_module_locale_dir($module),$key,$locale===null?cms_ui_locale():cms_language($locale),$fallback);
}
// A theme owns its strings, not another language loader. Only a canonical theme
// directory with a deployed contract can be addressed, never an arbitrary path.
function cms_theme_locale_dir(string $theme): ?string {
    if (!preg_match('/^[a-z0-9]+(?:[._-][a-z0-9]+)*$/D',$theme)) return null;
    $root=dirname(__DIR__,2).'/templates/'.$theme;$dir=$root.'/locales';
    return cms_locale_file($root.'/template.json')&&cms_locale_file($dir.'/ids.json')?$dir:null;
}
function cms_tt(string $theme,int|string $key,?string $locale=null,string $fallback=''): string {
    $dir=cms_theme_locale_dir($theme);
    if ($dir===null) return $fallback!==''?$fallback:(string)$key;
    return cms_locale_text($dir,$key,$locale===null?cms_ui_locale():cms_language($locale),$fallback);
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
function cms_block_query_value(string $kind,$value): bool {
    if (!is_string($value)||$value==='') return false;
    return (bool)match($kind) {
        'bp','ft'=>preg_match('/^[1-9]\d*$/D',$value),
        'own'=>$value==='1',
        'pi'=>preg_match('/^c-[a-f0-9]{32}$/D',$value),
        'ch'=>preg_match('/^[a-f0-9]{32}$/D',$value),
        'mc'=>preg_match('/^[a-z][a-z0-9_-]{0,62}$/D',$value),
        'mf'=>preg_match('/^(?:[a-z][a-z0-9_-]{0,62}|@p-[a-f0-9]{32})$/D',$value),
        'mv'=>strlen($value)<=16384&&preg_match('//u',$value)&&!preg_match('/[\x00-\x1f\x7f]/',$value),
        default=>false
    };
}
function cms_block_query(array $query): array {
    $out=[];
    foreach($query as $key=>$v) if (is_string($key)&&preg_match('/^(bp|ft|pi|ch|mc|mf|mv|own)_[1-9]\d*$/D',$key,$m)&&cms_block_query_value($m[1],$v)) $out[$key]=$v;
    return $out;
}
// Visitor input is validated, not silently discarded and widened.
function cms_content_browse_request(array $query,int $id): array {
    $out=[];
    foreach(['mc'=>'category','mf'=>'field','mv'=>'value'] as $prefix=>$name) {
        $key=$prefix.'_'.$id;$value=array_key_exists($key,$query)?$query[$key]:'';
        if ($value!==''&&!cms_block_query_value($prefix,$value)) throw new InvalidArgumentException('Invalid browse input.');
        $out[$name]=$value;
    }
    if (($out['field']==='')!==($out['value']==='')) throw new InvalidArgumentException('Incomplete browse filter.');
    return $out;
}
function cms_language_query_params(array $query): array {
    $keep=['act','view','module','group','state','filter','q','kind','p','tab','days','dir','id','new_page','page','uid','prompt_lang','collection','profile','page_uid','language','album','g0','translation_locale','scope','ctype','entry_id','cset','cp','hr','new_type','create_page','manage_type','manage_block','placement_id','structure','section_uid','block_id','rp','snapshot','account_open','individual_account','remove','return_group','return_state','return_q','return_p','new_entry','folder','type','order','ext','size','tree_p'];
    $out=[];
    foreach ($keep as $key) if (isset($query[$key]) && is_string($query[$key]) && strlen($query[$key])<=1024) $out[$key]=$query[$key];
    if (($query['view']??null)==='theme_editor') {
        require_once __DIR__.'/theme-contract.php';
        $file=$query['file']??null;
        $theme=$query['theme']??'base-minimal';
        if (is_string($theme)&&isset($query['theme'])&&cms_theme_editor_root($theme)!==null) $out['theme']=$theme;
        if (is_string($theme)&&cms_theme_editor_id($file,$theme)!==null) $out['file']=$file;
        if (is_string($file)&&str_starts_with($file,'locales/')&&is_string($query['locale_key']??null)&&preg_match('/^[a-z][a-z0-9_.-]*$/D',$query['locale_key'])) $out['locale_key']=$query['locale_key'];
        if (is_string($query['placement']??null)&&preg_match('/^[1-9]\d*:[a-z][a-z-]*$/D',$query['placement'])) $out['placement']=$query['placement'];
    }
    if(($query['act']??null)==='editor'&&isset($out['folder'])&&is_string($query['file']??null)&&strlen($query['file'])<=1024)$out['file']=$query['file'];
    $out+=cms_block_query($query);
    return $out;
}
function cms_language_query(array $query,string $locale): string {
    return '?'.http_build_query(cms_language_query_params($query)+['lang'=>cms_ui_language($locale)],'','&',PHP_QUERY_RFC3986);
}
function cms_language_switch(): string {
    $current=cms_ui_locale();
    $query=cms_language_query_params($_GET);
    require_once __DIR__.'/theme-contract.php';
    $file=cms_theme_file(cms_active_theme_root(),'blocks/language.php');
    if ($file===null) return '';
    $languages=CMS_UI_LANGUAGES;
    $links=[];
    foreach ($languages as $id=>$name) $links[$id]=cms_language_query($query,$id);
    ob_start();
    try {require $file;return ob_get_contents();} finally {ob_end_clean();}
}
function cms_local_path(string $path,?string $language=null): string {
    if (!str_starts_with($path,'/') || str_starts_with($path,'//') || preg_match('/[\x00-\x20\x7f\\\\]/',$path)) return $path;
    $language ??=cms_content_locale();
    if (!isset($_GET['lang']) && $language===cms_language_view_settings()['default']) return $path;
    $parts=explode('#',$path,2);
    $url=$parts[0];$fragment=isset($parts[1])?'#'.$parts[1]:'';
    if (preg_match('/(?:\?|&)lang=/',$url)) return $path;
    return $url.(str_contains($url,'?')?'&':'?').'lang='.rawurlencode(cms_language($language)).$fragment;
}
// Private interface routes preserve the interface language, not the content
// language of the current public page. Use the same safe local-path builder.
function cms_ui_path(string $path): string {return cms_local_path($path,cms_ui_locale());}
