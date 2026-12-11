<?php
// SPDX-License-Identifier: MIT
// Read-only composition review on a disposable complete code tree.
// No candidate provider/template PHP is included, no site DB is opened.
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/site-templates.php';
require_once DR.'/system/core/theme-setup.php';
require_once DR.'/system/core/service-blocks.php';
function cms_composition_review_files(string $root,bool $theme): array {
    $out=[];
    if(realpath($root)!==$root||!is_dir($root)) throw new DomainException('Invalid component root.');
    $iterator=new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),
        static function(SplFileInfo $file) use($root,$theme): bool {
            if($file->isLink()) throw new DomainException('Linked component member.');
            return !$theme||$file->getPathname()!==$root.'/modules';
        });
    foreach(new RecursiveIteratorIterator($iterator) as $entry) {
        $path=$entry->getPathname();
        if(!$entry->isFile()||realpath($path)!==$path||!is_readable($path)) throw new DomainException('Invalid component member.');
        $hash=hash_file('sha256',$path);
        if(!is_string($hash)) throw new RuntimeException('Component hash unavailable.');
        $out[substr($path,strlen(DR)+1)]=$hash;
    }
    ksort($out,SORT_STRING);return $out;
}
try {
    if($argc!==3||!in_array($argv[1],['block','template'],true)||!preg_match('/^[a-z][a-z0-9-]*$/D',$argv[2])||$argv[2]==='admin')
        throw new InvalidArgumentException('component-package-review.php block|template ID');
    [$family,$id]=array_slice($argv,1);$setup=false;
    if($family==='template') {
        $root=DR.'/templates/'.$id;
        $discovery=sps_site_template_discovery();
        if(!isset($discovery['themes'][$id])) throw new DomainException('Theme registration or completeness failed.');
        $manifest=cms_theme_manifest($root);
        $version=$manifest['version']??null;$api=CMS_MODULE_API;
        $files=cms_composition_review_files($root,true);
        foreach(cms_theme_members($root) as $name)
            if(!isset($files['templates/'.$id.'/'.$name])) throw new DomainException('Required theme member missing.');
        $dir=$root.'/locales';
        $index=cms_locale_index_decode(cms_locale_read($dir.'/ids.json'),$dir);
        foreach(cms_theme_locale_files(false,$root) as $name)
            if($name!=='locales/ids.json') cms_locale_rows_decode(cms_locale_read($root.'/'.$name),$index['count']);
        if(array_key_exists('setup',$manifest)) {
            cms_theme_setup_validate($manifest['setup'],$id);$setup=true;
        }
    } else {
        require_once DR.'/system/core/services.php';
        cms_core_services();
        cms_core_block_api_definitions();
        $spec=cms_core_service_blocks()[$id]??throw new DomainException('Unknown thematic block.');
        $version=$spec['version'];$api=$spec['api'];
        $root=DR.'/system/core/service-blocks/'.$id;
        $files=cms_composition_review_files($root,false);
        $expected=cms_core_service_block_files($id);sort($expected,SORT_STRING);
        if(array_keys($files)!==$expected||cms_core_service_block_code_state($id)!=='ready')
            throw new DomainException('Block code differs from registered contract.');
        $report=cms_core_service_block_report([$id],cms_core_service_block_selection());
        if(in_array($id,cms_core_service_block_selection(),true)&&$report[$id]['state']!=='ready')
            throw new DomainException('Selected block dependency unavailable.');
    }
    echo json_encode(['family'=>$family,'id'=>$id,'version'=>$version,'api'=>$api,'files'=>$files,
        'setup_declared'=>$setup,'state'=>'REVIEWED_NOT_ACTIVATED'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
