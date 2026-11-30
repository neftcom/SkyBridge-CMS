<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);define('DR',sys_get_temp_dir().'/cms-audit-refactor-'.bin2hex(random_bytes(8)));
mkdir(DR.'/data',0700,true);
require $source.'/system/core/content-block.php';
require_once $source.'/system/content-backup.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();}catch(RuntimeException $e){ck(true,'rejected');return;}throw new LogicException('Expected rejection');}
try {
    $row=static fn($type,$key,$kind,$public,$title,$translated='{}')=>['type_key'=>$type,'field_key'=>$key,'field_type'=>$kind,'public'=>$public,'title'=>$title,'title_i18n'=>$translated];
    $rows=[$row('a','title','text',1,'Original','{"en":"Localized"}'),$row('a','private','email',0,'Private'),
        $row('a','file','file',1,'File'),$row('a','hidden-file','file',0,'Hidden file'),$row('b','title','text',1,'Second'),$row('b','select','choice',1,'Choice')];
    [$display,$form]=cms_content_field_options($rows,'en');
    ck($display===[''=>['title'=>'Localized','file'=>'File','select'=>'Choice'],'a'=>['title'=>'Localized','file'=>'File'],'b'=>['title'=>'Second','select'=>'Choice']],'public display, union and ordering');
    ck($form===[''=>[],'a'=>['title'=>'Localized','private'=>'Private'],'b'=>['title'=>'Second','select'=>'Choice']],'private form fields retained, unsupported fields excluded');
    $parameter='p-'.str_repeat('a',32);
    $rows=[$rows[0]+['parameter_key'=>$parameter,'parameter_title'=>'Shared title','parameter_i18n'=>'{}'],$rows[4]+['parameter_key'=>$parameter,'parameter_title'=>'Shared title','parameter_i18n'=>'{}']];
    [$display,$form]=cms_content_field_options($rows,'en');
    ck($display['']['@'.$parameter]==='Shared title'&&$display['a']['@'.$parameter]==='Shared title'&&!isset($form['a']['@'.$parameter]),'shared display selector; input retains local keys');
    ck(cms_content_field_options([],'en')===[[''=>[]],[''=>[]]],'empty catalogs');
    ck(cms_content_field_options($rows,'de')[0]['a']['title']==='Original','fallback title');
    // Compare the projection of all 11 views against the old independent lists.
    foreach(cms_theme_collection_contracts() as $mode=>[$label,$detail,$flags]) {
        ck(in_array('visual',$flags,true)===in_array($mode,['cards','gallery','blog','directory','catalog','feed'],true),'visual '.$mode);
        ck(in_array('thumbnail',$flags,true)===!in_array($mode,['table','forum','documents','agenda'],true),'thumbnail '.$mode);
        ck(in_array('fields',$flags,true)===in_array($mode,['cards','table','feed','directory','documents','catalog','agenda'],true),'default fields '.$mode);
    }
    // Metadata and localization must coexist, including new extensions.
    $cmsRegistryRaw=true;$raw=require $source.'/system/module-registry.php';unset($cmsRegistryRaw);
    $added=['templates/base-minimal/blocks/content/collection.php','templates/base-minimal/blocks/content/rows.php','templates/base-minimal/blocks/content/detail.php'];
    $packages=cms_module_discovery()['packages'];
    foreach(array_keys(cms_languages()) as $lang) {
        $_GET['lang']=$lang;$registry=require $source.'/system/module-registry.php';
        ck(!array_diff($added,$registry['base-minimal']['theme']['required_files']),'new partials required '.$lang);
        foreach($registry as $id=>$definition) {
            $package=$packages[$id]??null;
            ck(($definition['schema_version']??null)===($package['schema_version']??null)&&($definition['capabilities']??[])===($package['capabilities']??[])&&($definition['uses']??[])===($package['uses']??[]),'package metadata '.$id.'/'.$lang);
            ck($definition['title']===cms_mt($id,'title',$raw[$id]['title'],$lang),'localized title '.$id.'/'.$lang);
            foreach($definition['technical']??[] as $key=>$label) ck($label===cms_mt($id,'technical.'.$key,$raw[$id]['technical'][$key],$lang),'localized technical tab '.$id.'/'.$key.'/'.$lang);
        }
    }
    // Exercise only publication and retention of synthetic files. ZIP content
    // verification and full backup/restore remain separate integration tests.
    $dir=sps_private_area('backups');$lock=sps_storage_lock($dir.'/backup.lock',true);
    try {
        $tmp=$dir.'/.build-fixture';
        for($d=1;$d<=8;++$d) file_put_contents($dir.'/2026-01-0'.$d.'-s2.zip','older');
        $other=$dir.'/2026-01-01-s4.zip';$manual=$dir.'/2026-01-01-s2-m0000000000000000.zip';
        file_put_contents($other,'other');file_put_contents($manual,'manual');file_put_contents($tmp,'new');
        sps_backup_publish_verified($tmp,$dir,'2026-01-09-s2',true);
        ck(!is_file($tmp)&&file_get_contents($dir.'/2026-01-09-s2.zip')==='new','published exact bytes');
        ck((fileperms($dir.'/2026-01-09-s2.zip')&0777)===0600,'private published archive');
        ck(!is_file($dir.'/2026-01-01-s2.zip')&&!is_file($dir.'/2026-01-02-s2.zip')&&is_file($dir.'/2026-01-03-s2.zip'),'default seven days same scope');
        ck(is_file($other)&&is_file($manual),'other scopes/manual preserved');
        file_put_contents($tmp,'replacement');$before=sps_backup_list($dir);
        reject(fn()=>sps_backup_publish_verified($tmp,$dir,'2026-01-09-s2',true));
        ck(file_get_contents($dir.'/2026-01-09-s2.zip')==='new'&&sps_backup_list($dir)===$before,'no overwrite or retention on failure');
        symlink($dir.'/nonexistent',$dir.'/2026-01-10-s2.zip');
        reject(fn()=>sps_backup_publish_verified($tmp,$dir,'2026-01-10-s2',true));
        ck(is_link($dir.'/2026-01-10-s2.zip')&&is_file($tmp)&&sps_backup_list($dir)===$before,'dangling symlink untouched');
        unlink($dir.'/2026-01-10-s2.zip');
        sps_backup_publish_verified($tmp,$dir,'2026-01-10-s2-m1111111111111111',false);
        ck(is_file($dir.'/2026-01-03-s2.zip')&&is_file($dir.'/2026-01-10-s2-m1111111111111111.zip'),'manual full no retention');
    } finally {fclose($lock);}
} finally {sps_backup_remove_tree(DR);}
echo "PASS: $n field projection, view flags, six-language registry and backup publication scenarios.\n";
