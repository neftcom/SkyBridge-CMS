<?php
// Template entrypoints are deployment-owned. Data models select keys, never paths.
// SPDX-License-Identifier: MIT
require_once __DIR__.'/presentation-functions.php';
require_once __DIR__.'/package-values.php';
// One registry covers every collection and its corresponding detail surface.
// A type never chooses a PHP filename; a validated placement chooses a view.
function cms_theme_collection_contracts(): array {return cms_presentation_catalog()['collections'];}
function cms_theme_content_views(): array {
    $contracts=cms_theme_collection_contracts();
    return [...array_keys($contracts),...array_values(array_unique(array_column($contracts,1))),'component','form'];
}
function cms_theme_content_view(array $model): string {
    if (($model['mode']??null)==='form') return 'form';
    if (array_key_exists('component',$model)) return is_array($model['component'])?'component':'';
    $mode=$model['mode']??null;$contracts=cms_theme_collection_contracts();
    if (!is_string($mode)||!isset($contracts[$mode])) return '';
    return !empty($model['detail'])?$contracts[$mode][1]:$mode;
}
function cms_theme_file(string $root,string $relative): ?string {
    if (!preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*/[a-zA-Z0-9_-]+\\.php$~D',$relative)) return null;
    $path=rtrim($root,'/').'/'.$relative;
    return realpath($path)===$path&&is_file($path)&&is_readable($path)?$path:null;
}
function cms_active_theme_root(): string {
    require_once dirname(__DIR__).'/site-templates.php';
    return sps_site_template_root($GLOBALS['Config']->template??'base-minimal');
}

// Required static, deployment-owned theme resource. No request path, account
// data, module content or PHP evaluation enters this reader. The SVG is
// trusted distribution artwork, not a sanitizer for uploaded SVG files.
const CMS_THEME_NEUTRAL_AVATAR='components/icons/avatar-neutral.svg';
function cms_theme_neutral_avatar(string $root): string {
    $path=$root.'/'.CMS_THEME_NEUTRAL_AVATAR;
    clearstatcache(true,$path);
    if (realpath($path)!==$path||!is_file($path)||!is_readable($path))
        throw new RuntimeException('Neutral avatar theme resource unavailable.');
    $bytes=file_get_contents($path,false,null,0,65537);
    if (!is_string($bytes)||strlen($bytes)>65536||!str_starts_with(ltrim($bytes),'<svg ')||!str_ends_with(rtrim($bytes),'</svg>'))
        throw new RuntimeException('Invalid neutral avatar theme resource.');
    return $bytes;
}

function cms_theme_manifest(?string $root=null): array {
    static $files=[];
    $root??=dirname(__DIR__,2).'/templates/base-minimal';
    if (isset($files[$root])) return $files[$root];
    $path=$root.'/template.json';
    if (realpath($path)!==$path||!is_file($path)) throw new RuntimeException('Template contract unavailable.');
    $manifest=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
    if (($manifest['schema']??null)!=='sps.theme'||array_diff(array_keys($manifest),['schema','version','files','variants','variant_files','setup'])||
        (array_key_exists('version',$manifest)&&!cms_package_version($manifest['version']))||!is_array($manifest['files']??null)) throw new RuntimeException('Invalid template contract.');
    $views=[];$known=cms_theme_content_views();
    foreach($manifest['files'] as $name=>$spec) {
        if (!is_string($name)||str_starts_with($name,'components/')||!preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*\.(?:php|css|js)$~D',$name)||
            !is_array($spec)||!array_is_list($spec)||count($spec)!==4||!is_string($spec[0])) throw new RuntimeException('Invalid template file descriptor.');
        foreach([1,2,3] as $i) if (!is_array($spec[$i])||!array_is_list($spec[$i])) throw new RuntimeException('Invalid template context.');
        foreach([...$spec[1],...$spec[3]] as $view) if (!in_array($view,$known,true)) throw new RuntimeException('Unknown template view.');
        if (array_diff($spec[2],array_keys(cms_presentation_catalog()['fields']))) throw new RuntimeException('Unknown presentation field.');
        foreach($spec[1] as $view) {
            if (isset($views[$view])) throw new RuntimeException('Duplicate template view.');
            $views[$view]=$name;
        }
    }
    if (array_diff($known,array_keys($views))) throw new RuntimeException('Incomplete template contract.');
    $components=cms_presentation_catalog()['components'];
    if (!is_array($components)||array_is_list($components)) throw new RuntimeException('Invalid shared component contract.');
    foreach($components as $name=>$spec) {
        if (!is_string($name)||!preg_match('/^[a-zA-Z0-9_-]+\.php$/D',$name)||!is_array($spec)||!array_is_list($spec)||count($spec)!==4||!is_string($spec[3])||
            !is_string($spec[0])||!in_array($spec[1],['shared','public','account','admin'],true)||!is_array($spec[2])||!array_is_list($spec[2]))
            throw new RuntimeException('Invalid shared component descriptor.');
        foreach($spec[2] as $caller) if (!is_string($caller)||!preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*\.php$~D',$caller)) throw new RuntimeException('Invalid component caller.');
    }
    foreach(cms_presentation_catalog()['output'] as $spec) if (!isset($manifest['files'][$spec[3]])) throw new RuntimeException('Undeclared presentation fragment.');
    foreach(cms_presentation_catalog()['examples'] as $file=>$examples) if (!isset($manifest['files'][$file])) throw new RuntimeException('Undeclared presentation example.');
    foreach(cms_presentation_module_files(false) as $file=>$id) if (!isset($manifest['files'][$file])) throw new RuntimeException('Undeclared module template.');
    foreach(cms_presentation_catalog()['module_blocks'] as [$view,$parts,$functions]) foreach($functions as [$label,$kind,$target])
        if (in_array($kind,['partial','chat'],true)&&(!in_array($target,[...$parts,'pagination'],true)||!isset($manifest['files']['blocks/'.$target.'.php'])))
            throw new RuntimeException('Undeclared module output fragment.');
    if (isset($manifest['variants'])&&!is_array($manifest['variants'])) throw new RuntimeException('Invalid presentation variants.');
    foreach ($manifest['variants']??[] as $block=>$options) {
        if (!is_string($block)||!isset($manifest['files']['blocks/'.$block.'.php'])||!is_array($options)||!$options)
            throw new RuntimeException('Unknown presentation block.');
        foreach ($options as $key=>$label) if (!is_string($key)||!preg_match('/^[a-z][a-z0-9_-]*$/D',$key)
            ||!is_string($label)||!preg_match('/^[a-z][a-z0-9_-]*$/D',$label)) throw new RuntimeException('Invalid presentation variant.');
    }
    $overrides=$manifest['variant_files']??[];
    if (!is_array($overrides)) throw new RuntimeException('Invalid variant files.');
    foreach ($overrides as $block=>$choices) {
        if (!isset($manifest['variants'][$block])||!is_array($choices)) throw new RuntimeException('Unknown variant block.');
        foreach ($choices as $key=>$entry) {
            if (!isset($manifest['variants'][$block][$key])) throw new RuntimeException('Unknown variant key.');
            $parts=is_array($entry)?$entry:[$block=>$entry];
            if (is_array($entry)&&($block!=='core-content'||!$parts||array_diff(array_keys($parts),$known)))
                throw new RuntimeException('Invalid content variant views.');
            foreach ($parts as $file) {
                if (!is_string($file)||!isset($manifest['files'][$file])
                    ||!str_starts_with($file,'blocks/variants/'.$block.'/')||!str_ends_with($file,'.php')
                    ||cms_theme_file($root,$file)===null) throw new RuntimeException('Missing or invalid variant template.');
            }
        }
    }
    return $files[$root]=$manifest;
}
function cms_theme_contract(): array {return cms_theme_manifest()['files'];}
function cms_theme_components(): array {cms_theme_manifest();return cms_presentation_catalog()['components'];}
// Locale sources are editable as private drafts, never executable view paths.
function cms_theme_locale_files(bool $installed=false,?string $root=null): array {
    $root??=dirname(__DIR__,2).'/templates/base-minimal';
    require_once __DIR__.'/dictionary.php';
    $langs=CMS_LOCALE_IDS;
    if ($installed) foreach(array_keys(cms_locale_names()) as $lang)
        if (!in_array($lang,$langs,true)&&cms_locale_file($root.'/locales/'.$lang.'.txt')) $langs[]=$lang;
    return ['locales/ids.json',...array_map(static fn($lang)=>'locales/'.$lang.'.txt',$langs)];
}
function cms_theme_locale_validate_bundle(array $sources,array $original,?string $root=null): void {
    require_once __DIR__.'/dictionary.php';
    $root??=dirname(__DIR__,2).'/templates/base-minimal';$dir=$root.'/locales';
    if (array_diff(cms_theme_locale_files(true,$root),array_keys($sources))||array_diff(array_keys($sources),cms_theme_locale_files(true,$root)))
        throw new InvalidArgumentException('Incomplete template locale bundle.');
    $index=cms_locale_index_decode($sources['locales/ids.json'],$dir);
    foreach($original['ids'] as $key=>$id) if (($index['ids'][$key]??null)!==$id)
        throw new InvalidArgumentException('Existing locale positions must not change.');
    $new=[];
    foreach($index['ids'] as $key=>$id) if (!isset($original['ids'][$key])&&$id>0) {
        if ($id<=$original['count']||isset($new[$id])) throw new InvalidArgumentException('New locale positions must be unique and appended.');
        $new[$id]=true;
    }
    if (count($new)!==$index['count']-$original['count']) throw new InvalidArgumentException('New locale positions must be contiguous.');
    foreach($sources as $file=>$raw) if ($file!=='locales/ids.json') cms_locale_rows_decode($raw,$index['count']);
}
// All editor paths are deployment-owned. Shared components never become public dispatch views.
function cms_theme_editor_root(string $theme): ?string {
    require_once dirname(__DIR__).'/site-templates.php';
    return sps_site_template_valid($theme)?sps_site_template_root($theme):null;
}
function cms_theme_editor_files(string $theme='base-minimal'): array {
    $root=cms_theme_editor_root($theme);
    if ($root===null) return [];
    $out=cms_theme_manifest($root)['files'];
    foreach(cms_presentation_module_files() as $file=>$id) if (!isset($out[$file])) $out[$file]=['title',[],[],[]];
    foreach(cms_theme_components() as $name=>$spec) $out['components/'.$name]=[$spec[0],[],[],[]];
    foreach(cms_theme_locale_files(true,$root) as $file) $out[$file]=[$file==='locales/ids.json'?'theme_locale_index':'theme_locale_file',[],[],[]];
    return $out;
}
function cms_theme_editor_label(string $file,string $label,string $theme='base-minimal',?string $locale=null): string {
    $module=cms_presentation_module_files()[$file]??null;
    if($module!==null&&str_starts_with(cms_presentation_module_view($module)??'','ext-'))
        return cms_mt($module,$label,$module,$locale);
    $dir=cms_theme_locale_dir($theme);
    if($dir!==null&&cms_locale_slot($dir,$label)!==0) return cms_tt($theme,$label,$locale);
    return cms_mt('site-editor',$label,'',$locale);
}
function cms_theme_editor_id($file,string $theme='base-minimal'): ?string {
    if (!is_string($file)||!isset(cms_theme_editor_files($theme)[$file])) return null;
    return $theme.'/'.$file;
}
function cms_theme_editor_source(string $root,$file,string $theme='base-minimal'): ?string {
    $id=cms_theme_editor_id($file,$theme);if ($id===null) return null;
    $path=rtrim($root,'/').'/'.$id;
    if (realpath($path)===$path&&is_file($path)&&is_readable($path)) return $path;
    if (file_exists($path)||is_link($path)) return null;
    return cms_theme_module_bundle($file);
}

function cms_theme_content_path(string $view,?string $root=null,?string $variant=null): ?string {
    $manifest=cms_theme_manifest($root);
    $parts=$manifest['variant_files']['core-content'][$variant??'']??null;
    if (is_array($parts)&&isset($parts[$view])) return $parts[$view];
    foreach($manifest['files'] as $name=>$spec) if (in_array($view,$spec[1],true)) return $name;
    return null;
}
// A module's default presentation lives in the default theme's owned namespace.
// Other themes may supply their own files in the same logical namespace.
function cms_theme_module_bundle(string $relative): ?string {
    $id=cms_presentation_module_files()[$relative]??null;
    if ($id===null||!is_callable(['Module','registry'])) return null;
    $def=Module::registry()[$id]['block']??[];
    if (empty($def['presentation']['bundled'])) return null;
    return cms_theme_file(dirname(__DIR__,2).'/templates/base-minimal',$relative);
}
function cms_theme_optional_source(string $root,string $relative): ?string {
    $file=cms_theme_file($root,$relative);
    if ($file!==null) return $file;
    $path=rtrim($root,'/').'/'.$relative;
    if (file_exists($path)||is_link($path)) return null;
    return cms_theme_module_bundle($relative);
}
function cms_theme_source_file(string $root,$relative): ?string {
    if (!is_string($relative)) return null;
    if (!isset(cms_theme_manifest($root)['files'][$relative])) {
        $id=cms_presentation_module_files()[$relative]??null;
        if ($id===null||!class_exists('Module')||!Module::enabled($id)) return null;
    }
    return cms_theme_optional_source($root,$relative);
}
function cms_theme_content_file(string $root,string $view,?string $variant=null): ?string {
    $path=cms_theme_content_path($view,$root,$variant);
    return $path===null?null:cms_theme_file($root,$path);
}
function cms_theme_module_ready(string $id,?string $root=null): bool {
    $spec=cms_presentation_module_blocks()[$id]??null;
    if ($spec===null) return false;
    [$view,$parts]=$spec;
    $root??=cms_active_theme_root();
    if (cms_theme_optional_source($root,cms_presentation_module_path($id,$view))===null) return false;
    foreach($parts as $part) if (cms_theme_optional_source($root,cms_presentation_partial($view,$part))===null) return false;
    return true;
}
function cms_theme_block_file(string $root,$view): ?string {
    if (!is_string($view)) return null;
    if (!in_array($view,['core-content','selection','unavailable',...array_column(cms_presentation_catalog()['module_blocks'],0)],true)) {
        if (!preg_match('/^ext-[a-z0-9]+(?:-[a-z0-9]+)*$/D',$view)||!class_exists('Module')) return null;
        foreach(Module::registry() as $id=>$def) if (($def['block']['view']??null)===$view&&Module::enabled($id)&&cms_theme_module_ready($id,$root))
            return cms_theme_optional_source($root,cms_presentation_module_path($id,$view));
        return null;
    }
    return cms_theme_file($root,'blocks/'.$view.'.php');
}
// The active theme owns the available forms. Settings store keys, never PHP paths.
function cms_theme_block_forms(string $root,string $block): array {
    $variants=cms_theme_manifest($root)['variants'][$block]??null;
    if ($variants!==null) return $variants;
    if (is_callable(['Module','registry'])) foreach(Module::registry() as $id=>$def)
        if (($def['block']['view']??null)===$block) return $def['block']['presentation']['variants']??[];
    return [];
}
// Only manifest-declared variants can replace the normal entry point.
function cms_theme_variant_file(string $root,string $block,?string $variant,string $fallback): ?string {
    $path=cms_theme_manifest($root)['variant_files'][$block][$variant??'']??null;
    return is_string($path)?cms_theme_file($root,$path):cms_theme_source_file($root,$fallback);
}
function cms_theme_editor_url(string $root,string $file,?string $placement=null): string {
    $params=['view'=>'theme_editor','theme'=>basename($root),'file'=>$file];
    if ($placement!==null) $params['placement']=$placement;
    return 'core.php?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
}
function cms_theme_choose_form(array $forms,?string ...$preferences): ?string {
    foreach ($preferences as $key) if ($key!==null&&isset($forms[$key])) return $key;
    return array_key_first($forms);
}
function cms_theme_render_block(string $root,array $block,?string $override=null): void {
    if (in_array($block['view']??null,['navigation','breadcrumbs'],true)) {
        require_once __DIR__.'/navigation-view.php';
        echo cms_nav_render_model($root,$block['data'],$block['view'],$override??$block['display_variant']??null);
        return;
    }
    $file=cms_theme_block_file($root,$block['view']??null);
    if ($file===null) {
        $title=$block['data']['title']??'';
        $block['data']=['title'=>is_string($title)?$title:''];
        $block['view']='unavailable';
        $file=cms_theme_block_file($root,'unavailable');
    }
    if ($file!==null) {
        $forms=cms_theme_block_forms($root,$block['view']??'unavailable');
        $form=cms_theme_choose_form($forms,$override,$block['display_variant']??null);
        $block['theme_root']=$root;
        $block['display_variant']=$form;
        $block['pagination_variant']=cms_theme_choose_form(cms_theme_block_forms($root,'pagination'),$block['pagination_variant']??null);
        if ($form!==null) {
            $module=cms_presentation_module_id($block['view']);
            $relative=$module===null?'blocks/'.$block['view'].'.php':cms_presentation_module_path($module,$block['view']);
            $file=cms_theme_variant_file($root,$block['view'],$form,$relative);
        }
        if ($file===null) return;
        require_once __DIR__.'/theme-fields.php';require $file;
    }
}
// A single membership contract serves theme discovery and distribution checks.
function cms_theme_members(string $root): array {
    $base=dirname(__DIR__,2).'/templates/base-minimal';
    $manifest=cms_theme_manifest($root);
    $required=array_keys($manifest['files']);
    if ($root!==$base) {
        // Preserve the common view contract, but an alternate theme may choose
        // to omit optional navigation widgets or supply different variants.
        $optional=['common/reading-report.php','account/module-workspace.php','blocks/breadcrumbs.php','blocks/header-search.php','blocks/section-directory.php','blocks/page-tabs.php'];
        $baseFiles=array_filter(array_keys(cms_theme_contract()),static fn($name)=>!str_starts_with($name,'blocks/variants/'));
        $mandatory=array_diff($baseFiles,$optional);
        if (array_diff($mandatory,$required)) throw new RuntimeException('Incomplete theme files.');
    }
    return array_values(array_unique(['template.json',...$required,
        ...array_map(static fn($file)=>'components/'.$file,array_keys(cms_theme_components())),
        ...cms_theme_locale_files(false,$root),'components/icons/site.svg','components/icons/play.svg','components/icons/channels.svg',CMS_THEME_NEUTRAL_AVATAR]));
}
function cms_theme_required_files(): array {
    $prefix='templates/base-minimal/';
    return ['templates/themes.json',...array_map(static fn($file)=>$prefix.$file,cms_theme_members(dirname(__DIR__,2).'/templates/base-minimal')),
        'system/site-templates.php','system/core/page-dispatch.php','system/core/page-view.php','system/core/plain-text.php',
        'system/core/theme-contract.php','system/core/theme-fields.php','system/core/presentation-functions.php','system/core/presentation-functions.json','system/publication-url.php','system/site-origin.php'];
}
