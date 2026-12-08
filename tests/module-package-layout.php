<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/module-catalog.php';
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('Package layout check '.($n+1));++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){ck(true);return;}throw new LogicException('Expected package rejection.');}
$p=cms_module_package('sitemap');$files=['modules/sitemap/module.json'=>1,'modules/sitemap/admin.php'=>1,'templates/base-minimal/modules/sitemap/block.php'=>1];
ck(cms_module_zip_manifest_member($files)==='modules/sitemap/module.json');
ck(cms_module_zip_members($files,$p,['admin.php'])===['templates/base-minimal/modules/sitemap','modules/sitemap']);
foreach(['module.json','system/core/db.php','templates/admin/core.php','templates/base-minimal/modules/other/block.php','templates/admin/modules/sitemap/unlisted.php'] as $bad) reject(fn()=>cms_module_zip_members($files+[$bad=>1],$p,['admin.php']));
reject(fn()=>cms_module_zip_manifest_member($files+['modules/other/module.json'=>1]));
reject(fn()=>cms_module_zip_manifest_member(['module.json'=>1]));
reject(fn()=>cms_module_zip_members(array_diff_key($files,['templates/base-minimal/modules/sitemap/block.php'=>1]),$p,['admin.php']));
foreach(['templates/admin/modules/other/file.php','templates/admin/modules/sitemap/../file.php','templates/admin/modules/sitemap/.htaccess','modules/sitemap/file.php'] as $bad) reject(fn()=>cms_module_template_files(array_replace($p,['template_files'=>[$bad]])));
ck(cms_module_template_files(array_replace($p,['template_files'=>['templates/admin/modules/sitemap/panel.php']]))===['templates/admin/modules/sitemap/panel.php']);
ck(cms_module_owned_root('sitemap','templates/admin/modules/sitemap')&&!cms_module_owned_root('sitemap','templates/admin'));
$feeds=cms_module_package('feeds');
ck(cms_module_package_roots($feeds)===['modules/feeds']);
reject(fn()=>cms_module_template_files(array_replace($feeds,['template_files'=>null])));
ck(cms_module_zip_members(['modules/feeds/module.json'=>1,'modules/feeds/rss.php'=>1,'modules/feeds/json.php'=>1,'modules/feeds/routes.php'=>1,'modules/feeds/document.php'=>1],$feeds,['rss.php','json.php','routes.php','document.php'])===['modules/feeds']);
// Isolate the actual multi-root filesystem transaction from SQLite and ZIP I/O.
$source=dirname(__DIR__);$root=sys_get_temp_dir().'/cms-root-package-'.bin2hex(random_bytes(12));
mkdir($root.'/system/core',0700,true);mkdir($root.'/system/database',0700);mkdir($root.'/modules',0700);mkdir($root.'/templates/admin',0700,true);mkdir($root.'/packages',0700);
register_shutdown_function(static function() use($root) {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)
        $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir($root);
});
foreach(['core/module-attach.php','database/adapter.php','database/sqlite.php'] as $name)
    copy($source.'/system/'.$name,$root.'/system/'.$name);
foreach(['core/module-zip.php','private-storage.php'] as $name) file_put_contents($root.'/system/'.$name,"<?php\n");
function sps_storage_atomic(string $path,string $value): void {if (file_put_contents($path,$value)!==strlen($value)) throw new RuntimeException('fixture write failed');}
require $root.'/system/core/module-attach.php';
$code='modules/demo';$view='templates/admin/modules/demo';$area=$root.'/packages';
$plan=cms_module_zip_root_plan('demo',[],[$code],$area);
ck(array_keys($plan)===[$code]&&!file_exists($root.'/templates/admin/modules'));
$plan=cms_module_zip_root_plan('demo',[],[$view,$code],$area);
ck(array_keys($plan)===[$view,$code]&&!file_exists($root.'/templates/admin/modules'));
$receipt=['id'=>'demo','transaction'=>bin2hex(random_bytes(16)),'roots'=>$plan];
$job=$area.'/'.$receipt['transaction'];mkdir($job.'/new/'.$view,0700,true);mkdir($job.'/new/'.$code,0700,true);
file_put_contents($job.'/new/'.$code.'/module.json','{}');file_put_contents($job.'/new/'.$view.'/panel.php','fixture');
// Simulate failure after a first root is published, before commit.
sps_storage_atomic($area.'/demo.pending.json',json_encode($receipt,JSON_THROW_ON_ERROR));
cms_module_zip_move($job.'/new/'.$view,$root.'/'.$view);
ck(is_file($root.'/'.$view.'/panel.php')&&cms_module_zip_recover($area,'demo')===null);
ck(!file_exists($root.'/templates/admin/modules')&&!file_exists($root.'/'.$code));
$receipt['transaction']=bin2hex(random_bytes(16));$job=$area.'/'.$receipt['transaction'];mkdir($job.'/new/'.$view,0700,true);mkdir($job.'/new/'.$code,0700,true);
file_put_contents($job.'/new/'.$code.'/module.json','{}');file_put_contents($job.'/new/'.$view.'/panel.php','fixture');
ck(cms_module_zip_switch($area,$receipt)===$receipt&&is_file($root.'/'.$view.'/panel.php')&&is_file($root.'/'.$code.'/module.json'));
mkdir($root.'/templates/admin/modules/other',0700);file_put_contents($root.'/templates/admin/modules/other/panel.php','other');
$remove=['id'=>'demo','transaction'=>bin2hex(random_bytes(16)),'roots'=>cms_module_zip_root_plan('demo',[$view,$code],[],$area)];
mkdir($area.'/'.$remove['transaction'],0700);cms_module_zip_switch($area,$remove);
ck(!file_exists($root.'/'.$view)&&!file_exists($root.'/'.$code)&&is_file($root.'/templates/admin/modules/other/panel.php'));
unlink($root.'/templates/admin/modules/other/panel.php');rmdir($root.'/templates/admin/modules/other');
cms_module_zip_prune_template_parents([$view=>[]]);ck(!file_exists($root.'/templates/admin/modules'));
// A module ZIP contains only declared and digest-pinned forward steps.
require_once $source.'/system/core/schema-update-source.php';
$sql='ALTER TABLE mod_demo__items ADD COLUMN note TEXT;';
$schema=['id'=>'demo','storage'=>'sql','schema_version'=>2,'schema_steps'=>[2=>hash('sha256',$sql)]];
$step='modules/demo/migrations/000002.sql';
ck(cms_module_zip_migration_members([$step=>strlen($sql)],$schema,1)===[2=>['member'=>$step,'sha256'=>hash('sha256',$sql)]]);
ck(cms_module_zip_migration_members([],$schema,0)===[]);
reject(fn()=>cms_module_zip_migration_members([],$schema,1));
foreach(['modules/demo/migrations/000001.sql','modules/demo/migrations/000003.sql','modules/demo/migrations/run.php','modules/demo/Migrations/000002.sql','modules/demo/update/000002.sql'] as $bad)
    reject(fn()=>cms_module_zip_migration_members([$bad=>1],$schema,0));
