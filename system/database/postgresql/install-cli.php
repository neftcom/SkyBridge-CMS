<?php
// SPDX-License-Identifier: MIT
// Shared native installation phases for the CLI and the web installer worker.
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once __DIR__.'/plan.php';
require_once dirname(__DIR__).'/baseline-receipts.php';

function sps_install_pg_input(string $path): array {
    if(str_contains($path,'://')||!is_file($path)||!is_readable($path))
        throw new InvalidArgumentException('Local installation file required.');
    $data=file_get_contents($path,false,null,0,262145);
    if(!is_string($data)||strlen($data)>262144) throw new InvalidArgumentException('Invalid installation file.');
    $value=json_decode($data,true,64,JSON_THROW_ON_ERROR);
    if(!is_array($value)) throw new InvalidArgumentException('Invalid installation object.');
    return $value;
}
function sps_install_pg_password(): string {
    $line=fgets(STDIN,4099);
    if($line===false||strlen(rtrim($line,"\r\n"))>4096)
        throw new InvalidArgumentException('Expected one password per line on stdin (maximum 4096 bytes).');
    return rtrim($line,"\r\n");
}

// A previously configured site can finish the initial content phase. Authenticate
// its existing owner and check the stored composition before writing any rows.
function sps_install_pg_pending_owner(PDO $db,array $composition,string $title,string $email,string $origin,string $language,string $password): bool {
    $owner=cms_owner_row($db);
    if($owner===null) {
        if($db->query('SELECT 1 FROM core_accounts UNION ALL SELECT 1 FROM core_records LIMIT 1')->fetchColumn()!==false)
            throw new DomainException('Unexpected application data in the prepared database.');
        return false;
    }
    require_once dirname(__DIR__,2).'/admin-credentials.php';
    $config=cms_site_settings_read($db);
    $profile=sps_site_profile_record(null,$db);
    $state=sps_storage_json_read(sps_data_path('config/module-state.dat'),[],$db);
    $active=array_keys(array_filter($state,static fn($value)=>$value===true));sort($active,SORT_STRING);
    $wanted=$composition['selection']['activate'];sort($wanted,SORT_STRING);
    if((int)$db->query('SELECT count(*) FROM core_accounts')->fetchColumn()!==1||
        !sps_admin_password_verify($password,$owner['password_hash'])||$email!==$owner['email']||
        $config['header']!==htmlspecialchars($title,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')||$config['template']!==$composition['theme']||
        $profile['origin']!==$origin||$profile['core_blocks']!==$composition['selection']['blocks']||
        cms_language_settings_snapshot($db)['default']!==$language||$active!==$wanted)
        throw new DomainException('Existing ownership or installation configuration differs.');
    foreach($composition['settings_plan'] as $target=>$entry) {
        $values=cms_component_settings_read($db,$target,$entry)['values'];
        foreach($entry['desired'] as $key=>$value) if($values[$key]!==$value)
            throw new DomainException('Existing component settings differ.');
    }
    return true;
}

function sps_install_pg_configure_inside(PDO $db,array $composition,array $site,string $password,?array $sections=null): array {
    if(array_diff(array_keys($site),['title','email','origin','language'])||
        !is_string($site['title']??null)||!is_string($site['email']??null)||!is_string($site['origin']??null))
        throw new InvalidArgumentException('Site title, email and HTTPS origin are required.');
    [$title,$email,$origin]=sps_install_identity($site['title'],$site['email'],$site['origin']);
    $origin=sps_site_primary_choice(sps_site_origin_configured(null,$db),$origin);
    $language=$site['language']??$composition['setup']['default_locale'];
    if(!in_array($language,CMS_LOCALE_IDS,true)) throw new InvalidArgumentException('Unsupported installation language.');
    $setup=$composition['setup'];
    $builder=sps_install_profile_model(cms_site_builder_model(null,$origin),$language,true,$setup);
    $sections??=['sections'=>$builder['rows'],'sections_complete'=>'1','site_language'=>$language];
    $placements=sps_install_module_plan(cms_origin_normalize($origin),$language,$setup,$composition['selection']);
    $pending=sps_install_pg_pending_owner($db,$composition,$title,$email,$origin,$language,$password);
    cms_db_seed_site_inside($db);
    if($pending) {
        sps_install_home_language($db,$language,$setup);
        sps_install_start_pages_inside($db,$sections,$origin,$placements,$language,$setup);
    } else {
        sps_install_site_inside($db,$composition,$title,$email,$origin,$password,$sections,$placements);
    }
    return ['schema'=>CMS_DB_SCHEMA,'origin'=>$origin,'theme'=>$composition['theme'],'language'=>$language,
        'active_modules'=>$composition['selection']['activate'],'blocks'=>$composition['selection']['blocks']];
}

function sps_install_pg_schema(array $args,bool $configure=false): array {
    if($configure) {
        if(count($args)!==3) throw new InvalidArgumentException('Usage: init-site.php --postgresql-site TARGET.json PREVIEW.json SITE.json');
        [$targetPath,$receiptPath,$sitePath]=$args;
        $mode='configure';
    } else {
        $mode=$args[0]??null;
        if(!in_array($mode,['preview','prepare','verify'],true)||count($args)!==($mode==='preview'?2:3))
            throw new InvalidArgumentException('Usage: init-site.php --postgresql-schema preview TARGET.json | prepare|verify TARGET.json PREVIEW.json');
        $targetPath=$args[1];$receiptPath=$args[2]??null;
    }
    if($configure&&cms_db_exists()) throw new DomainException('A clean site directory is required for PostgreSQL setup.');
    $target=sps_install_pg_input($targetPath);
    $approved=$receiptPath===null?null:sps_install_pg_input($receiptPath);
    $databasePassword=sps_install_pg_password();
    $site=$configure?sps_install_pg_input($sitePath):null;
    $ownerPassword=$configure?sps_install_pg_password():null;
    return sps_install_pg_run($mode,$target,$approved,$databasePassword,$site,$ownerPassword);
}

// Called by the two fixed CLI entry points. Web requests never supply connection coordinates.
function sps_install_pg_run(string $mode,array $target,?array $approved,string $databasePassword,
    ?array $site=null,?string $ownerPassword=null,?array $sections=null): array {
    $configure=$mode==='configure';
    if(array_diff(array_keys($target),['host','port','database','owner','runtime','choice'])||
        !is_string($target['database']??null)||!is_string($target['owner']??null)||
        !is_string($target['runtime']??null)||!is_array($target['choice']??null))
        throw new InvalidArgumentException('Invalid PostgreSQL installation target.');
    $composition=sps_install_composition($target['choice']);
    cms_core_distribution_block_preflight($composition['packages']);
    $plan=CmsPostgresqlSchemaPlan::create($composition['selection']['modules']);
    $roles=new CmsPostgresqlRoles($target['owner'],$target['runtime']);
    $runtime=$configure||$mode==='verify';
    $spec=['host'=>$target['host']??null,'port'=>$target['port']??5432,'database'=>$target['database'],
        'user'=>$runtime?$roles->runtime:$roles->owner,'password'=>$databasePassword];
    $db=cms_database_adapter('postgresql')->connect($spec,$mode==='verify');
    unset($spec['password']);
    $identity=['format'=>'skybridge.cms.fresh-postgresql/1','host'=>$spec['host'],'port'=>$spec['port'],
        'database'=>$spec['database'],'roles'=>$roles->identity(),'modules'=>array_keys($plan->modules),'schema'=>$plan->version,'plan_sha256'=>$plan->sha256];
    return cms_transaction($db,static function(PDO $db) use($mode,$identity,$plan,$roles,$approved,$site,$ownerPassword,$composition,$sections): array {
        $oid=cms_query($db,'SELECT oid::bigint FROM pg_catalog.pg_database WHERE datname=current_database() AND datname=?',
            [$identity['database']])->fetchColumn();
        if($oid===false) throw new DomainException('PostgreSQL target differs.');
        $context=$identity+['database_oid'=>(string)$oid];
        if($approved!==null&&($approved['context']??null)!==$context)
            throw new DomainException('Reviewed PostgreSQL installation context differs.');
        if($mode==='configure') {
            if(array_keys($approved)!==['context','reference']||!is_array($approved['reference']))
                throw new DomainException('Invalid reviewed schema receipt.');
            require_once __DIR__.'/runtime-candidate.php';
            return CmsPostgresqlRuntimeCandidate::configureFreshInside($db,$plan,$roles,$approved['reference'],$composition,$site,$ownerPassword,$sections);
        }
        if($mode==='verify') {
            $db->exec('SET LOCAL search_path TO pg_catalog,cms_site,pg_temp');
            $roles->verifyInside($db);
            $reference=$approved['reference']??null;
            if(!is_array($reference)) throw new DomainException('Missing reviewed schema reference.');
            $snapshot=$plan->verifyInside($db,$reference);
            CmsDatabaseBaselineReceipts::verifyRows($db,'postgresql',CmsDatabaseBaselineReceipts::derive($db,$plan,'postgresql',$snapshot));
        } else {
            $reference=CmsDatabaseBaselineReceipts::createPostgresqlInside($db,$plan,$identity['database'],$roles);
        }
        if($db->query('SELECT 1 FROM cms_site.core_database_updates LIMIT 1')->fetchColumn()!==false)
            throw new DomainException('Unexpected update history in a fresh installation.');
        $actual=['context'=>$context,'reference'=>$reference];
        if($approved!==null&&$approved!==$actual) throw new DomainException('Reviewed PostgreSQL schema differs.');
        return $actual;
    },$mode==='prepare'||$configure);
}
