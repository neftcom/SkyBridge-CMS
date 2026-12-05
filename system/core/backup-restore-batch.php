<?php
require_once __DIR__.'/backup-selection.php';

// Bound staging memory by row count AND serialized bytes. A single legal
// large record is still processed; this is not an archive size restriction.
function cms_backup_restore_batches($stream): Generator {
    $batch=[];$group=null;$bytes=0;
    while (($line=fgets($stream))!==false) {
        $r=json_decode($line,true,32,JSON_THROW_ON_ERROR);
        $current=match($r['kind']) {
            'row'=>'row:'.$r['table'],
            'external'=>'external:'.$r['target'],
            default=>null
        };
        if ($current===null) {
            if ($batch) yield $batch;
            $batch=[];$group=null;$bytes=0;
            yield [$r];continue;
        }
        $size=strlen($line);
        if ($batch&&($group!==$current||count($batch)>=64||$bytes+$size>2097152)) {
            yield $batch;$batch=[];$bytes=0;
        }
        $group=$current;$batch[]=$r;$bytes+=$size;
    }
    if (!feof($stream)) throw new RuntimeException('Selection read failed.');
    if ($batch) yield $batch;
}
function cms_backup_restore_lookup(PDO $db,string $table,array $info): PDOStatement {
    $cols=array_map('cms_backup_sql_name',$info['columns']);
    $where=implode(' AND ',array_map(static fn($v)=>cms_backup_sql_name($v).' IS ?',$info['primary']));
    return $db->prepare('SELECT '.implode(',',$cols).','.implode(',',array_map(static fn($v)=>'typeof('.$v.')',$cols)).
        ' FROM '.cms_backup_sql_name($table).' WHERE '.$where);
}
// Indexed primary-key lookups in bounded VALUES relations. Keep exact
// storage types (not JSON coercion) for binary, integer and REAL values.
function cms_backup_restore_states(PDO $db,string $table,array $info,array $rows): array {
    if (!array_is_list($rows)) throw new LogicException('Restore rows must be a list.');
    $states=[];$width=count($info['primary']);
    if ($width<1||$width>800) throw new LogicException('Invalid restore primary key.');
    $cols=array_map(static fn($c)=>'t.'.cms_backup_sql_name($c),$info['columns']);
    $keys=[];$join=[];
    foreach($info['primary'] as $i=>$key) {
        $keys[]='k'.$i;$join[]='t.'.cms_backup_sql_name($key).' IS w.k'.$i;
    }
    $marker='t.'.cms_backup_sql_name($info['primary'][0]).' IS NOT NULL';
    foreach(array_chunk($rows,intdiv(800,$width),true) as $chunk) {
        $values=[];$args=[];
        foreach($chunk as $slot=>$row) {
            cms_backup_restore_validate_row($table,$info,$row);
            $values[]='('.$slot.','.implode(',',array_fill(0,$width,'?')).')';
            foreach($info['primary'] as $key) $args[]=$row[$key];
        }
        $q=$db->prepare('WITH wanted(slot,'.implode(',',$keys).') AS (VALUES '.implode(',',$values).')
            SELECT w.slot,'.$marker.','.implode(',',$cols).','.implode(',',array_map(static fn($v)=>'typeof('.$v.')',$cols)).
            ' FROM wanted w LEFT JOIN '.cms_backup_sql_name($table).' t ON '.implode(' AND ',$join));
        foreach($args as $i=>$value) cms_backup_restore_bind($q,$i+1,$value);
        $q->execute();
        while (($actual=$q->fetch(PDO::FETCH_NUM))!==false) {
            $slot=(int)$actual[0];
            if (isset($states[$slot])) throw new RuntimeException('Restore primary key is not unique.');
            $states[$slot]=cms_backup_restore_compare($db,$table,$info,$rows[$slot],$actual[1]?array_slice($actual,2):false);
        }
        $q->closeCursor();
    }
    if (count($states)!==count($rows)) throw new RuntimeException('Incomplete restore lookup.');
    ksort($states,SORT_NUMERIC);return $states;
}
function cms_backup_restore_write_values(PDO $db,string $prefix,array $rows): void {
    if (!$db->inTransaction()) throw new LogicException('Restore transaction required.');
    if (!$rows) return;
    $width=count($rows[0]);
    if ($width<1||$width>800) throw new LogicException('Invalid restore row width.');
    $tuple='('.implode(',',array_fill(0,$width,'?')).')';
    foreach(array_chunk($rows,intdiv(800,$width)) as $batch) {
        $q=$db->prepare($prefix.' '.implode(',',array_fill(0,count($batch),$tuple)));
        $i=1;
        foreach($batch as $row) {
            if (count($row)!==$width) throw new LogicException('Invalid restore row.');
            foreach($row as $value) cms_backup_restore_bind($q,$i++,$value);
        }
        $q->execute();$q->closeCursor();
    }
}
function cms_backup_restore_chunks(PDO $db,string $table,array $info,array $rows): int {
    if ($table!=='core_file_payload_chunks') throw new LogicException('Not a payload chunk table.');
    $new=[];
    foreach(cms_backup_restore_states($db,$table,$info,$rows) as $slot=>$state) {
        if ($state==='absent') $new[]=$rows[$slot];
        elseif ($state!=='identical') throw new DomainException('Restore payload chunk conflict.');
    }
    $cols=array_map('cms_backup_sql_name',$info['columns']);
    cms_backup_restore_write_values($db,'INSERT INTO '.cms_backup_sql_name($table).'('.implode(',',$cols).') VALUES',$new);
    foreach(cms_backup_restore_states($db,$table,$info,$new) as $state)
        if ($state!=='identical') throw new RuntimeException('Restored payload chunk differs.');
    return count($new);
}

