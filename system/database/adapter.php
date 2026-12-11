<?php
// SPDX-License-Identifier: MIT
// Internal connection boundary. Selecting a known adapter for isolated
// qualification does not make it an installable site backend.
interface CmsDatabaseAdapter {
    public function available(): bool;
    public function connect(array $config,bool $readOnly=false): PDO;
    public function version(PDO $db): string;
    public function reserveWriter(PDO $db,string $kind): void;
    public function failureClass(Throwable $error): string;
    public function containsSql(string $column): string;
    public function jsonTextSql(string $column,string|array $field,bool $guardInvalid=false): string;
    // Missing member/SQL NULL -> empty object; malformed or non-object -> SQL NULL.
    public function jsonObjectSql(string $column,string $field): string;
    public function hexKeySql(string $column,int $digits,string $suffix): string;
    public function placementTypeSql(): string;
    public function asciiOrderSql(string $column,?string $fallback=null): string;
    public function listOrderSql(string $column,int $count): string;
    public function epochSql(): string;
}
function cms_database_pdo_options(): array {
    return [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_STRINGIFY_FETCHES=>false
    ];
}
function cms_database_backends(): array {
    return [
        'sqlite'=>['driver'=>'sqlite','installable'=>true],
        'postgresql'=>['driver'=>'pgsql','installable'=>false]
    ];
}
function cms_database_install_engine($engine): string {
    if(!is_string($engine)||!isset(cms_database_backends()[$engine]))
        throw new InvalidArgumentException('Unknown database engine.');
    if(!cms_database_backends()[$engine]['installable'])
        throw new DomainException('Database engine is not qualified for site installation.');
    return $engine;
}
function cms_database_adapter(string $engine): CmsDatabaseAdapter {
    static $adapters=[];
    if(isset($adapters[$engine])) return $adapters[$engine];
    if($engine==='sqlite') {
        require_once __DIR__.'/sqlite.php';
        return $adapters[$engine]=new CmsSqliteAdapter();
    }
    if($engine==='postgresql') {
        require_once __DIR__.'/postgresql.php';
        return $adapters[$engine]=new CmsPostgresqlAdapter();
    }
    throw new InvalidArgumentException('Unknown database engine.');
}

// A server-process setting selects an installed site; HTTP input is never consulted.
function cms_database_site_receipt(): ?string {
    $path=getenv('SKYBRIDGE_PG_SITE_RECEIPT',true);
    if($path!==false) return $path;
    static $selected=null;
    if($selected!==null) return $selected;
    $marker=cms_database_binding_path();
    if(!file_exists($marker)&&!is_link($marker)) return null;
    if(realpath($marker)!==$marker||!is_file($marker)||filesize($marker)>8192||(fileperms($marker)&0077)!==0)
        throw new RuntimeException('Invalid site database binding.');
    $binding=json_decode(file_get_contents($marker),true,4,JSON_THROW_ON_ERROR);
    $receipt=$binding['receipt']??null;
    if(!is_string($receipt)||$receipt==='') throw new RuntimeException('Missing site database binding.');
    return $selected=$receipt;
}
function cms_database_binding_path(): string {
    return (defined('DR')?DR:dirname(__DIR__,2)).'/data/private/core/postgresql-site.json';
}
function cms_database_site_adapter(): CmsDatabaseAdapter {
    return cms_database_adapter(cms_database_site_receipt()===null?'sqlite':'postgresql');
}
function cms_database_writer_kind(string $kind): string {
    return match($kind) {
        'records','page','placement','material','scheduler'=>$kind,
        default=>throw new InvalidArgumentException('Unknown database write resource.')
    };
}
// Logical kinds preserve the SQLite relation used by partial-schema fixtures.
// They are NOT independent locks: existing callers expect one broad barrier.
function cms_database_reserve_writer(PDO $db,string $kind='records'): void {
    CmsDatabaseConnections::adapter($db)->reserveWriter($db,cms_database_writer_kind($kind));
}
// Classification is for reporting/explicit recovery decisions, never replay.
// In particular an unknown commit outcome is not a serialization failure.
function cms_database_failure_class(Throwable $error,?PDO $db=null): string {
    return CmsDatabaseConnections::adapter($db)->failureClass($error);
}

// VALUES without a contextual type can resolve to text on PostgreSQL.
// Supply the same explicit type in every tuple; both backends accept these
// casts. This is a fixed SQL fragment builder, not a string-SQL translator.
// Callers still validate domain values before binding (CAST is not validation).
function cms_database_values(int $count,array $types): string {
    if($count<1||!array_is_list($types)||!$types||count($types)>800||$count>intdiv(800,count($types)))
        throw new InvalidArgumentException('Invalid typed SQL values shape.');
    $parts=[];
    foreach($types as $type) $parts[]=match($type) {
        'int'=>'CAST(? AS BIGINT)',
        'string'=>'CAST(? AS TEXT)',
        default=>throw new InvalidArgumentException('Unknown SQL value type.')
    };
    return implode(',',array_fill(0,$count,'('.implode(',',$parts).')'));
}

