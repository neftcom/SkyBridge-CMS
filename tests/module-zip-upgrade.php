<?php
// Real archive, SQLite and filesystem path. Run on the supported hosting runtime.
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);$root=sys_get_temp_dir().'/cms-zip-upgrade-'.bin2hex(random_bytes(12));
if (!class_exists('ZipArchive')||!in_array('sqlite',PDO::getAvailableDrivers(),true)) throw new RuntimeException('Native ZipArchive and PDO_SQLITE are required.');
mkdir($root,0700);
register_shutdown_function(static function() use($root) {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)
        $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir($root);
});
function fixture_copy(string $from,string $to): void {
    mkdir($to,0700,true);
    foreach(new FilesystemIterator($from,FilesystemIterator::SKIP_DOTS) as $entry) {
        if ($entry->isLink()) throw new LogicException('Unexpected fixture symlink.');
        $dest=$to.'/'.$entry->getFilename();
        if ($entry->isDir()) fixture_copy($entry->getPathname(),$dest);
        elseif (!copy($entry->getPathname(),$dest)) throw new RuntimeException('Fixture copy failed.');
    }
}
foreach(['system','modules','templates','data'] as $dir) fixture_copy($source.'/'.$dir,$root.'/'.$dir);
define('DR',$root);
require DR.'/system/core/module-attach.php';
require DR.'/system/classes/Module.dat';
function fixture_manifest(string $id): array {return ['id'=>$id,'api'=>1,'schema_version'=>1,'version'=>'1.0.0','storage'=>'sql','title'=>$id,'description'=>'ZIP fixture','group'=>'services','admin'=>true];}
function fixture_ddl(string $id): string {return 'CREATE TABLE '.cms_module_prefix($id)."items (id INTEGER PRIMARY KEY, label TEXT NOT NULL) STRICT;";}
foreach(['zip-success','zip-fail'] as $id) {
    $path=cms_package_directory($id);mkdir($path,0700);
    file_put_contents($path.'/module.json',json_encode(fixture_manifest($id),JSON_THROW_ON_ERROR));
    file_put_contents($path.'/schema.sql',fixture_ddl($id));
    file_put_contents($path.'/admin.php','<?php // old');
}
$db=cms_db();$n=0;
function ck(bool $ok): void {global $n;if (!$ok) throw new LogicException('Native ZIP check '.($n+1));++$n;}
function reject(callable $fn): void {try {$fn();}catch(RuntimeException|DomainException|InvalidArgumentException $e){ck(true);return;}throw new LogicException('Expected ZIP rejection.');}
foreach(['zip-success','zip-fail'] as $id) {
    Module::setEnabled($id,true,false);Module::setEnabled($id,false,true);
    $db->exec('INSERT INTO '.cms_module_prefix($id)."items(label) VALUES('keep'),('keep')");
}
function fixture_zip(string $id,?string $step=null,bool $omitStep=false,bool $corrupt=false): string {
    $m=fixture_manifest($id);$ddl=fixture_ddl($id);$prefix='modules/'.$id.'/';
    $members=[$prefix.'schema.sql'=>$ddl,$prefix.'admin.php'=>'<?php throw new LogicException("Archive code must not execute.");'];
    if ($step!==null) {
        $m['version']='1.1.0';$m['schema_version']=2;$m['schema_steps']=[2=>hash('sha256',$step)];
        $ref=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$ref->exec($ddl);$ref->exec($step);
        $members[$prefix.'schema-current.sql']=implode(";\n",$ref->query("SELECT sql FROM sqlite_schema WHERE sql IS NOT NULL AND substr(name,1,7)<>'sqlite_' ORDER BY type DESC,name")->fetchAll(PDO::FETCH_COLUMN)).";\n";
        if (!$omitStep) $members[$prefix.'migrations/000002.sql']=$step.($corrupt?' ':'');
        $template='templates/admin/modules/'.$id.'/panel.php';$m['template_files']=[$template];$members[$template]='<?php // template fixture';
    }
    $members[$prefix.'module.json']=json_encode($m,JSON_THROW_ON_ERROR);
    $path=DR.'/data/private/'.bin2hex(random_bytes(8)).'.zip';$zip=new ZipArchive();
    if ($zip->open($path,ZipArchive::CREATE|ZipArchive::EXCL)!==true) throw new RuntimeException('Fixture ZIP failed.');
    foreach($members as $name=>$content) $zip->addFromString($name,$content);
    $zip->close();return $path;
}
function apply_zip(PDO $db,string $path): array {
    $review=cms_module_zip_review($db,$path,Module::registry());
    putenv('SKYBRIDGE_MODULE_PINS='.json_encode([$review['id']=>$review['sha256']],JSON_THROW_ON_ERROR));
    return cms_module_zip_attach($db,$path,cms_module_zip_offer($review));
}
$step="ALTER TABLE mod_zip_success__items ADD COLUMN note TEXT NOT NULL DEFAULT ''; UPDATE mod_zip_success__items SET note=label;";
foreach([fixture_zip('zip-success',$step,true),fixture_zip('zip-success',$step,false,true)] as $bad)
    reject(fn()=>cms_module_zip_review($db,$bad,Module::registry()));
$path=fixture_zip('zip-success',$step);$review=cms_module_zip_review($db,$path,Module::registry());
ck(array_keys($review['migrations'])===[2]&&$review['installed']===1&&$review['schema']===2);
$receipt=apply_zip($db,$path);$job=sps_private_area('module-packages').'/'.$receipt['transaction'];
ck((int)cms_module_installed($db,'zip-success')['version']===2);
ck($db->query('SELECT note FROM mod_zip_success__items ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)===['keep','keep']);
ck(is_file($job.'/db-before.sqlite3')&&hash_file('sha256',$job.'/db-before.sqlite3')===$receipt['checkpoint']['sha256']);
ck(is_file($job.'/receipt.json')&&is_file($job.'/old/modules/zip-success/admin.php')&&!cms_module_package_pending('zip-success'));
ck(is_file(DR.'/templates/admin/modules/zip-success/panel.php')&&!file_exists(DR.'/modules/zip-success/migrations'));
ck((int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE kind='module.package.committed' AND subject=?",[$receipt['transaction']])->fetchColumn()===1);
$bad=fixture_zip('zip-fail','CREATE UNIQUE INDEX mod_zip_fail__label ON mod_zip_fail__items(label);');
reject(fn()=>apply_zip($db,$bad));
ck((int)cms_module_installed($db,'zip-fail')['version']===1&&$db->query('SELECT label FROM mod_zip_fail__items ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)===['keep','keep']);
ck(file_get_contents(DR.'/modules/zip-fail/admin.php')==='<?php // old'&&!file_exists(DR.'/templates/admin/modules/zip-fail')&&!cms_module_package_pending('zip-fail'));
ck(count(glob(sps_private_area('module-packages').'/*/rollback.json'))===1);
$fresh=apply_zip($db,fixture_zip('zip-fresh'));
ck((int)cms_module_installed($db,'zip-fresh')['version']===1&&$db->query('SELECT count(*) FROM mod_zip_fresh__items')->fetchColumn()===0);
ck(sps_storage_json_read(sps_data_path('config/module-state.dat'))['zip-fresh']===false&&!file_exists(DR.'/templates/admin/modules/zip-fresh'));
ck(cms_module_zip_pending_ids()===[]&&$db->query('PRAGMA foreign_key_check')->fetch()===false);
cms_db_integrity($db,true);putenv('SKYBRIDGE_MODULE_PINS');
echo "PASS: $n native independent ZIP schema and rollback checks.\n";
