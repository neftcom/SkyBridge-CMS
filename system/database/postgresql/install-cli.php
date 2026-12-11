<?php
// SPDX-License-Identifier: MIT
// CLI phase of fresh installation. The existing site connection stays in use
// until the application bootstrap for the chosen backend is installed.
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
function sps_install_pg_schema(array $args): array {
    $mode=$args[0]??null;
    if(!in_array($mode,['preview','prepare','verify'],true)||count($args)!==($mode==='preview'?2:3))
        throw new InvalidArgumentException('Usage: init-site.php --postgresql-schema preview TARGET.json | prepare|verify TARGET.json PREVIEW.json');
    $target=sps_install_pg_input($args[1]);
    if(array_diff(array_keys($target),['host','port','database','owner','runtime','choice'])||
        !is_string($target['database']??null)||!is_string($target['owner']??null)||
        !is_string($target['runtime']??null)||!is_array($target['choice']??null))
        throw new InvalidArgumentException('Invalid PostgreSQL installation target.');
    $composition=sps_install_composition($target['choice']);
    cms_core_distribution_block_preflight($composition['packages']);
    $plan=CmsPostgresqlSchemaPlan::create($composition['selection']['modules']);
    $roles=new CmsPostgresqlRoles($target['owner'],$target['runtime']);
    $password=fgets(STDIN,4099);
    if($password===false||strlen(rtrim($password,"\r\n"))>4096)
        throw new InvalidArgumentException('Supply the connection password on stdin; use an empty line for peer authentication.');
    $spec=['host'=>$target['host']??null,'port'=>$target['port']??5432,'database'=>$target['database'],
        'user'=>$mode==='verify'?$roles->runtime:$roles->owner,'password'=>rtrim($password,"\r\n")];
    $db=cms_database_adapter('postgresql')->connect($spec,$mode==='verify');
    unset($password,$spec['password']);
    $identity=['format'=>'skybridge.cms.fresh-postgresql/1','host'=>$spec['host'],'port'=>$spec['port'],
        'database'=>$spec['database'],'roles'=>$roles->identity(),'modules'=>array_keys($plan->modules),'schema'=>$plan->version,'plan_sha256'=>$plan->sha256];
    $approved=$mode==='preview'?null:sps_install_pg_input($args[2]);
    return cms_transaction($db,static function(PDO $db) use($mode,$identity,$plan,$roles,$approved): array {
        $oid=cms_query($db,'SELECT oid::bigint FROM pg_catalog.pg_database WHERE datname=current_database() AND datname=?',
            [$identity['database']])->fetchColumn();
        if($oid===false) throw new DomainException('PostgreSQL target differs.');
        $context=$identity+['database_oid'=>(string)$oid];
        if($approved!==null&&($approved['context']??null)!==$context)
            throw new DomainException('Reviewed PostgreSQL installation context differs.');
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
    },$mode==='prepare');
}
