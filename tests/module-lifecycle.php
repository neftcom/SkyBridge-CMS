<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
$root=sys_get_temp_dir().'/cms-lifecycle-'.bin2hex(random_bytes(12));
mkdir($root,0700);
register_shutdown_function(static function() use($root) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir($root);
});
function life_copy(string $from,string $to): void {
    mkdir($to,0700,true);
    foreach(new FilesystemIterator($from,FilesystemIterator::SKIP_DOTS) as $entry) {
        if ($entry->isLink()) throw new LogicException('Unexpected fixture symlink.');
        $dest=$to.'/'.$entry->getFilename();
        if ($entry->isDir()) life_copy($entry->getPathname(),$dest);
        elseif (!copy($entry->getPathname(),$dest)) throw new RuntimeException('Cannot copy fixture.');
    }
}
foreach(['system','modules','templates','data'] as $dir) life_copy($source.'/'.$dir,$root.'/'.$dir);
define('DR',$root);
function life_fixture(string $id,string $storage,int $version,array $deps,string $sql='',?string $upgrade=null): void {
    $dir=DR.'/modules/'.$id;mkdir($dir,0700);
    $m=['id'=>$id,'api'=>1,'schema_version'=>$version,'storage'=>$storage,'requires'=>$deps,'title'=>$id,'description'=>'Module fixture','group'=>'structure','admin'=>true];
    if($upgrade!==null) $m['schema_steps']=[2=>hash('sha256',$upgrade)];
    file_put_contents($dir.'/module.json',json_encode($m,JSON_THROW_ON_ERROR));
    file_put_contents($dir.'/admin.php','<?php /* fixture */');
    if($storage==='sql') file_put_contents($dir.'/schema.sql',$sql);
    if($upgrade!==null){
        $update=DR.'/install/update';$part='modules/'.$id.'/000002.sql';
        mkdir(dirname($update.'/'.$part),0700,true);file_put_contents($update.'/'.$part,$upgrade);
        $manifest=is_file($update.'/manifest.json')?json_decode(file_get_contents($update.'/manifest.json'),true,32,JSON_THROW_ON_ERROR):['format'=>1,'files'=>[]];
        $manifest['files'][$part]=hash('sha256',$upgrade);
        file_put_contents($update.'/manifest.json',json_encode($manifest,JSON_THROW_ON_ERROR));
        // A new module installed after cleanup uses a full current DDL.
        $reference=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $reference->exec('PRAGMA foreign_keys=OFF');$reference->exec($sql);$reference->exec($upgrade);
        $ddl=$reference->query("SELECT sql FROM sqlite_schema WHERE sql IS NOT NULL AND substr(name,1,7)<>'sqlite_' ORDER BY type DESC,name")->fetchAll(PDO::FETCH_COLUMN);
        file_put_contents($dir.'/schema-current.sql',implode(";\n",$ddl).";\n");
    }
}
life_fixture('fixture-base','records',1,[]);
life_fixture('fixture-other','records',1,[]);
life_fixture('fixture-notes','sql',2,[],
    "CREATE TABLE mod_fixture_notes__notes (id INTEGER PRIMARY KEY,account_id INTEGER REFERENCES core_accounts(id) ON DELETE CASCADE,body TEXT NOT NULL DEFAULT 'a;b') STRICT; CREATE INDEX mod_fixture_notes__body ON mod_fixture_notes__notes(body);",
    "ALTER TABLE mod_fixture_notes__notes ADD COLUMN pinned INTEGER NOT NULL DEFAULT 0 CHECK(pinned IN (0,1));\nALTER TABLE mod_fixture_notes__notes ADD COLUMN title TEXT;\nUPDATE mod_fixture_notes__notes SET title=body;\nDROP INDEX mod_fixture_notes__body;\nALTER TABLE mod_fixture_notes__notes RENAME COLUMN title TO caption;\nALTER TABLE mod_fixture_notes__notes DROP COLUMN body;\nCREATE INDEX mod_fixture_notes__pinned ON mod_fixture_notes__notes(pinned);");
life_fixture('fixture-broken','sql',1,[],
    "CREATE TABLE mod_fixture_broken__first (id INTEGER PRIMARY KEY) STRICT; CREATE TABLE mod_fixture_broken__bad (value INVALID) STRICT;");