reject(fn()=>cms_module_zip_migration_members([$step=>strlen($sql)],array_replace($schema,['storage'=>'none']),0));
mkdir($root.'/sql/migrations',0700,true);file_put_contents($root.'/sql/migrations/000002.sql',$sql);
ck(cms_module_zip_migration_sql($schema,2,$root.'/sql')===$sql);
file_put_contents($root.'/sql/migrations/000002.sql',$sql.' ');
try {cms_module_zip_migration_sql($schema,2,$root.'/sql');throw new LogicException('Expected digest rejection');} catch(RuntimeException $e) {ck(true);}
// Fake only the SQLite query; exercise real journal and filesystem operations.
class PackageJournalDb extends PDO {
    public bool $active=false;
    public int $version=1;
    public ?string $committed=null;
    public function __construct() {}
    public function inTransaction(): bool {return $this->active;}
}
class PackageJournalValue extends PDOStatement {
    public function __construct(private mixed $value) {}
    public function fetchColumn(int $column=0): mixed {return $this->value;}
}
function cms_query(PDO $db,string $sql,array $args=[]): PDOStatement {
    if (!str_contains($sql,'module.package.committed')) throw new LogicException('Unexpected fixture query.');
    return new PackageJournalValue($db->committed===$args[0]&&$args[1]===2?1:false);
}
function cms_module_installed(PDO $db,string $id): ?array {return ['version'=>$db->version];}
$journalDb=new PackageJournalDb();
mkdir($root.'/'.$code,0700);file_put_contents($root.'/'.$code.'/module.json','old code');
$stage=function() use($area,$root,$code,$view): array {
    $tx=['id'=>'demo','database'=>true,'from_schema'=>1,'schema'=>2,'transaction'=>bin2hex(random_bytes(16)),
        'roots'=>cms_module_zip_root_plan('demo',[$code],[$code,$view],$area)];
    $job=$area.'/'.$tx['transaction'];mkdir($job.'/new/'.$code,0700,true);mkdir($job.'/new/'.$view,0700,true);
    file_put_contents($job.'/new/'.$code.'/module.json','new code');file_put_contents($job.'/new/'.$view.'/panel.php','new panel');
    file_put_contents($job.'/db-before.sqlite3','fixture checkpoint');
    sps_storage_atomic($area.'/demo.pending.json',json_encode($tx,JSON_THROW_ON_ERROR));
    cms_module_zip_switch_roots($area,$tx);return $tx;
};
$tx=$stage();$job=$area.'/'.$tx['transaction'];
ck(file_get_contents($root.'/'.$code.'/module.json')==='new code');
// A file marker is not authority for a database transaction.
file_put_contents($job.'/committed','1');
ck(cms_module_zip_recover($area,'demo',$journalDb)===null&&file_get_contents($root.'/'.$code.'/module.json')==='old code');
ck(!file_exists($root.'/templates/admin/modules')&&is_file($job.'/db-before.sqlite3')&&is_file($job.'/rollback.json'));
$tx=$stage();$job=$area.'/'.$tx['transaction'];$journalDb->version=2;
try {cms_module_zip_recover($area,'demo',$journalDb);throw new LogicException('Expected inconsistent journal rejection');} catch(RuntimeException $e) {ck(true);}
ck(is_file($area.'/demo.pending.json')&&file_get_contents($root.'/'.$code.'/module.json')==='new code');
$journalDb->committed=$tx['transaction'];$journalDb->active=true;
try {cms_module_zip_recover($area,'demo',$journalDb);throw new RuntimeException('Expected active transaction rejection');} catch(LogicException $e) {ck(true);}
$journalDb->active=false;
ck(cms_module_zip_recover($area,'demo',$journalDb)===$tx&&is_file($job.'/receipt.json')&&!file_exists($area.'/demo.pending.json'));
ck(file_get_contents($root.'/'.$code.'/module.json')==='new code'&&file_get_contents($job.'/old/'.$code.'/module.json')==='old code'&&is_file($root.'/'.$view.'/panel.php'));
echo "PASS: $n root module package layout and filesystem transaction checks.\n";
