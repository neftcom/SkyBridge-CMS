<?php
// This CLI validates a reviewed draft as data against a trusted source tree.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
if (!defined('DR')) define('DR',dirname(__DIR__,2));
require_once DR.'/system/core/site-editor/theme-draft-tools.php';
if (!class_exists('Module')) require_once DR.'/system/classes/Module.dat';
function cms_theme_review_validate(string $root,$review): array {
    if (!is_array($review)||array_diff(array_keys($review),['schema','files','theme'])||($review['schema']??null)!=='sps.theme.review'||!is_array($review['files']??null)||!$review['files'])
        throw new InvalidArgumentException('Invalid theme review.');
    $theme=$review['theme']??'base-minimal';
    if (!is_string($theme)||cms_theme_editor_root($theme)===null) throw new InvalidArgumentException('Unknown theme.');
    $sources=[];$paths=[];$locales=cms_theme_locale_files(true,$root.'/'.$theme);
    foreach($review['files'] as $file=>$entry) {
        $path=cms_theme_editor_source($root,$file,$theme);
        if ($path===null||!is_array($entry)||count($entry)!==3||!is_string($entry['base']??null)||!is_string($entry['next']??null)||!is_string($entry['source']??null))
            throw new InvalidArgumentException('Invalid theme review file.');
        $context=sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>cms_theme_editor_id($file,$theme),'base'=>$entry['base']]);
        $source=sps_editor_draft_data($context,['source'=>[$entry['source']]])['source'][0];
        if (!hash_equals($entry['base'],hash_file('sha256',$path))||!hash_equals($entry['next'],hash('sha256',$source))) throw new SpsDraftConflictException('Theme review hash mismatch.');
        if (str_ends_with($file,'.php')) token_get_all($source,TOKEN_PARSE);
        $sources[$file]=$source;$paths['templates/'.$context['id']]=$source;
    }
    if (array_intersect(array_keys($sources),$locales)) {
        $dir=$root.'/'.$theme.'/locales';cms_theme_locale_validate_bundle($sources,cms_locale_index_decode(cms_locale_read($dir.'/ids.json'),$dir),$root.'/'.$theme);
    } elseif (count($sources)!==1) throw new InvalidArgumentException('Review must contain a single file or complete locale bundle.');
    return $paths;
}
if (realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__) return;
try {
    $raw=stream_get_contents(STDIN);$review=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    echo json_encode(cms_theme_review_validate(DR.'/templates',$review),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage()."\n");exit(1);}