life_fixture('fixture-failed-upgrade','sql',2,[],
    "CREATE TABLE mod_fixture_failed_upgrade__items (id INTEGER PRIMARY KEY, label TEXT NOT NULL) STRICT;",
    "UPDATE mod_fixture_failed_upgrade__items SET label='duplicate'; CREATE UNIQUE INDEX mod_fixture_failed_upgrade__labels ON mod_fixture_failed_upgrade__items(label);");
life_fixture('fixture-dependent','records',1,['fixture-base']);
life_fixture('fixture-cycle-a','records',1,['fixture-cycle-b']);
life_fixture('fixture-cycle-b','records',1,['fixture-cycle-a']);
life_fixture('zip-update','none',1,[]);
$updateManifest=DR.'/modules/zip-update/module.json';
$prior=json_decode(file_get_contents($updateManifest),true,32,JSON_THROW_ON_ERROR);
$prior['version']='1.0.0';file_put_contents($updateManifest,json_encode($prior,JSON_THROW_ON_ERROR));
require DR.'/system/core/db-update.php';
require DR.'/system/classes/System.dat';
require DR.'/system/classes/Module.dat';
function life_check(bool $ok,string $label): void {if (!$ok) throw new LogicException($label);}
function life_reject(callable $fn): void {try {$fn();}catch(RuntimeException|InvalidArgumentException|DomainException $e){return;}throw new LogicException('Expected lifecycle rejection.');}
function life_table(PDO $db,string $name): bool {return cms_query($db,"SELECT 1 FROM sqlite_schema WHERE type='table' AND name=?",[$name])->fetchColumn()!==false;}
$db=cms_db();
life_check(life_table($db,'core_accounts')&&life_table($db,'core_records')&&!life_table($db,'module_records'),'core only at initialization');
life_check(!life_table($db,'mod_gallery__albums')&&!life_table($db,'mod_newstape__records'),'no unused module tables');
// Actual optional provider, owned settings and private avatar endpoint model.
require_once DR.'/system/core/account-avatar.php';
require_once DR.'/modules/avatars/model.php';
life_check(!Module::requested('avatars')&&!life_table($db,'mod_avatars__records'),'avatars optional and not installed by default');
$avatarActor=cms_account_create('avatar-fixture','avatar-fixture@example.test','avatar-fixture-password',true);
$neutralAvatar=cms_account_avatar_display($db,$avatarActor,false);
life_check($neutralAvatar===['mime'=>'image/svg+xml','bytes'=>cms_account_avatar_neutral()],'disabled provider uses core neutral');
Module::setEnabled('avatars',true,false);
life_check(Module::enabled('avatars')&&cms_avatars_settings()===['mode'=>'neutral','revision'=>0],'real activation, safe default');
life_check(Module::adminRequest('avatars','index','POST')===200,'owner settings route');
cms_avatars_settings_save('gender','0');
life_check(cms_avatars_settings()===['mode'=>'gender','revision'=>1],'persist mode');
life_reject(fn()=>cms_avatars_settings_save('zodiac','0'));
$avatarProfile=static function(string $gender,string $birthday) use($db,$avatarActor): void {
    $p=cms_account_self_model($db,$avatarActor,false);
    cms_transaction($db,static fn(PDO $db)=>cms_account_self_write_inside($db,$avatarActor,false,'account_profile',['revision'=>$p['revision'],'gender'=>$gender,'birthday'=>$birthday,'about'=>'']));
};
$avatarProfile('male','');
life_check(cms_account_avatar_display($db,$avatarActor,false)['bytes']===cms_avatars_svg('male'),'gender without birthday');
$ctx=CmsCoreApiContext::anonymous();
$inputs=[['gender'=>'male','birthday'=>''],['gender'=>'female','birthday'=>''],['gender'=>'','birthday'=>'']];
$images=cms_core_api_read_many('module.avatars.image',$inputs,$ctx);
life_check($images===[['svg'=>cms_avatars_svg('male')],['svg'=>cms_avatars_svg('female')],['svg'=>'']],'same module operation batches different inputs');
life_reject(fn()=>cms_core_api_call('module.avatars.image',$inputs[0],$ctx,2));
life_check((int)$db->query('PRAGMA query_only')->fetchColumn()===0,'connection write state restored');
$avatarProfile('','1985-04-15');
life_check(cms_account_avatar_display($db,$avatarActor,false)===$neutralAvatar,'missing gender despite birthday');
foreach (['decade'=>'1980','generation'=>'millennials','planet'=>'planet_moon','zodiac'=>'aries'] as $mode=>$key) {
    cms_avatars_settings_save($mode,(string)cms_avatars_settings()['revision']);
    life_check(cms_account_avatar_display($db,$avatarActor,false)['bytes']===cms_avatars_svg($key),'birth mode without gender '.$mode);
    $avatarProfile('male','');
    life_check(cms_account_avatar_display($db,$avatarActor,false)===$neutralAvatar,'birth mode without birthday '.$mode);
    $avatarProfile('','1985-04-15');
}
$modeBefore=cms_avatars_settings();
Module::setEnabled('avatars',false,true);
life_check(cms_account_avatar_display($db,$avatarActor,false)===$neutralAvatar&&cms_avatars_settings()===$modeBefore,'disable preserves settings and restores neutral');
life_reject(fn()=>cms_avatars_settings_save('gender',(string)$modeBefore['revision']));
Module::setEnabled('avatars',true,false);
life_check(cms_account_avatar_display($db,$avatarActor,false)['bytes']===cms_avatars_svg('aries'),'reenable restores selected mode');
// The package may disappear even after discovery in this request.
$avatarPackage=DR.'/modules/avatars';$hiddenPackage=DR.'/avatars-absent';
if (!rename($avatarPackage,$hiddenPackage)) throw new RuntimeException('Cannot stage absent package fixture.');
try {
    life_check(cms_account_avatar_display($db,$avatarActor,false)===$neutralAvatar,'physically absent module restores core avatar');
} finally {if (!rename($hiddenPackage,$avatarPackage)) throw new RuntimeException('Cannot restore fixture package.');}
life_check(cms_account_avatar_display($db,$avatarActor,false)['bytes']===cms_avatars_svg('aries'),'provider returns after restoration');
Module::setEnabled('avatars',false,true);

