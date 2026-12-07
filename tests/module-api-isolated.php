<?php
// This isolated test uses the real module-api and account-avatar sources.
// A fixture adapter stands in for PDO, package activation and the core
// dispatcher. Native integration is covered in module-lifecycle.php.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/diagnostic-log-fixture.php';
$assertDiagnostics=fixture_diagnostic_log(['CMS: optional avatar provider unavailable','CMS: optional avatar provider unavailable']);
$source=dirname(__DIR__);
$root=sys_get_temp_dir().'/cms-module-api-'.bin2hex(random_bytes(12));
mkdir($root.'/core',0700,true);mkdir($root.'/avatars',0700);
register_shutdown_function(static function() use($root) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir($root);
});
foreach(['module-api.php','account-avatar.php'] as $name) copy($source.'/system/core/'.$name,$root.'/core/'.$name);
foreach(['module-lifecycle.php','module-store.php','access.php','account-lifecycle.php','files.php','api.php'] as $name)
    file_put_contents($root.'/core/'.$name,"<?php\n");
// The theme resolver is covered by the real-catalogue tests. Here use the
// actual distributed asset without pulling the real storage into the PDO fixture.
file_put_contents($root.'/core/theme-contract.php',"<?php\nfunction cms_active_theme_root(): string {return ".var_export($source.'/templates/base-minimal',true).";}\nfunction cms_theme_neutral_avatar(string \$root): string {return file_get_contents(\$root.'/components/icons/avatar-neutral.svg');}\n");
function cms_module_id_valid($id): bool {return is_string($id)&&preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D',$id)===1;}
function cms_core_package(string $id): bool {return $id==='core';}
function cms_core_builtin_api_definitions(): array {return ['module.placement.render'=>[]];}
function cms_module_package(string $id): array {
    return $GLOBALS['packages'][$id]??throw new InvalidArgumentException('Package missing.');
}
function cms_package_directory(string $id): string {return $GLOBALS['root'].'/'.$id;}
function cms_module_raw_registry(): array {return [];}
function cms_module_runtime_enabled(string $id,array $registry,array $state,?PDO $db): bool {
    return ($state[$id]??false)===true&&is_dir(cms_package_directory($id));
}
function cms_store_defaults(): array {return ['@core/module-state.dat'=>'{}'];}
function cms_access_allowed(PDO $db,int $actor,string $permission): bool {return $actor===7&&$permission==='module.avatars.render'&&$GLOBALS['grant'];}
function cms_account_self_row(PDO $db,int $id,bool $owner): array {return ['birthday'=>'1980-03-21','profile_json'=>'{"data":{"gender":"male"}}'];}
function cms_account_self_profile(array $row): array {return json_decode($row['profile_json'],true);}
class FixtureValue extends PDOStatement {
    public function __construct(private mixed $value) {}
    public function fetchColumn(int $column=0): mixed {return $this->value;}
}
class FixtureDB extends PDO {
    public bool $readOnly=false;
    public bool $active=true;
    public function __construct() {}
    public function inTransaction(): bool {return $this->active;}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false {
        if ($query!=='PRAGMA query_only') throw new LogicException('Unexpected fixture query.');
        return new FixtureValue((int)$this->readOnly);
    }
    public function exec(string $statement): int|false {
        if (!in_array($statement,['PRAGMA query_only=ON','PRAGMA query_only=OFF'],true)) throw new LogicException('Unexpected fixture command.');
        $this->readOnly=str_ends_with($statement,'=ON');return 0;
    }
}
function cms_query(PDO $db,string $sql,array $args=[]): PDOStatement {
    if (!str_contains($sql,"record_key='module-state.dat'")) throw new LogicException('Unexpected fixture storage.');
    return new FixtureValue(json_encode($GLOBALS['moduleState']));
}
final class CmsCoreApiContext {
    public function __construct(public PDO $db) {}
    public static function session(PDO $db): self {return new self($db);}
}
function cms_core_api_call(string $operation,array $input,?CmsCoreApiContext $context=null,?int $version=null): array {
    $def=cms_module_api_definitions($GLOBALS['packages'])[$operation]??throw new InvalidArgumentException('Missing operation.');
    if ($version!==null&&$def['version']!==$version) throw new InvalidArgumentException('Wrong version.');
    return cms_module_api_batch($def,[$input],$context->db,null)[0];
}
require $root.'/core/module-api.php';
require $root.'/core/account-avatar.php';
$n=0;function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function rejected(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){ck(true,'rejected');return;}throw new LogicException('Invalid operation accepted.');}
$spec=['version'=>1,'access'=>'public','effect'=>'read','description'=>'Fixture image','fields'=>['gender'=>'string','birthday'=>'string'],'required'=>['gender','birthday'],'result'=>['svg'=>'string']];
$private=array_replace($spec,['access'=>'account','permission'=>'render']);
$p=['id'=>'avatars','uses'=>['modules'],'requires'=>[],'permissions'=>['render'],'provides_operations'=>['image'=>$spec,'private_image'=>$private]];
$packages=['avatars'=>$p];$moduleState=['avatars'=>false];$grant=true;
file_put_contents($root.'/avatars/api.php', <<<'PROVIDER'
<?php
$GLOBALS['loads']=($GLOBALS['loads']??0)+1;
return [
    'image'=>static function(PDO $db,array $inputs,?int $actor): array {
        if (!$db->readOnly||$actor!==null) throw new LogicException('Invalid public context.');
        if (!empty($GLOBALS['fail'])) throw new RuntimeException('Provider unavailable.');
        ++$GLOBALS['batches'];
        return array_map(static fn(array $i)=>['svg'=>$i['gender']===''?'':'<svg>'.$i['gender'].'</svg>'],$inputs);
    },
    'private_image'=>static function(PDO $db,array $inputs,?int $actor): array {
        if (!$db->readOnly||$actor!==7) throw new LogicException('Invalid private context.');
        return array_fill(0,count($inputs),['svg'=>'<svg>private</svg>']);
    }
];
PROVIDER);
$batches=0;$db=new FixtureDB();
ck(cms_module_api_exports($p,$p['provides_operations'])===$p['provides_operations'],'typed declaration');
$defs=cms_module_api_definitions($packages);$pub=$defs['module.avatars.image'];$priv=$defs['module.avatars.private_image'];
ck(count($defs)===2&&$pub['module_owner']==='avatars','namespaced catalog');
ck(!isset($GLOBALS['loads']),'catalog does not execute provider');
foreach(['write','background_db',null] as $effect) {
    $bad=$spec;$bad['effect']=$effect;rejected(fn()=>cms_module_api_exports($p,['image'=>$bad]));
}
$bad=$spec;$bad['handler']='system';rejected(fn()=>cms_module_api_exports($p,['image'=>$bad]));
$bad=$spec;$bad['result']=['data'=>'array'];rejected(fn()=>cms_module_api_exports($p,['image'=>$bad]));
$bad=$spec;$bad['result']=['rows'=>['$list'=>['title'=>'string']]];ck(cms_module_api_exports($p,['image'=>$bad])!==[],'typed nested list');
$bad=$private;unset($bad['permission']);rejected(fn()=>cms_module_api_exports($p,['image'=>$bad]));
$owner=$spec;$owner['access']='owner';$owner['result']=['count'=>'nullable_integer'];
rejected(fn()=>cms_module_api_exports($p,['owner_view'=>$owner]));
$ownerPackage=$p;$ownerPackage['uses'][]='security';
ck(cms_module_api_exports($ownerPackage,['owner_view'=>$owner])===['owner_view'=>$owner],'typed owner observation declaration');
$ownerPackage['provides_operations']['owner_view']=$owner;
$packages['avatars']=$ownerPackage;
$ownerDef=cms_module_api_definitions($packages)['module.avatars.owner_view'];
$moduleState['avatars']=true;
rejected(fn()=>cms_module_api_batch($ownerDef,[[]],$db,7));
rejected(fn()=>cms_module_api_batch($ownerDef,[[]],$db,7,true)); // no verified admin session
$moduleState['avatars']=false;
$packages['avatars']=$p;
$other=['id'=>'reader','uses'=>['modules'],'requires'=>[],'api_operations'=>['module.avatars.image'=>1]];
rejected(fn()=>cms_module_api_validate_links($other));
$own=$p;$own['api_operations']=['module.avatars.image'=>1];
cms_module_api_validate_links($own);ck(true,'own versioned export');
$own['api_operations']['module.avatars.image']=2;rejected(fn()=>cms_module_api_validate_links($own));
foreach(['/modules/reader/code.php','/templates/base-minimal/modules/reader/view.php'] as $file)
    rejected(fn()=>cms_module_api_assert_caller('module.avatars.image',$root.$file,$root));