// Remember the adapter that opened each connection. This is connection-local
// dialect selection, not a second connection or a site-installability switch.
// The current SQLite-only unregistered connections are the protected folder
// inspector and test fixtures, including non-native PDO bridge subclasses.
final class CmsDatabaseConnections {
    private static ?WeakMap $known=null;
    public static function remember(PDO $db,CmsDatabaseAdapter $adapter): PDO {
        self::$known??=new WeakMap();
        if(isset(self::$known[$db])&&self::$known[$db]!==$adapter)
            throw new LogicException('Database connection adapter changed.');
        self::$known[$db]=$adapter;
        return $db;
    }
    public static function adapter(?PDO $db=null): CmsDatabaseAdapter {
        if($db===null) return cms_database_site_adapter();
        if(isset(self::$known[$db])) return self::$known[$db];
        // Unregistered non-SQLite native connections must not silently use
        // the currently qualified SQLite dialect.
        try {$driver=$db->getAttribute(PDO::ATTR_DRIVER_NAME);}
        catch(Error $e) {
            if(get_class($db)===PDO::class) throw $e;
            return cms_database_site_adapter(); // test-only PDO transport
        }
        if($driver!=='sqlite') throw new LogicException('Unregistered database connection.');
        return cms_database_adapter('sqlite');
    }
}
// Fragments are built only from fixed trusted SQL column/field names. They
// are not a parser for arbitrary user SQL; search text is always bound.
function cms_database_sql_column(string $column): string {
    if(!preg_match('/^[a-z_][a-z0-9_]*(?:\.[a-z_][a-z0-9_]*)?$/D',$column))
        throw new InvalidArgumentException('Invalid SQL column.');
    return $column;
}
function cms_database_json_field(string $field): string {
    if(!preg_match('/^[a-z_][a-z0-9_]*$/D',$field))
        throw new InvalidArgumentException('Invalid JSON field.');
    return $field;
}
// A nested path is a nonempty list of trusted object member names, never a
// JSON path expression or SQL provided by a client.
function cms_database_json_fields(string|array $field): array {
    $fields=is_string($field)?[$field]:$field;
    if(!array_is_list($fields)||!$fields||count($fields)>8)
        throw new InvalidArgumentException('Invalid JSON field path.');
    foreach($fields as $key) if(!is_string($key)) throw new InvalidArgumentException('Invalid JSON field.');
    return array_map('cms_database_json_field',$fields);
}
function cms_database_hex_key_parts(string $column,int $digits,string $suffix): array {
    if($digits<1||$digits>128||!preg_match('/^(?:\.[a-z][a-z0-9]{0,15})?$/D',$suffix))
        throw new InvalidArgumentException('Invalid hexadecimal key shape.');
    return [cms_database_sql_column($column),$digits+strlen($suffix)];
}
function cms_database_hex_key_sql(?PDO $db,string $column,int $digits,string $suffix=''): string {
    return CmsDatabaseConnections::adapter($db)->hexKeySql($column,$digits,$suffix);
}
function cms_database_contains_sql(?PDO $db,string $column): string {
    return CmsDatabaseConnections::adapter($db)->containsSql(cms_database_sql_column($column));
}
function cms_database_json_text_sql(?PDO $db,string $column,string|array $field,bool $guardInvalid=false): string {
    return CmsDatabaseConnections::adapter($db)->jsonTextSql(cms_database_sql_column($column),cms_database_json_fields($field),$guardInvalid);
}
function cms_database_json_object_sql(?PDO $db,string $column,string $field): string {
    return CmsDatabaseConnections::adapter($db)->jsonObjectSql(cms_database_sql_column($column),cms_database_json_field($field));
}
// Indexed placement type lookup: preserve the native expression index on
// both engines. The only accepted column is the fixed core placement column.
function cms_database_placement_type_sql(PDO $db): string {
    return CmsDatabaseConnections::adapter($db)->placementTypeSql();
}
// Stable ASCII-insensitive order matching SQLite NOCASE, for non-null text.
// The caller retains the final unique identity tie-breaker.
function cms_database_ascii_order_sql(?PDO $db,string $column,?string $fallback=null): string {
    return CmsDatabaseConnections::adapter($db)->asciiOrderSql(cms_database_sql_column($column),
        $fallback===null?null:cms_database_sql_column($fallback));
}
// The only compound text ordering expression supported by the adapters:
// a nonempty translated value, falling back to the original column.
function cms_database_text_order_expression(string $column,?string $fallback=null): string {
    $column=cms_database_sql_column($column);
    if($fallback===null) return $column;
    $fallback=cms_database_sql_column($fallback);
    return "coalesce(nullif($column,''),$fallback)";
}
// Rank a validated, unique, ordered text list supplied as one JSON bind.
// Neither the values nor a user-defined expression become SQL source.
function cms_database_list_order_sql(?PDO $db,string $column,int $count): string {
    if($count<2) throw new InvalidArgumentException('Multiple list values required.');
    return CmsDatabaseConnections::adapter($db)->listOrderSql(cms_database_sql_column($column),$count);
}

// Unix seconds at statement time, not the PostgreSQL transaction start.
function cms_database_epoch_sql(?PDO $db=null): string {
    return CmsDatabaseConnections::adapter($db)->epochSql();
}
