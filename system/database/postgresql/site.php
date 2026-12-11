<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/runtime-candidate.php';

// Request-local connections to an explicitly selected, already initialized site.
// The deployment supplies the schema receipt. libpq obtains the runtime secret.
final class CmsPostgresqlSiteDatabase {
    private static array $connections=[];
    private static ?WeakMap $verified=null;

    public static function readReceipt(?string $path): array {
        $root=realpath(defined('DR')?DR:dirname(__DIR__,3));
        $docRoot=($_SERVER['DOCUMENT_ROOT']??'')!==''?realpath($_SERVER['DOCUMENT_ROOT']):false;
        if($path===null||$path===''||realpath($path)!==$path||!is_file($path)||$root===false||
            str_starts_with($path,$root.'/')||($docRoot!==false&&str_starts_with($path,rtrim($docRoot,'/').'/'))||
            ($mode=fileperms($path))===false||($mode&0022)!==0)
            throw new DomainException('Private PostgreSQL site receipt unavailable.');
        $bytes=file_get_contents($path,false,null,0,262145);
        if(!is_string($bytes)||strlen($bytes)>262144) throw new DomainException('Invalid site receipt size.');
        $receipt=json_decode($bytes,true,64,JSON_THROW_ON_ERROR);
        $ctx=$receipt['context']??[];
        if(!is_array($receipt)||!is_array($ctx)||($ctx['format']??null)!=='skybridge.cms.fresh-postgresql/1'||($ctx['schema']??null)!==CMS_DB_SCHEMA||
            !is_array($ctx['modules']??null)||!is_array($receipt['reference']??null)||
            !is_string($ctx['roles']['runtime']??null)||!is_string($ctx['roles']['owner']??null)||
            !is_string($ctx['database_oid']??null))
            throw new DomainException('Invalid PostgreSQL site receipt.');
        return $receipt;
    }

    public static function connection(bool $readOnly=false): PDO {
        $key=(int)$readOnly;
        if(isset(self::$connections[$key])) return self::$connections[$key];
        $receipt=self::readReceipt(cms_database_site_receipt());$ctx=$receipt['context'];
        $roles=new CmsPostgresqlRoles($ctx['roles']['owner'],$ctx['roles']['runtime']);
        $plan=CmsPostgresqlSchemaPlan::create($ctx['modules']);
        if(($ctx['plan_sha256']??null)!==$plan->sha256||array_keys($plan->modules)!==$ctx['modules'])
            throw new DomainException('Deployment differs from the PostgreSQL site receipt.');
        $db=cms_database_adapter('postgresql')->connect(['host'=>$ctx['host']??null,'port'=>$ctx['port']??null,
            'database'=>$ctx['database']??null,'user'=>$roles->runtime],$readOnly);
        $state=cms_transaction($db,static function(PDO $db) use($plan,$roles,$receipt,$ctx): array {
            $db->exec('SET TRANSACTION READ ONLY');
            // A session setting inside this transaction becomes effective for subsequent
            // application transactions only after all of the admission checks commit.
            $db->exec('SET search_path TO pg_catalog,cms_site,pg_temp');
            $oid=cms_query($db,'SELECT oid FROM pg_database WHERE datname=current_database() AND datname=?',[$ctx['database']])->fetchColumn();
            if($oid===false||(string)$oid!==$ctx['database_oid']) throw new DomainException('PostgreSQL site identity differs.');
            $roles->verifyInside($db);
            $snapshot=$plan->verifyInside($db,$receipt['reference']);
            $rows=CmsDatabaseBaselineReceipts::verifyRows($db,'postgresql',CmsDatabaseBaselineReceipts::derive($db,$plan,'postgresql',$snapshot));
            if($db->query('SELECT 1 FROM core_site_owner')->fetchColumn()===false||
                $db->query('SELECT 1 FROM core_pages LIMIT 1')->fetchColumn()===false)
                throw new DomainException('Complete the PostgreSQL site setup first.');
            $objects=[];
            foreach($rows['objects'] as $name=>$o) $objects[$name]=['type'=>$o['object_type'],'sha256'=>$o['sha256']];
            return ['state'=>$rows,'objects'=>$objects,'schema'=>$plan->version,'role'=>$roles->runtime,
                'path'=>$db->query('SHOW search_path')->fetchColumn()];
        });
        self::$verified??=new WeakMap();
        self::$verified[$db]=$state;
        return self::$connections[$key]=$db;
    }

    public static function scope(PDO $db): ?array {
        if(!isset(self::$verified[$db])) return null;
        $state=self::$verified[$db];
        $session=$db->query("SELECT current_user AS role,session_user AS login,pg_catalog.current_setting('search_path') AS path,
            pg_catalog.current_setting('transaction_isolation') AS isolation,pg_catalog.current_setting('transaction_read_only') AS readonly,
            pg_catalog.current_setting('skybridge.web_tx',true) AS tx")->fetch();
        if($session['role']!==$state['role']||$session['login']!==$state['role']||
            $session['path']!==$state['path']||$session['isolation']!=='serializable')
            throw new DomainException('PostgreSQL application session changed.');
        $nonce=$session['tx']??'';
        if($db->inTransaction()&&$nonce==='') {
            $nonce=bin2hex(random_bytes(24));
            cms_query($db,"SELECT pg_catalog.set_config('skybridge.web_tx',?,true)",[$nonce])->closeCursor();
        }
        return $state+['readonly'=>$session['readonly'],'nonce'=>$nonce];
    }
}