// Reconstruct the ACL dependency set from the actual installed foreign keys
// and actual inserted/identical selected rows, including GENERATED columns.
// No archive-supplied FK descriptors or omitted proof can authorize a row.
final class CmsBackupRestoreAclException extends DomainException {}
final class CmsBackupRestoreAcl {
    private array $tables=[],$queries=[],$keys=[];
    public function __construct(private PDO $db,array $infos,array $manifest) {
        if (!$db->inTransaction()) throw new LogicException('Restore transaction required.');
        $db->exec('CREATE TEMP TABLE restore_acl_expected(source TEXT,target TEXT,key_json TEXT,identity TEXT,PRIMARY KEY(source,target,key_json,identity)) WITHOUT ROWID;
            CREATE TEMP TABLE restore_acl_supplied(source TEXT,target TEXT,key_json TEXT,identity TEXT,PRIMARY KEY(source,target,key_json,identity)) WITHOUT ROWID');
        foreach($infos as $table=>$info) {
            $fks=array_values(array_filter($db->query('PRAGMA foreign_key_list('.cms_backup_sql_name($table).')')->fetchAll(),
                static fn($fk)=>cms_backup_identity_table($fk['table'])));
            if (!$fks&&!cms_backup_identity_table($table)) continue;
            $temp='restore_acl_keys_'.count($this->keys);
            $cols=array_map('cms_backup_sql_name',$info['primary']);
            $name=cms_backup_sql_name($temp);
            $db->exec('CREATE TEMP TABLE '.$name.' AS SELECT '.implode(',',$cols).' FROM '.cms_backup_sql_name($table).' WHERE 0');
            $db->exec('CREATE UNIQUE INDEX temp.'.cms_backup_sql_name($temp.'_pk').' ON '.$name.'('.implode(',',$cols).')');
            // Let the PK index drive the selected relation rather than a
            // correlated probe over every destination row.
            $where='('.implode(',',array_map(static fn($c)=>'t.'.$c,$cols)).') IN (SELECT '.implode(',',$cols).' FROM temp.'.$name.')';
            $this->keys[$table]=$name;
            $this->queries[$table]=[$where,[]];
            $this->tables[$table]=['count'=>$manifest['tables'][$table]['count'],'foreign_keys'=>$fks];
        }
    }
    public function rows(string $table,array $info,array $rows): void {
        if (!isset($this->keys[$table])) return;
        $keys=[];foreach($rows as $row) {
            $key=[];foreach($info['primary'] as $col) $key[]=$row[$col];
            $keys[]=$key;
        }
        cms_backup_restore_write_values($this->db,'INSERT INTO temp.'.$this->keys[$table].' VALUES',$keys);
    }
    private function put(string $relation,array $records): void {
        $rows=[];foreach($records as $r) {
            if (!cms_backup_identity_table($r['target'])) continue;
            $key=$r['key'];ksort($key,SORT_STRING);
            $rows[]=[$r['source'],$r['target'],json_encode($key,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION),$r['identity']];
        }
        cms_backup_restore_write_values($this->db,'INSERT OR IGNORE INTO '.$relation.' VALUES',$rows);
    }
    public function proofs(array $records): void {
        $this->put('temp.restore_acl_supplied',$records);
    }
    public function verify(): void {
        // Use the very same dependency enumeration as the source export.
        $stream=fopen('php://temp/maxmemory:1048576','w+b');
        if (!$stream) throw new RuntimeException('Cannot stage ACL verification.');
        try {
            cms_backup_external_keys($this->db,$stream,$this->queries,$this->tables);
            if (!rewind($stream)) throw new RuntimeException('ACL verification stream unavailable.');
            foreach(cms_backup_restore_batches($stream) as $records) $this->put('temp.restore_acl_expected',$records);
        } finally {fclose($stream);}
        foreach([['restore_acl_expected','restore_acl_supplied'],['restore_acl_supplied','restore_acl_expected']] as [$a,$b])
            if ($this->db->query('SELECT 1 FROM (SELECT * FROM temp.'.$a.' EXCEPT SELECT * FROM temp.'.$b.') LIMIT 1')->fetchColumn()!==false)
                throw new CmsBackupRestoreAclException('Restore ACL identity dependencies differ.');
        foreach($this->keys as $name) $this->db->exec('DROP TABLE temp.'.$name);
        $this->db->exec('DROP TABLE temp.restore_acl_expected; DROP TABLE temp.restore_acl_supplied');
    }
}