// Sitemap owns search-engine connections and observations; preserve its placement and the
// shared address policy in the ordinary maintenance/checkpoint transaction.
require_once DR.'/system/core/public-addresses.php';
require_once DR.'/system/core/module-public-routes.php';
putenv('SPS_SITE_URL=https://example.test');
$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true,'locale'=>null,'home_uid'=>''];
life_check(Module::requested('sitemap')&&!cms_core_package('sitemap'),'distributed sitemap is optional, initially enabled');
cms_transaction($db,static fn(PDO $db)=>cms_module_prepare_inside($db,'sitemap'));
$mapUid=$db->query('SELECT uid FROM core_pages ORDER BY position,uid LIMIT 1')->fetchColumn();
$mapBlock=cms_block_save(['page_uid'=>$mapUid,'module_id'=>'sitemap','position'=>99,'enabled'=>1,
    'config'=>['size'=>5,'display_variant'=>'columns','pagination_variant'=>'compact']]);
$mapRow=static fn()=>cms_query($db,'SELECT * FROM core_page_blocks WHERE id=?',[$mapBlock])->fetch();
$oldMap=$mapRow();
cms_public_address_save(['tabs'=>false,'types_off'=>[]],cms_public_address_revision(cms_public_address_policy(),cms_public_address_catalog()));
$addressPolicy=cms_public_address_policy();
life_check(cms_module_installed($db,'sitemap')['storage']==='sql'&&life_table($db,'mod_sitemap__connections')&&life_table($db,'mod_sitemap__attempts'),'current sitemap schema installed directly');
$readMap=static fn(string $method='GET',array $query=[])=>cms_transaction($db,static fn(PDO $db)=>cms_module_public_route_response('/sitemap.xml',$query,$method,$db));
$xml=$readMap();life_check($xml['status']===200&&str_contains($xml['body'],'<urlset'),'active optional XML route');
life_check($readMap('HEAD')===['status'=>200,'body'=>'']&&$readMap('POST')===['status'=>405,'body'=>''],'HTTP methods are kernel-owned');
$xmlApi=cms_core_api_call('module.sitemap.xml',[],CmsCoreApiContext::session($db),1);
life_reject(fn()=>cms_core_api_call('module.sitemap.observations',['origin'=>'https://example.test','number'=>1,'size'=>30],CmsCoreApiContext::anonymous(),1));
life_reject(fn()=>cms_core_api_call('module.sitemap.summary',['origin'=>'https://example.test'],CmsCoreApiContext::session($db),1));
life_reject(fn()=>cms_core_api_call('module.sitemap.summary',['origin'=>'https://example.test'],CmsCoreApiContext::owner($db),1));
life_check($xmlApi===$xml,'same XML adapter for registered API and public route');
$address=static fn()=>cms_core_api_call('public_addresses.page',['number'=>1,'size'=>20],CmsCoreApiContext::session($db),1);
$catalogBefore=$address();
Module::setEnabled('sitemap',false,true);
life_check($readMap()===['status'=>404,'body'=>'']&&$address()===$catalogBefore&&$mapRow()===$oldMap,'disable removes route, not addresses or placement');
life_check(!cms_theme_block_file(cms_active_theme_root(),'ext-sitemap'),'disabled bundled template not dispatched');
$mapPackage=DR.'/modules/sitemap';$mapAbsent=DR.'/sitemap-absent';
if (!rename($mapPackage,$mapAbsent)) throw new RuntimeException('Cannot stage missing sitemap fixture.');
try {
    life_check($readMap()===['status'=>404,'body'=>'']&&$address()===$catalogBefore,'absent package has no common service dependency');
    life_check(life_table($db,'mod_sitemap__connections')&&life_table($db,'mod_sitemap__attempts'),'detached sitemap retains owned observations');
} finally {if (!rename($mapAbsent,$mapPackage)) throw new RuntimeException('Cannot restore sitemap fixture.');}
Module::setEnabled('sitemap',true,false);
life_check($readMap()===$xml&&$mapRow()===$oldMap&&cms_public_address_policy()===$addressPolicy,'reenable restores route and prior choices');

