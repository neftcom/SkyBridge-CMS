<?php
// The deployment offers a specific reviewed PostgreSQL target. Secrets enter
// only the setup POST and a private stdin pipe to the fixed installer program.
require_once __DIR__.'/core/db.php';

function sps_install_pg_offer(): ?string {
    $path=getenv('SKYBRIDGE_PG_INSTALL_RECEIPT',true);
    return $path===false||$path===''?null:$path;
}
function sps_install_php_cli(): string {
    return getenv('SKYBRIDGE_INSTALL_PHP_CLI',true)?:PHP_BINDIR.'/php';
}
function sps_install_database_options(): array {
    $options=[];
    if(cms_sqlite_supported(cms_sqlite_version())&&!file_exists(cms_database_binding_path().'.pending'))
        $options['sqlite']='SQLite';
    if(sps_install_pg_offer()!==null&&cms_database_adapter('postgresql')->available()&&function_exists('proc_open')&&
        is_file(sps_install_php_cli())&&is_executable(sps_install_php_cli())&&!file_exists(cms_db_path())) $options['postgresql']='PostgreSQL';
    return $options;
}
function sps_install_pg_requirement(): array {
    return ['name'=>'PostgreSQL','driver'=>'pdo_pgsql','version'=>'PDO_PGSQL','target'=>'16','ready'=>true];
}
function sps_install_pg_submit(array $choice,array $site,array $sections,string $password,string $databasePassword): void {
    if(!array_key_exists('postgresql',sps_install_database_options())) throw new DomainException('PostgreSQL unavailable.');
    require_once __DIR__.'/database/postgresql/site.php';
    // Check here as well as in the child, where DOCUMENT_ROOT may be absent.
    CmsPostgresqlSiteDatabase::readReceipt(sps_install_pg_offer());
    $json=json_encode(compact('choice','site','sections','password','databasePassword'),JSON_THROW_ON_ERROR);
    if(strlen($json)>1048576) throw new InvalidArgumentException('Installation request too large.');
    $process=proc_open([sps_install_php_cli(),__DIR__.'/cli/install-postgresql-web.php'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['file','php://stderr','a']],$pipes);
    if(!is_resource($process)) throw new RuntimeException('PostgreSQL installer unavailable.');
    try {
        $written=fwrite($pipes[0],$json);
        fclose($pipes[0]);
        $result=stream_get_contents($pipes[1],64);
        fclose($pipes[1]);
    } finally { $status=proc_close($process); }
    if($written!==strlen($json)||$status!==0||$result!=='OK') throw new DomainException('PostgreSQL setup incomplete.');
}
