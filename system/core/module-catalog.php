<?php
// Deployed manifests are descriptive JSON, never executable installer code.
// A web request cannot upload, register or evaluate PHP. Deployment owner
// places a reviewed module bundle in modules/<id> and its presentation in templates.
const CMS_MODULE_API=1;
function cms_module_id_valid($id): bool {
    return is_string($id)&&preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D',$id)===1;
}
function cms_module_prefix(string $id): string {
    if (!cms_module_id_valid($id)) throw new InvalidArgumentException('Invalid module ID.');
    return 'mod_'.str_replace(['.','-'],'_',$id).'__';
}
function cms_module_code_root(): string {return dirname(__DIR__,2).'/modules';}
function cms_module_action_names($value): array {
    if (!is_array($value)||!array_is_list($value)) throw new InvalidArgumentException('Invalid module actions.');
    foreach($value as $v) if (!is_string($v)||!preg_match('/^[a-z][a-z0-9_-]*$/D',$v)) throw new InvalidArgumentException('Invalid action name.');
    return array_values(array_unique($value));
}
function cms_module_manifest_validate(array $m,string $id): array {
    if (!cms_module_id_valid($id)||($m['id']??null)!==$id||($m['api']??null)!==CMS_MODULE_API
        ||!is_int($m['schema_version']??null)||$m['schema_version']<1
        ||!in_array($m['storage']??null,['records','sql','none','core'],true))
        throw new InvalidArgumentException('Invalid module manifest or core API version.');
    $requires=$m['requires']??[];
    if (!is_array($requires)||!array_is_list($requires)) throw new InvalidArgumentException('Invalid dependencies.');
    foreach($requires as $dep) if (!cms_module_id_valid($dep)||$dep===$id) throw new InvalidArgumentException('Invalid dependency.');
    $m['requires']=array_values(array_unique($requires));
    $keys=['id','api','schema_version','storage','requires','permissions','title','description','group','admin','block','views','writes'];
    if (array_diff(array_keys($m),$keys)) throw new DomainException('Unsupported manifest fields; role, group and grant assignments belong exclusively to the core.');
    $m['permissions']=cms_module_action_names($m['permissions']??[]);
    // Only the deployment-owned file service may own core logical records.
    if ($m['storage']==='core'&&$id!=='file_manager') throw new InvalidArgumentException('Core storage is reserved.');
    if ($m['storage']!=='sql'&&$m['schema_version']!==1)
        throw new InvalidArgumentException('This storage contract has only one schema version.');
    return $m;
}
function cms_module_discovery(): array {
    static $result=null;
    if ($result!==null) return $result;
    $root=cms_module_code_root();$packages=[];$errors=[];$prefixes=[];
    foreach(glob($root.'/*/module.json')?:[] as $path) {
        $id=basename(dirname($path));
        try {
            if (!cms_module_id_valid($id)||realpath($path)!==$path||!is_file($path)||!is_readable($path))
                throw new RuntimeException('Invalid manifest location.');
            $raw=file_get_contents($path);
            if ($raw===false) throw new RuntimeException('Cannot read manifest.');
            $m=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if (!is_array($m)) throw new InvalidArgumentException('Invalid manifest.');
            $m=cms_module_manifest_validate($m,$id);
            $prefix=cms_module_prefix($id);
            if (isset($prefixes[$prefix])) {
                $other=$prefixes[$prefix];unset($packages[$other]);
                $errors[$other]='Table prefix conflicts with '.$id;
                throw new RuntimeException('Table prefix conflicts with '.$other);
            }
            $prefixes[$prefix]=$id;
            $packages[$id]=$m;
        } catch(Throwable $e) {$errors[$id]=$e->getMessage();}
    }
    return $result=['packages'=>$packages,'errors'=>$errors];
}
function cms_module_package(string $id): array {
    return cms_module_discovery()['packages'][$id]??throw new InvalidArgumentException('Module package unavailable: '.$id);
}
// Extension registration is limited to the public block contract and a
// protected administration controller. No arbitrary HTTP path or hook mapping.
function cms_module_extension_definition(array $m): array {
    $id=$m['id'];
    foreach(['title','description'] as $field)
        if (!is_string($m[$field]??null)||trim($m[$field])===''||!preg_match('//u',$m[$field]))
            throw new InvalidArgumentException('Missing extension '.$field.'.');
    $groups=['materials'=>'Материалы','services'=>'Каналы и сервисы','structure'=>'Устройство сайта'];
    $group=$groups[$m['group']??'']??throw new InvalidArgumentException('Unknown module group.');
    $admin=$m['admin']??false;$block=$m['block']??false;
    if (!is_bool($admin)||!is_bool($block)||(!$admin&&!$block)) throw new InvalidArgumentException('Missing module entrypoint.');
    $def=['title'=>$m['title'],'description'=>$m['description'],'group'=>$group,'hooks'=>$admin?['admin']:[],
        'views'=>cms_module_action_names($m['views']??[]),'writes'=>cms_module_action_names($m['writes']??[]),
        'optional'=>true,'relations'=>[],'health_files'=>[],'extensions'=>['pdo_sqlite'],
        'technical'=>[],'requires'=>$m['requires'],'schema_version'=>$m['schema_version'],'storage'=>$m['storage']];
    if ($admin) $def['work_url']='module.php?module='.rawurlencode($id);
    if ($block) {
        $view='ext-'.str_replace(['.','_'],'-',$id);
        $def['block']=['provider'=>'modules/'.$id.'/block.php','view'=>$view];
        if (!$admin) $def['work_url']='core.php?view=blocks';
    }
    return $def;
}
function cms_module_dependency_order(string $id,?array $packages=null): array {
    $packages??=cms_module_discovery()['packages'];
    $out=[];$visiting=[];$done=[];
    $visit=static function(string $name) use(&$visit,&$out,&$visiting,&$done,$packages): void {
        if (isset($done[$name])) return;
        if (isset($visiting[$name])) throw new DomainException('Circular module dependency: '.$name);
        $m=$packages[$name]??throw new DomainException('Missing dependency: '.$name);
        $visiting[$name]=true;
        foreach($m['requires']??[] as $dep) $visit($dep);
        unset($visiting[$name]);$done[$name]=true;$out[]=$name;
    };
    $visit($id);return $out;
}
