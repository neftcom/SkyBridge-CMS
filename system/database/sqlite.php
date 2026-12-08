<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/adapter.php';

final class CmsSqliteAdapter implements CmsDatabaseAdapter {
    public function available(): bool {
        return class_exists('PDO')&&in_array('sqlite',PDO::getAvailableDrivers(),true);
    }
    public function connect(array $config,bool $readOnly=false): PDO {
        $path=$config['path']??null;$timeout=$config['busy_timeout']??5000;
        if(array_diff_key($config,['path'=>true,'busy_timeout'=>true])||
            !is_string($path)||($readOnly&&$path==='')||str_contains($path,"\0")||!is_int($timeout)||$timeout<0||$timeout>60000)
            throw new InvalidArgumentException('Invalid SQLite connection options.');
        // An empty SQLite filename creates a private transient database,
        // used by the shared search ranking service. Never open it readonly.
        $options=cms_database_pdo_options();
        if($readOnly) $options[PDO::SQLITE_ATTR_OPEN_FLAGS]=PDO::SQLITE_OPEN_READONLY;
        $db=new PDO('sqlite:'.$path,null,null,$options);
        $db->exec('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF; PRAGMA busy_timeout='.$timeout);
        if($readOnly) $db->exec('PRAGMA query_only=ON');
        if((int)$db->query('PRAGMA foreign_keys')->fetchColumn()!==1)
            throw new RuntimeException('SQLite foreign keys unavailable.');
        return CmsDatabaseConnections::remember($db,$this);
    }
    public function version(PDO $db): string {
        return (string)$db->query('SELECT sqlite_version()')->fetchColumn();
    }
    public function reserveWriter(PDO $db,string $kind): void {
        if(!$db->inTransaction()) throw new LogicException('Write transaction required.');
        $table=match(cms_database_writer_kind($kind)) {
            'records'=>'core_records','page'=>'core_pages',
            'placement'=>'core_page_blocks','material'=>'core_content_entries','scheduler'=>'core_scheduled_operations'
        };
        // SQLite obtains the database writer reservation even when no rows
        // match. Preserve this, including the first-use/missing-record case.
        if($db->exec("UPDATE $table SET revision=revision WHERE 0")===false)
            throw new RuntimeException('Cannot reserve SQLite writer.');
    }
    public function failureClass(Throwable $error): string {
        if(!$error instanceof PDOException||!is_int($error->errorInfo[1]??null)) return 'unknown';
        return match($error->errorInfo[1]&255) {
            5=>'busy',6=>'locked',8=>'read_only',9=>'cancelled',10=>'io',
            11,26=>'corrupt',13=>'capacity',19=>'constraint',default=>'unknown'
        };
    }
    public function containsSql(string $column): string {
        $column=cms_database_sql_column($column);
        return "instr($column,?)>0";
    }
    public function jsonTextSql(string $column,string|array $field,bool $guardInvalid=false): string {
        $column=cms_database_sql_column($column);$field=implode('.',cms_database_json_fields($field));
        $expr="(CASE WHEN json_type($column,'$.".$field."')='text' THEN json_extract($column,'$.".$field."') END)";
        return ($guardInvalid?"(CASE WHEN json_valid($column) THEN $expr END)":$expr).' COLLATE BINARY';
    }
    public function jsonObjectSql(string $column,string $field): string {
        $column=cms_database_sql_column($column);$field=cms_database_json_field($field);
        $path="'$.".$field."'";
        return "(CASE WHEN $column IS NULL THEN '{}' WHEN json_valid($column) THEN CASE WHEN json_type($column)='object' THEN CASE WHEN json_type($column,$path) IS NULL THEN '{}' WHEN json_type($column,$path)='object' THEN json_extract($column,$path) END END END)";
    }
    public function placementTypeSql(): string {
        return "(CASE WHEN json_valid(config_json) THEN json_extract(config_json,'$.type') END)";
    }
    public function hexKeySql(string $column,int $digits,string $suffix): string {
        [$column,$bytes]=cms_database_hex_key_parts($column,$digits,$suffix);
        $start=$digits+1;
        return "(octet_length($column)=$bytes AND substr($column,$start)='$suffix' AND substr($column,1,$digits) NOT GLOB '*[^0-9a-f]*')";
    }
    public function asciiOrderSql(string $column,?string $fallback=null): string {
        return cms_database_text_order_expression($column,$fallback).' COLLATE NOCASE';
    }
    public function epochSql(): string {return 'unixepoch()';}
    public function listOrderSql(string $column,int $count): string {
        $column=cms_database_sql_column($column);
        if($count<2) throw new InvalidArgumentException('Multiple list values required.');
        return "coalesce((SELECT CAST(key AS INTEGER) FROM json_each(?) WHERE value=$column),$count)";
    }
    // A reference is deliberately in memory, never a site or backup. Module
    // DDL may refer to core tables not present in the reference schema.
    public function reference(bool $foreignKeys=true): PDO {
        $db=$this->connect(['path'=>':memory:']);
        if(!$foreignKeys) {
            $db->exec('PRAGMA foreign_keys=OFF');
            if((int)$db->query('PRAGMA foreign_keys')->fetchColumn()!==0)
                throw new RuntimeException('Cannot initialize isolated module schema reference.');
        }
        return $db;
    }
}
function cms_sqlite_schema_version(PDO $db): int {
    return (int)$db->query('PRAGMA user_version')->fetchColumn();
}
function cms_sqlite_schema_rows(PDO $db,bool $coreOnly=false): iterable {
    return $db->query($coreOnly?
        "SELECT name,type,sql,tbl_name FROM main.sqlite_schema WHERE sql IS NOT NULL AND substr(name,1,5)='core_' ORDER BY name":
        "SELECT name,type,sql,tbl_name FROM main.sqlite_schema WHERE sql IS NOT NULL AND substr(name,1,7)<>'sqlite_' ORDER BY name");
}
// Keep the established SQLite receipt format. Both core and module readers
// consume this single physical-object inventory instead of hashing twice.
function cms_sqlite_object_hashes(PDO $db,bool $coreOnly=false,bool $moduleBoundary=false): array {
    $out=[];
    foreach(cms_sqlite_schema_rows($db,$coreOnly) as $row) {
        if($moduleBoundary&&$row['type']==='trigger') {
            $scope=static function(string $name): string {
                if(!str_starts_with(strtolower($name),'mod_')) return '';
                if(!preg_match('/^(mod_[a-z][a-z0-9]*(?:_[a-z0-9]+)*__)[a-z0-9_]+$/D',$name,$m))
                    throw new DomainException('Invalid native module trigger namespace.');
                return $m[1];
            };
            if($scope($row['name'])!==$scope($row['tbl_name']))
                throw new DomainException('Native module trigger crosses ownership boundary.');
        }
        $out[$row['name']]=['type'=>$row['type'],'sha256'=>hash('sha256',$row['sql'])];
    }
    return $out;
}
function cms_sqlite_integrity_checks(PDO $db,bool $full=false): array {
    $q=$db->query($full?'PRAGMA integrity_check':'PRAGMA quick_check');
    $integrity=$q->fetchColumn()==='ok'&&$q->fetchColumn()===false;$q->closeCursor();
    $q=$db->query('PRAGMA foreign_key_check');$foreign=$q->fetch()===false;$q->closeCursor();
    return ['integrity'=>$integrity,'foreign_keys'=>$foreign];
}