cms_module_api_assert_caller('module.avatars.image',$root.'/modules/avatars/admin.php',$root);
cms_module_api_assert_caller('module.avatars.image',$root.'/system/core/reader.php',$root);
cms_module_api_assert_caller('module.placement.render',$root.'/modules/reader/block.php',$root);
ck(true,'own, core and core placement operations remain available');
rejected(fn()=>cms_module_api_assert_internal($root.'/modules/avatars/admin.php',$root));
rejected(fn()=>cms_module_api_assert_internal($root.'/templates/admin/modules/avatars/view.php',$root));
cms_module_api_assert_internal($root.'/system/core/api.php',$root);ck(true,'internal dispatcher reserved to core');
$bad=$p;$bad['provides_operations']['image']['result']['value']='string';rejected(fn()=>cms_module_api_check_upgrade($p,$bad));
$bad['provides_operations']['image']['version']=2;cms_module_api_check_upgrade($p,$bad);ck(true,'versioned change');
$inputs=[['gender'=>'male','birthday'=>''],['gender'=>'female','birthday'=>''],['gender'=>'','birthday'=>'']];
$neutral=['mime'=>'image/svg+xml','bytes'=>cms_account_avatar_neutral()];
ck(cms_account_avatar_display($db,7,false)===$neutral&&!isset($GLOBALS['loads']),'disabled module uses the active theme avatar without loading provider');
rejected(fn()=>cms_module_api_batch($pub,$inputs,$db,7));
$moduleState['avatars']=true;
rejected(fn()=>cms_module_api_batch($priv,$inputs,$db,null));
$grant=false;rejected(fn()=>cms_module_api_batch($priv,$inputs,$db,7));
ck(!isset($GLOBALS['loads']),'access denied before provider loading');
$grant=true;
ck(cms_module_api_batch($pub,$inputs,$db,7)===[['svg'=>'<svg>male</svg>'],['svg'=>'<svg>female</svg>'],['svg'=>'']]&&$batches===1,'one public batch, no actor');
ck(!$db->readOnly,'query-only restored');
ck(cms_module_api_batch($priv,[$inputs[0]],$db,7)===[['svg'=>'<svg>private</svg>']],'authorized account operation');
ck(cms_account_avatar_display($db,7,false)['bytes']==='<svg>male</svg>','core delegates replacement');
$fail=true;ck(cms_account_avatar_display($db,7,false)===$neutral&&!$db->readOnly,'failure restores neutral and connection state');$fail=false;
$db->readOnly=true;cms_module_api_batch($pub,$inputs,$db,null);ck($db->readOnly,'preexisting query-only preserved');$db->readOnly=false;
$db->active=false;rejected(fn()=>cms_module_api_batch($pub,$inputs,$db,null));$db->active=true;
$moduleState['avatars']=false;ck(cms_account_avatar_display($db,7,false)===$neutral,'disable after provider load');
$moduleState['avatars']=true;ck(cms_account_avatar_display($db,7,false)['bytes']==='<svg>male</svg>','reenable restores replacement');
rename($root.'/avatars',$root.'/removed');
ck(cms_account_avatar_display($db,7,false)===$neutral,'absent physical package restores neutral');
rename($root.'/removed',$root.'/avatars');
unset($packages['avatars']);ck(cms_account_avatar_display($db,7,false)===$neutral,'absent declaration restores neutral');
$packages['avatars']=$p;
unlink($root.'/avatars/api.php');ck(cms_account_avatar_display($db,7,false)===$neutral,'missing provider after loading restores neutral');
$assertDiagnostics();
echo "PASS: $n isolated module API, authorization, batch and avatar fallback checks.\n";
