<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/adapter.php';

// Connection/session and guarded-write candidate. No installable site schema,
// migration, automatic SQL translation or backup contract is implemented here.
final class CmsPostgresqlAdapter implements CmsDatabaseAdapter {
    public const MIN_SERVER_VERSION=160000;
    public function available(): bool {
        return class_exists('PDO')&&in_array('pgsql',PDO::getAvailableDrivers(),true);
    }
    public static function connectionSpec(array $config): array {
        if(array_diff_key($config,['host'=>true,'port'=>true,'database'=>true,'user'=>true,'password'=>true]))
            throw new InvalidArgumentException('Unknown PostgreSQL connection option.');
        $host=$config['host']??null;$port=$config['port']??5432;
        $database=$config['database']??null;$user=$config['user']??null;$password=$config['password']??'';
        $name=static fn($v)=>is_string($v)&&preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,62}$/D',$v)===1;
        if(!is_string($host)||$host===''||strlen($host)>253||!is_int($port)||$port<1||$port>65535||
            !$name($database)||!$name($user)||!is_string($password)||strlen($password)>4096||str_contains($password,"\0"))
            throw new InvalidArgumentException('Invalid PostgreSQL connection options.');
        $socket=str_starts_with($host,'/');
        if($socket) {
            // Explicit trusted local socket directory, not arbitrary libpq
            // options. The deployment controls filesystem/socket access.
            if(!preg_match('~^/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+$~D',$host))
                throw new InvalidArgumentException('Invalid PostgreSQL socket directory.');
        } elseif(!filter_var($host,FILTER_VALIDATE_IP)&&
            !preg_match('/^(?=.{1,253}$)(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)*[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?$/D',$host))
            throw new InvalidArgumentException('Invalid PostgreSQL host.');
        // Password and role are supplied separately to PDO, not embedded
        // in a connection string or exposed in a site manifest.
        $dsn='pgsql:host='.$host.';port='.$port.';dbname='.$database.
            ';connect_timeout=5;sslmode='.($socket?'disable':'verify-full');
        return ['dsn'=>$dsn,'user'=>$user,'password'=>$password];
    }
    public function connect(array $config,bool $readOnly=false): PDO {
        $spec=self::connectionSpec($config);
        if(!$this->available()) throw new RuntimeException('PDO_PGSQL is unavailable.');
        try {
            $db=new PDO($spec['dsn'],$spec['user'],$spec['password'],cms_database_pdo_options()+[
                PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false
            ]);
            $server=(int)$db->query('SHOW server_version_num')->fetchColumn();
            if($server<self::MIN_SERVER_VERSION||$db->query('SHOW server_encoding')->fetchColumn()!=='UTF8')
                throw new RuntimeException('PostgreSQL candidate requires version 16 or newer and UTF8.');
            $role=$db->query("SELECT CASE WHEN rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls THEN 1 ELSE 0 END
                FROM pg_catalog.pg_roles WHERE rolname=current_user")->fetchColumn();
            if($role===false||(int)$role!==0) throw new RuntimeException('PostgreSQL candidate requires a restricted role.');
            $db->exec("SET client_encoding TO 'UTF8'; SET TIME ZONE 'UTC'; SET search_path TO pg_catalog, pg_temp;
                SET lock_timeout TO '5000ms'; SET statement_timeout TO '30000ms';
                SET idle_in_transaction_session_timeout TO '60000ms';
                SET SESSION CHARACTERISTICS AS TRANSACTION ISOLATION LEVEL SERIALIZABLE, ".($readOnly?'READ ONLY':'READ WRITE'));
            return CmsDatabaseConnections::remember($db,$this);
        } catch(PDOException) {
            // Do not surface driver error text, DSN, role or credentials.
            throw new RuntimeException('PostgreSQL connection or session initialization failed.');
        }
    }
    public function version(PDO $db): string {
        return (string)$db->query('SHOW server_version')->fetchColumn();
    }
    public function reserveWriter(PDO $db,string $kind): void {
        cms_database_writer_kind($kind);
        // All legacy writer kinds share one guard until their conflict sets
        // have been mapped. Separate kind-specific guards would be unsafe.
        $this->reserveScope($db,'legacy');
    }
    // Qualification candidate for explicitly provisioned conflict scopes.
    // A real UPDATE creates a new row version, so an older serializable
    // snapshot cannot silently proceed after another writer changes this
    // guard. A no-op predicate/advisory lock alone would not ensure that.
    // No implicit row creation, arbitrary identifiers or fallback.
    public function reserveScope(PDO $db,string $scope): void {
        if(!$db->inTransaction()) throw new LogicException('Write transaction required.');
        if(!preg_match('/^[a-z][a-z0-9-]{0,62}$/D',$scope)) throw new InvalidArgumentException('Invalid write scope.');
        if($db->query('SHOW transaction_isolation')->fetchColumn()!=='serializable')
            throw new LogicException('Serializable writer transaction required.');
        $q=$db->prepare('UPDATE cms_site.core_write_scopes SET generation=generation+1 WHERE scope_key=?');
        if($q===false||!$q->execute([$scope])||$q->rowCount()!==1)
            throw new RuntimeException('Write scope unavailable.');
        $q->closeCursor();
    }
    public function containsSql(string $column): string {
        $column=cms_database_sql_column($column);
        return "strpos($column COLLATE \"C\",CAST(? AS TEXT))>0";
    }
    public function jsonTextSql(string $column,string|array $field,bool $guardInvalid=false): string {
        $column=cms_database_sql_column($column);$fields=implode(',',array_map(static fn(string $key)=>"'$key'",cms_database_json_fields($field)));
        // The same first-member path expression serves queries, indexes and
        // physical constraints; canonical JSON bytes remain TEXT. Invalid JSON
        // already resolves to NULL, including when a guarded read is requested.
        return "cms_site.core_json_text($column,$fields) COLLATE \"C\"";
    }
    public function jsonObjectSql(string $column,string $field): string {
        $column=cms_database_sql_column($column);$field=cms_database_json_field($field);
        $path="cms_site.core_json_path($column,'$field')";
        return "(CASE WHEN $column IS NULL THEN '{}' WHEN $column IS JSON OBJECT THEN CASE WHEN $path IS NULL THEN '{}' WHEN json_typeof($path)='object' THEN CAST($path AS TEXT) END END)";
    }
    public function placementTypeSql(): string {
        return $this->jsonTextSql('config_json','type',true);
    }
    public function hexKeySql(string $column,int $digits,string $suffix): string {
        [$column,$bytes]=cms_database_hex_key_parts($column,$digits,$suffix);
        $start=$digits+1;
        return "(octet_length($column)=$bytes AND substr($column,$start)='$suffix' AND substr($column,1,$digits) COLLATE \"C\" !~ '[^0-9a-f]')";
    }
    public function asciiOrderSql(string $column,?string $fallback=null): string {
        $column=cms_database_text_order_expression($column,$fallback);
        return "translate($column,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz') COLLATE \"C\"";
    }
    public function epochSql(): string {return 'CAST(floor(extract(epoch from statement_timestamp())) AS BIGINT)';}
    public function listOrderSql(string $column,int $count): string {
        $column=cms_database_sql_column($column);
        if($count<2) throw new InvalidArgumentException('Multiple list values required.');
        return "coalesce((SELECT p.ordinal-1 FROM pg_catalog.json_array_elements_text(CAST(? AS JSON))
            WITH ORDINALITY AS p(value,ordinal) WHERE p.value COLLATE \"C\"=$column),$count)";
    }
    public function failureClass(Throwable $error): string {
        if(!$error instanceof PDOException) return 'unknown';
        $state=$error->errorInfo[0]??(string)$error->getCode();
        if(!is_string($state)) return 'unknown';
        return match(true) {
            $state==='40001'=>'serialization',
            $state==='40P01'=>'deadlock',
            $state==='55P03'=>'locked',
            $state==='57014'=>'cancelled',
            $state==='25006'=>'read_only',
            str_starts_with($state,'23')=>'constraint',
            str_starts_with($state,'08')=>'connection',
            str_starts_with($state,'53')=>'capacity',
            in_array($state,['XX001','XX002'],true)=>'corrupt',
            default=>'unknown'
        };
    }
}