life_check(isset(Module::registry()['fixture-notes'])&&!Module::requested('fixture-notes'),'automatic registration, disabled by default');
life_check(cms_module_prefix('a')!==cms_module_prefix('a-b')&&!str_starts_with(cms_module_prefix('a-b'),cms_module_prefix('a')),'nonoverlapping table namespaces');
life_check(cms_module_dependency_order('fixture-notes')===['fixture-notes'],'independent schema preparation');
life_reject(fn()=>Module::setEnabled('fixture-dependent',true,false));
life_check(!isset(Module::registry()['fixture-dependent'])&&!life_table($db,'mod_fixture_dependent__records'),'foreign manifest rejected before activation');
life_reject(fn()=>cms_module_dependency_order('fixture-cycle-a'));
// All three invalid fixtures must be rejected by the fresh deployment scan,
// not silently ignored by maintenance. Only the disposable negative fixtures
// are removed from discovery before testing independent valid upgrades.
$invalidPackages=['fixture-dependent','fixture-cycle-a','fixture-cycle-b'];
$scan=cms_module_scan_packages();
foreach($invalidPackages as $id) {
    life_check(!isset($scan['packages'][$id])&&($scan['errors'][$id]??null)==='Modules may depend only on core services.',
        'foreign dependency rejected by fresh scanner: '.$id);
}
life_reject(fn()=>cms_db_update_plan($db));
$negativeArea=DR.'/rejected-fixture-packages';
if(!mkdir($negativeArea,0700)) throw new RuntimeException('Cannot create rejected fixture directory.');
foreach($invalidPackages as $id) {
    if(!rename(DR.'/modules/'.$id,$negativeArea.'/'.$id)) throw new RuntimeException('Cannot isolate invalid fixture.');
}
$scan=cms_module_scan_packages();
life_check(!$scan['errors']&&isset($scan['packages']['fixture-notes']),'valid distribution remains eligible for schema maintenance');
require_once DR.'/system/core/module-zip.php';
$archive=$root.'/inspect.zip';$writer=new ZipArchive();$writer->open($archive,ZipArchive::CREATE);
$manifest=['id'=>'zip-demo','api'=>1,'version'=>'1.2.0','schema_version'=>1,'storage'=>'none','title'=>'Demo','description'=>'Review','group'=>'services','admin'=>true];
$writer->addEmptyDir('templates/admin/modules/zip-demo');
$writer->addFromString('modules/zip-demo/module.json',json_encode($manifest));$writer->addFromString('modules/zip-demo/admin.php','<?php throw new LogicException("Archive code executed.");');$writer->close();
$inspection=cms_module_zip_review($db,$archive,Module::registry());
life_check($inspection['id']==='zip-demo'&&$inspection['version']==='1.2.0'&&$inspection['current']===null&&$inspection['sha256']===hash_file('sha256',$archive)&&!is_dir(DR.'/modules/zip-demo'),'read-only ZIP inspection');
require_once DR.'/system/core/module-attach.php';
$offer=cms_module_zip_offer($inspection);
life_reject(fn()=>cms_module_zip_attach($db,$archive,$offer));
life_check(!file_exists(DR.'/modules/zip-demo'),'untrusted package does not publish');
putenv('SKYBRIDGE_MODULE_PINS='.json_encode(['zip-demo'=>$inspection['sha256']]));
$receipt=cms_module_zip_attach($db,$archive,$offer);
$area=sps_private_area('module-packages');
life_check(is_file(DR.'/modules/zip-demo/admin.php')&&is_file($area.'/'.$receipt['transaction'].'/receipt.json')&&$receipt['sha256']===$inspection['sha256']&&!file_exists(DR.'/templates/admin/modules/zip-demo')&&is_file(DR.'/templates/admin/modules/veda/workspace.php'),'confirmed reviewed bytes published with receipt; empty ZIP directories ignored and other module views preserved');
life_reject(fn()=>cms_module_zip_attach($db,$archive,$offer));
$updateArchive=DR.'/data/private/update.zip';$writer->open($updateArchive,ZipArchive::CREATE);
$prior['version']='1.1.0';$writer->addFromString('modules/zip-update/module.json',json_encode($prior,JSON_THROW_ON_ERROR));
$writer->addFromString('modules/zip-update/admin.php','<?php // version 1.1.0');$writer->close();
$update=cms_module_zip_review($db,$updateArchive,Module::registry());$offered=cms_module_zip_offer($update);
putenv('SKYBRIDGE_MODULE_PINS='.json_encode(['zip-update'=>$update['sha256']]));
Module::setEnabled('zip-update',true,false);
life_reject(fn()=>cms_module_zip_attach($db,$updateArchive,$offered));
Module::setEnabled('zip-update',false,true);
// Re-review after activation initialized the database.
$offered=cms_module_zip_offer(cms_module_zip_review($db,$updateArchive,Module::registry()));
$priorCode=file_get_contents(DR.'/modules/zip-update/admin.php');
$receipt=cms_module_zip_attach($db,$updateArchive,$offered);
life_check(file_get_contents($area.'/'.$receipt['transaction'].'/old/modules/zip-update/admin.php')===$priorCode&&$receipt['previous']==='1.0.0'&&!Module::requested('zip-update'),'disabled upgrade retains previous code and state');
$job=bin2hex(random_bytes(16));mkdir($area.'/'.$job,0700);mkdir($area.'/'.$job.'/new/modules/zip-update',0700,true);mkdir($area.'/'.$job.'/old/modules',0700,true);
rename(DR.'/modules/zip-update',$area.'/'.$job.'/old/modules/zip-update');
sps_storage_atomic($area.'/zip-update.pending.json',json_encode(array_replace($receipt,['transaction'=>$job]),JSON_THROW_ON_ERROR));
cms_module_zip_recover($area,'zip-update');
life_check(is_file(DR.'/modules/zip-update/module.json')&&!is_dir($area.'/'.$job),'interrupted switch restores previous directory');
putenv('SKYBRIDGE_MODULE_PINS');
$writer->open($archive);$writer->deleteName('modules/zip-demo/admin.php');$writer->close();
life_reject(fn()=>cms_module_zip_review($db,$archive,Module::registry()));
Module::setEnabled('fixture-base',true,false);
life_check(Module::enabled('fixture-base')&&life_table($db,'mod_fixture_base__records'),'activation creates records table');
life_check(Module::enabledMany(['fixture-base','fixture-notes','missing-provider'])===['fixture-base'=>true,'fixture-notes'=>false,'missing-provider'=>false],'batch reads current activation and missing package');
$p=cms_module_package('fixture-notes');$v1=$p;$v1['schema_version']=1;
cms_transaction($db,static fn(PDO $db)=>cms_module_prepare_one($db,$v1,false));
cms_query($db,'INSERT INTO mod_fixture_notes__notes(body) VALUES(?)',['preserved']);
life_reject(fn()=>Module::setEnabled('fixture-notes',true,false));
$preview=cms_module_pending_steps($p,1);
life_check(array_keys($preview)===[2]&&$preview[2]['operations']&&$preview[2]['sha256']===hash('sha256',cms_module_migration_sql($p,2)),'review reads the actual pending migration');
life_check(cms_module_schema_status('fixture-notes')['installed']===1,'activation does not bypass maintenance');
// ZIP publication happened after the request discovery snapshot was built.
// A schema plan must use the current manifest data without loading module PHP.
$plan=cms_db_update_plan($db);
life_check(isset($plan['modules']['zip-demo'])&&!isset($plan['modules']['zip-demo']['detached'])&&$plan['modules']['zip-demo']['storage']==='none','newly attached stateless package appears in the live plan');
$zipManifest=DR.'/modules/zip-demo/module.json';$rawZipManifest=file_get_contents($zipManifest);
file_put_contents($zipManifest,'{}');
try {life_reject(fn()=>cms_db_update_plan($db));} finally {file_put_contents($zipManifest,$rawZipManifest);}
$zipAbsent=DR.'/zip-demo-absent';
if (!rename(DR.'/modules/zip-demo',$zipAbsent)) throw new RuntimeException('Cannot stage detached fixture.');
try {life_check(cms_db_update_plan($db)['modules']['zip-demo']['detached']===true,'physically detached empty receipt accepted');}
finally {if (!rename($zipAbsent,DR.'/modules/zip-demo')) throw new RuntimeException('Cannot restore attached fixture.');}
life_check(cms_db_update_plan($db)['id']===$plan['id'],'restored package returns to exact reviewed plan');
$upgrade=cms_db_apply_update($db,$plan['id']);
life_check($upgrade['status']==='UPDATED'&&cms_db_checkpoint_verify($upgrade['checkpoint'])['database']['schema']===CMS_DB_SCHEMA,'module-only update has independent checkpoint');
Module::setEnabled('fixture-notes',true,false);
life_check(Module::enabled('fixture-notes')&&cms_module_schema_status('fixture-notes')['installed']===2,'ordered schema upgrade');
life_check(Module::enabledMany(['fixture-base','fixture-notes'])===['fixture-base'=>true,'fixture-notes'=>true],'batch accepts two independent modules');
life_check($db->query('SELECT caption FROM mod_fixture_notes__notes')->fetchColumn()==='preserved','data backfill and column rename preserve data');
life_check(!in_array('body',array_column($db->query('PRAGMA table_info(mod_fixture_notes__notes)')->fetchAll(),'name'),true),'obsolete column removed');
$owned=cms_module_owned_objects($db,'fixture-notes');
life_check(!isset($owned['mod_fixture_notes__body'])&&isset($owned['mod_fixture_notes__pinned']),'index ownership updated');
life_check((int)$db->query('SELECT pinned FROM mod_fixture_notes__notes')->fetchColumn()===0,'new column default');
Module::setEnabled('fixture-base',false,true);
life_check(Module::enabled('fixture-notes'),'disabling unrelated package preserves notes');
Module::setEnabled('fixture-base',true,false);
Module::setEnabled('fixture-notes',false,true);
life_check(!Module::enabled('fixture-notes')&&life_table($db,'mod_fixture_notes__notes'),'disable preserves tables');
life_check(Module::enabledMany(['fixture-base','fixture-notes'])===['fixture-base'=>true,'fixture-notes'=>false],'new batch observes revocation');
Module::setEnabled('fixture-notes',true,false);
life_check((int)$db->query('SELECT count(*) FROM mod_fixture_notes__notes')->fetchColumn()===1,'reenable preserves records');
life_check((int)cms_query($db,'SELECT count(*) FROM core_module_migrations WHERE module_id=?',['fixture-notes'])->fetchColumn()===2,'no repeated migration');
$v1=cms_module_package('fixture-failed-upgrade');$v1['schema_version']=1;
cms_transaction($db,static fn(PDO $db)=>cms_module_prepare_one($db,$v1,false));
$db->exec("INSERT INTO mod_fixture_failed_upgrade__items(label) VALUES('first'),('second')");
life_reject(fn()=>Module::setEnabled('fixture-failed-upgrade',true,false));
$before=glob(sps_private_area('db-updates').'/*/checkpoint.json')?:[];
life_reject(fn()=>cms_db_apply_update($db,cms_db_update_plan($db)['id']));
$after=glob(sps_private_area('db-updates').'/*/checkpoint.json')?:[];
life_check(count($after)===count($before)+1,'failed migration retains checkpoint');
life_check($db->query('SELECT label FROM mod_fixture_failed_upgrade__items ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)===['first','second'],'failed upgrade rolls back data transformation');
life_check(cms_module_schema_status('fixture-failed-upgrade')['installed']===1&&!Module::requested('fixture-failed-upgrade'),'failed upgrade preserves version and activation');
$db->exec('CREATE TABLE external_fixture (ref INTEGER REFERENCES mod_fixture_notes__notes(id))');
life_reject(fn()=>cms_module_migration_boundary($db,'mod_fixture_notes__'));
$db->exec('DROP TABLE external_fixture');
$db->exec('CREATE TRIGGER external_trigger AFTER UPDATE ON mod_fixture_notes__notes BEGIN SELECT 1; END');
life_reject(fn()=>cms_module_migration_boundary($db,'mod_fixture_notes__'));
$db->exec('DROP TRIGGER external_trigger');
$db->exec('CREATE INDEX mod_fixture_notes__drift ON mod_fixture_notes__notes(caption)');
life_check(!Module::enabled('fixture-notes'),'runtime rejects unregistered schema drift');
life_check(Module::enabledMany(['fixture-base','fixture-notes'])===['fixture-base'=>true,'fixture-notes'=>false],'batch rejects unregistered schema drift without disabling peer');
$db->exec('DROP INDEX mod_fixture_notes__drift');
life_check(Module::enabled('fixture-notes'),'runtime accepts restored schema');
life_check(Module::enabledMany(['fixture-notes'])===['fixture-notes'=>true],'fresh batch accepts restored schema');
life_reject(fn()=>Module::setEnabled('fixture-broken',true,false));
life_check(!Module::requested('fixture-broken')&&!life_table($db,'mod_fixture_broken__first')&&cms_module_installed($db,'fixture-broken')===null,'failed DDL rolls back schema and activation');
life_reject(fn()=>cms_module_ddl('ALTER TABLE core_accounts ADD COLUMN extra TEXT','mod_fixture_notes__'));
life_reject(fn()=>cms_module_ddl('CREATE TABLE mod_fixture_notes__x AS SELECT * FROM core_accounts','mod_fixture_notes__'));
life_reject(fn()=>cms_module_ddl('CREATE TABLE mod_fixture_notes__x (id INTEGER REFERENCES core_records)','mod_fixture_notes__'));
life_reject(fn()=>cms_module_ddl('CREATE TABLE mod_fixture_notes__x (id INTEGER REFERENCES mod_fixture_base__records)','mod_fixture_notes__'));
life_check(count(cms_module_ddl("CREATE TABLE mod_fixture_notes__x (body TEXT DEFAULT 'x;y');",'mod_fixture_notes__'))===1,'quoted semicolon');
$path=sps_module_data('fixture-base').'/list.dat';sps_storage_atomic($path,"a^First\n");
$other=sps_module_data('fixture-other').'/list.dat';sps_storage_atomic($other,"a^Second\n");
life_check(life_table($db,'mod_fixture_base__records')&&life_table($db,'mod_fixture_other__records'),'separate record tables');
life_check(sps_record_read_bytes($path)==="a^First\n"&&sps_record_read_bytes($other)==="a^Second\n",'same record IDs in distinct modules');
life_check((int)$db->query("SELECT count(*) FROM core_records WHERE space LIKE 'module:%'")->fetchColumn()===0,'no application records in core');
life_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
life_reject(fn()=>Module::removePackage('fixture-base'));
Module::setEnabled('fixture-notes',false,true);
Module::setEnabled('fixture-base',false,true);
life_check(Module::removePackage('fixture-base'),'disabled package detached');
life_check(!is_dir(DR.'/modules/fixture-base')&&life_table($db,'mod_fixture_base__records'),'package removal preserves data');
life_check(count(glob(DR.'/data/private/module-packages/*/old/modules/fixture-base'))===1,'package retained in private recovery area');
echo "PASS: module discovery, activation, schema ownership, upgrade, dependency checks, removal and rollback.\n";
