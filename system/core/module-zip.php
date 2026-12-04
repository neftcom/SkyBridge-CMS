<?php
require_once __DIR__.'/db.php';

// Inspect central-directory entries and the manifest. Module code is never unpacked or loaded.
function cms_module_zip_review(PDO $db,string $path,array $registry): array {
    require_once dirname(__DIR__).'/runtime-check.php';sps_runtime_require_feature('archives');
    $invalid=static fn()=>new InvalidArgumentException(cms_t('module_zip_invalid'));
    $zip=new ZipArchive();
    if ($zip->open($path,ZipArchive::RDONLY|ZipArchive::CHECKCONS)!==true) throw $invalid();
    try {
        $files=[];$entries=[];$parents=[];
        for ($i=0;$i<$zip->numFiles;++$i) {
            $info=$zip->statIndex($i);
            if (!$info||!$zip->getExternalAttributesIndex($i,$os,$attrs)) throw $invalid();
            $name=$info['name'];$directory=str_ends_with($name,'/');$key=$directory?substr($name,0,-1):$name;
            $mode=$os===ZipArchive::OPSYS_UNIX?($attrs>>16)&0170000:0;
            if ($key===''||!preg_match('//u',$key)||preg_match('~(?:^|/)(?:\.|/|$)|[\\x00-\\x1f\\x7f:\\\\]~u',$key)||
                isset($entries[strtolower($key)])||($info['encryption_method']??0)!==0||($mode!==0&&$mode!==($directory?0040000:0100000))) throw $invalid();
            $entries[strtolower($key)]=true;
            for ($parent=dirname($key);$parent!=='.';$parent=dirname($parent)) $parents[$parent]=true;
            if (!$directory) $files[$key]=$info['size'];
        }
        // Only the manifest is read into memory. Declared SQL steps are hashed by streaming.
        if (array_intersect_key($files,$parents)) throw $invalid();
        $member=cms_module_zip_manifest_member($files);
        if ($files[$member]>1048576) throw $invalid();
        $raw=$zip->getFromName($member,1048577);
        if (!is_string($raw)||strlen($raw)!==$files[$member]) throw $invalid();
        $manifest=json_decode($raw,true,32);
        $id=$manifest['id']??null;
        if (!is_array($manifest)||!cms_module_id_valid($id)||cms_core_package($id)||!isset($manifest['version'])) throw $invalid();
        if ($member!=='modules/'.$id.'/module.json') throw $invalid();
        $m=cms_module_manifest_validate($manifest,$id);
        $known=cms_module_discovery()['packages'];
        $prospective=[$id=>$m]+$known;
        cms_module_public_route_require_unique($prospective);
        cms_module_api_check_upgrade($known[$id]??null,$m);
        foreach($prospective as $package) cms_module_api_validate_links($package,$prospective);
        foreach(array_keys($known) as $other)
            if ($other!==$id&&cms_module_prefix($other)===cms_module_prefix($id)) throw $invalid();
        $definition=!empty($registry[$id]['builtin'])?$registry[$id]:cms_module_extension_definition($m);
        $required=[];
        foreach($definition['hooks']??[] as $hook) {
            $file=$definition['hook_files'][$hook]??'modules/'.$id.'/'.$hook.'.php';
            if (str_starts_with($file,'modules/'.$id.'/')) $required[]=substr($file,strlen('modules/'.$id.'/'));
        }
        if (isset($definition['block']['provider'])&&str_starts_with($definition['block']['provider'],'modules/'.$id.'/'))
            $required[]=substr($definition['block']['provider'],strlen('modules/'.$id.'/'));
        foreach($definition['health_files']??[] as $file)
            if (str_starts_with($file,'modules/'.$id.'/')) $required[]=substr($file,strlen('modules/'.$id.'/'));
        array_push($required,...cms_module_required_members($m));
        if (($m['capabilities']['media']['source']??null)==='catalog') $required[]='media.php';
        if ($m['storage']==='sql') {
            $required[]='schema.sql';
            if ($m['schema_version']>cms_module_schema_base($m)) $required[]='schema-current.sql';
        }
        $roots=cms_module_zip_members($files,$m,$required);
        $deps=cms_module_dependency_order($id,[$id=>$m]+$known);array_pop($deps);
        $installed=cms_module_installed($db,$id);
        if ($installed&&($installed['storage']!==$m['storage']||((int)$installed['version']<cms_module_schema_base($m)||(int)$installed['version']>$m['schema_version'])))
            throw new DomainException(cms_t('module_zip_storage'));
        $steps=cms_module_zip_migration_members($files,$m,(int)($installed['version']??0));
        // Review untrusted archives with streamed hashing. Parse the SQL
        // only after independent trust verification in the private stage.
        foreach($steps as $step) {
            $stream=$zip->getStream($step['member']);
            if (!$stream) throw $invalid();
            try {
                $hash=hash_init('sha256');$bytes=hash_update_stream($hash,$stream);
                if ($bytes!==$files[$step['member']]||!hash_equals($step['sha256'],hash_final($hash))) throw $invalid();
            } finally {fclose($stream);}
        }
        ksort($files,SORT_STRING);
        return ['id'=>$id,'version'=>$m['version'],'current'=>$known[$id]['version']??null,'api'=>$m['api'],
            'schema'=>$m['schema_version'],'installed'=>(int)($installed['version']??0),'requires'=>$deps,
            'files'=>$files,'roots'=>$roots,'migrations'=>$steps,'sha256'=>hash_file('sha256',$path)];
    } finally {$zip->close();}
}
