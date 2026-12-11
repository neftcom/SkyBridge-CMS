<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require DR.'/system/install-site.php';
require DR.'/system/install-database.php';
require DR.'/system/database/postgresql/install-cli.php';
require_once DR.'/system/database/postgresql/site.php';
require_once DR.'/system/admin-credentials.php';

try {
    $input=stream_get_contents(STDIN,1048577);
    if(strlen($input)>1048576) throw new InvalidArgumentException();
    $request=json_decode($input,true,64,JSON_THROW_ON_ERROR);
    $site=$request['site'];$choice=$request['choice'];$sections=$request['sections'];
    [$title,$email,$origin]=sps_install_identity($site['title'],$site['email'],$site['origin']);
    if(sps_site_origin_configured()!==$origin||!sps_site_is_generic()||$sections['site_language']!==$site['language'])
        throw new DomainException('Installation identity differs.');
    $password=$request['password'];$ddlPassword=$request['databasePassword'];
    if(!sps_admin_password_valid($password)||!is_string($ddlPassword)||$ddlPassword===''||strlen($ddlPassword)>4096) throw new InvalidArgumentException();
    $path=sps_install_pg_offer();
    $receipt=CmsPostgresqlSiteDatabase::readReceipt($path);$ctx=$receipt['context'];
    $target=['host'=>$ctx['host'],'port'=>$ctx['port'],'database'=>$ctx['database'],
        'owner'=>$ctx['roles']['owner'],'runtime'=>$ctx['roles']['runtime'],'choice'=>$choice];
    $composition=sps_install_composition($choice);
    $plan=CmsPostgresqlSchemaPlan::create($composition['selection']['modules']);
    if($plan->sha256!==$ctx['plan_sha256']) throw new DomainException('Selected modules differ from approved installation.');
    $config=['host'=>$ctx['host'],'port'=>$ctx['port'],'database'=>$ctx['database'],'user'=>$ctx['roles']['runtime']];
    $db=cms_database_adapter('postgresql')->connect($config,true); // libpq runtime credentials
    $setupLock=sps_storage_lock(sps_data_path('config/setup.lock'),true);
    $schemaLock=sps_storage_lock(sps_private_area('core').'/schema.lock',true);
    clearstatcache();
    if(cms_db_exists()) throw new DomainException('Site database already exists.');
    $binding=cms_database_binding_path();$pending=$binding.'.pending';
    $targetState=['receipt'=>$path,'review'=>hash('sha256',json_encode($receipt,JSON_THROW_ON_ERROR))];
    $state=$targetState+['request'=>hash('sha256',json_encode([$choice,$site,$sections],JSON_THROW_ON_ERROR))];
    $encoded=json_encode($state,JSON_THROW_ON_ERROR);
    $resume=is_file($pending);$prior=null;
    if($resume) {
        if(realpath($pending)!==$pending||filesize($pending)>8192||(fileperms($pending)&0077)!==0)
            throw new DomainException('Invalid pending installation.');
        $prior=json_decode(file_get_contents($pending),true,4,JSON_THROW_ON_ERROR);
        if(!is_array($prior)||array_intersect_key($prior,$targetState)!==$targetState)
            throw new DomainException('Different PostgreSQL target is pending.');
        $auth=cms_database_adapter('postgresql')->connect(array_replace($config,['user'=>$ctx['roles']['owner'],'password'=>$ddlPassword]),true);
        cms_transaction($auth,static fn(PDO $db)=>(new CmsPostgresqlRoles($ctx['roles']['owner'],$ctx['roles']['runtime']))->requireOwnerInside($db,$ctx['database']));
    }
    $prepared=$db->query("SELECT to_regnamespace('cms_site') IS NOT NULL")->fetchColumn();
    if(!$resume) {
        if($prepared||sps_install_pg_run('preview',$target,null,$ddlPassword)!==$receipt)
            throw new DomainException('PostgreSQL target differs from the reviewed empty database.');
        sps_storage_atomic($pending,$encoded);
    }
    if(!$prepared) sps_install_pg_run('prepare',$target,$receipt,$ddlPassword);
    sps_install_pg_run('verify',$target,$receipt,'');
    if($db->query('SELECT 1 FROM cms_site.core_site_owner LIMIT 1')->fetchColumn()===false) {
        // Form corrections are valid until the site transaction has committed.
        if($resume&&$state!==$prior) sps_storage_atomic($pending,$encoded);
        sps_install_pg_run('configure',$target,$receipt,'',$site,$password,$sections);
    } else {
        // A previous process may have committed the site immediately before publication.
        if(!$resume||$state!==$prior) throw new DomainException('Committed installation differs.');
        putenv('SKYBRIDGE_PG_SITE_RECEIPT='.$path);
        $installed=CmsPostgresqlSiteDatabase::connection(true);
        if(!sps_install_pg_pending_owner($installed,$composition,$title,$email,$origin,$site['language'],$password))
            throw new DomainException('Cannot resume published content.');
    }
    if(!rename($pending,$binding)) throw new RuntimeException('Site binding publication failed.');
    echo 'OK';
} catch(Throwable $error) {
    // CLI diagnostics must never include posted values, SQL or connection secrets.
    error_log('CMS PostgreSQL web setup failed ('.get_class($error).')');
    exit(1);
}
