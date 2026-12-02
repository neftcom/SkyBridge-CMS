#!/usr/bin/env python3
"""Compare complete production filter projections and SQL counts on native PDO."""
from pathlib import Path
import subprocess
from native_runtime import require_native_sqlite

root = Path(__file__).resolve().parents[1]
version = require_native_sqlite(root)
program = r'''
require $argv[1].'/content.php';
class FilterCountPDO extends PDO {
    public int $reads=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        ++$this->reads;return parent::prepare($query,$options);
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {
        ++$this->reads;return parent::query($query,$fetchMode,...$args);
    }
}
function check_filter(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
function legacy_filter(PDO $db,string $type,array $conditions,bool $public=true): array {
    $fields=$type===''?[]:cms_content_fields($db,$type);
    foreach($conditions as $c) {
        $key=$c['field'];
        if (!str_starts_with($key,'@')||isset($fields[$key])) continue;
        $id=cms_content_parameter_key(substr($key,1));
        $sql='SELECT f.* FROM core_content_fields f WHERE f.parameter_key=? AND f.archived=0';
        $args=[$id];
        if ($type!=='') {$sql.=' AND f.type_key=?';$args[]=$type;}
        if ($public) $sql.=' AND f.public=1 AND f.searchable=1';
        $rows=cms_query($db,$sql.' ORDER BY f.type_key,f.field_key',$args)->fetchAll();
        if (!$rows) continue;
        $field=$rows[0];
        if (cms_content_choice_type($field['field_type'])) {
            $field['options']=[];
            foreach($rows as $r) foreach(cms_query($db,'SELECT option_key FROM core_content_choice_options WHERE type_key=? AND field_key=?',[$r['type_key'],$r['field_key']])->fetchAll(PDO::FETCH_COLUMN) as $option)
                $field['options'][$option]=true;
        }
        $fields[$key]=$field;
    }
    return $fields;
}
$db=new FilterCountPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_STRINGIFY_FETCHES=>false]);
$db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');
foreach(cms_core_base_sql() as $sql) $db->exec($sql);
$db->exec('PRAGMA user_version='.CMS_DB_BASE);
cms_transaction($db,static fn(PDO $db)=>cms_core_migrate_inside($db,CMS_DB_BASE,null));
foreach(['type-a','type-b','type-empty'] as $type)
    cms_query($db,'INSERT INTO core_content_types(type_key,title) VALUES(?,?)',[$type,$type]);
function param_id(int $i): string {return 'p-'.str_pad(dechex($i),32,'0',STR_PAD_LEFT);}
function assignment(PDO $db,int $i,string $type,string $kind,int $public=1,int $searchable=1,int $archived=0): void {
    $key='field-'.$i;$id=param_id($i);
    cms_query($db,'INSERT OR IGNORE INTO core_content_parameters(parameter_key,suggested_key,title,field_type) VALUES(?,?,?,?)',[$id,$key,$key,$kind]);
    cms_query($db,'INSERT INTO core_content_fields(type_key,field_key,title,field_type,parameter_key,public,searchable,archived,position) VALUES(?,?,?,?,?,?,?,?,?)',
        [$type,$key,$type.' '.$key,$kind,$id,$public,$searchable,$archived,300-$i]);
    if (cms_content_choice_type($kind)&&$i!==204) {
        // Deliberately use reverse key order and differing display positions.
        foreach(['b'.$i,'a'.$i,$type==='type-a'?'local-a':'local-b'] as $pos=>$option)
            cms_query($db,'INSERT INTO core_content_choice_options(type_key,field_key,option_key,title,position) VALUES(?,?,?,?,?)',[$type,$key,$option,$option,$pos]);
    }
}
$conditions=[];
$db->beginTransaction();
for($i=0;$i<201;++$i) {
    $kind=$i%2?'choices':'choice';
    foreach(['type-b','type-a'] as $type) assignment($db,$i,$type,$kind);
    $conditions[]=['field'=>'@'.param_id($i)];
}
assignment($db,201,'type-a','choices',0,0);
assignment($db,202,'type-a','choices',1,1,1);
assignment($db,203,'type-a','text');
assignment($db,204,'type-a','choice');
assignment($db,205,'type-a','choices',1,0);
cms_query($db,"INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,searchable) VALUES('type-a','local-only','Local','text',1,1)");
$db->commit();
$n=0;
foreach([0,1,20,100,101,200,201] as $amount) foreach(['','type-a'] as $type) foreach([true,false] as $public) {
    $sample=array_slice($conditions,0,$amount);
    $db->reads=0;$expected=legacy_filter($db,$type,$sample,$public);$before=$db->reads;
    $db->reads=0;$actual=cms_content_filter_fields($db,$type,$sample,$public);$after=$db->reads;
    check_filter($actual===$expected,'Projection mismatch: '.$type.' '.$amount);
    $budget=$type!==''?2:(int)ceil($amount/200)+(int)ceil(2*$amount/200);
    check_filter($after===$budget,'Unexpected complete read count: '.$type.' '.$amount.' '.$after.' != '.$budget);
    check_filter($after<=$before,'Increased reads');
    if ($amount) check_filter(array_keys($actual['@'.param_id(0)]['options'])===($type===''?['a0','b0','local-a','local-b']:['a0','b0','local-a']),'Option order');
    if ($public&&in_array($amount,[100,101,200,201],true)) echo ($type===''?'mixed':'typed').' '.$amount.': '.$before.' -> '.$after." reads\n";
    ++$n;
}
$special=array_reverse(array_merge($conditions,array_map(static fn($i)=>['field'=>'@'.param_id($i)],range(201,206)),
    [['field'=>'@'.param_id(0)],['field'=>'local-only']]));
foreach(['','type-a','type-b','type-empty'] as $type) foreach([true,false] as $public) {
    $expected=legacy_filter($db,$type,$special,$public);
    $actual=cms_content_filter_fields($db,$type,$special,$public);
    check_filter($actual===$expected,'Special/empty/duplicate/public mismatch');
    check_filter(!isset($actual['@'.param_id(202)])&&!isset($actual['@'.param_id(206)]),'Archived or missing assignment');
    if ($public) check_filter(!isset($actual['@'.param_id(201)])&&!isset($actual['@'.param_id(205)]),'Non-public/non-searchable shared alias');
    ++$n;
}
$first=[['field'=>'@'.param_id(0)]];
foreach(['','type-a'] as $type) {
    $before=cms_content_filter_fields($db,$type,$first);
    check_filter(isset($before['@'.param_id(0)]['options']['local-a']),'Fixture option missing');
    $db->beginTransaction();
    cms_query($db,"UPDATE core_content_fields SET public=0,searchable=0 WHERE type_key='type-a' AND field_key='field-0'");
    $during=cms_content_filter_fields($db,$type,$first);
    check_filter($during===legacy_filter($db,$type,$first),'Revocation equivalence');
    check_filter(!isset($during['@'.param_id(0)]['options']['local-a']),'Stale permissions');
    $db->rollBack();
    check_filter(cms_content_filter_fields($db,$type,$first)===$before,'Rollback projection stale');
    $db->beginTransaction();
    cms_query($db,"DELETE FROM core_content_choice_options WHERE type_key='type-a' AND field_key='field-0' AND option_key='local-a'");
    $db->commit();
    $after=cms_content_filter_fields($db,$type,$first);
    check_filter(!isset($after['@'.param_id(0)]['options']['local-a'])&&$after===legacy_filter($db,$type,$first),'Stale choice after commit');
    cms_query($db,"INSERT INTO core_content_choice_options(type_key,field_key,option_key,title,position) VALUES('type-a','field-0','local-a','local-a',2)");
    check_filter(cms_content_filter_fields($db,$type,$first)===$before,'Restored choice mismatch');
    ++$n;
}
foreach(['','type-a'] as $type) {
    try {cms_content_filter_fields($db,$type,[['field'=>'@invalid']]);throw new RuntimeException('Invalid selector accepted');}
    catch(InvalidArgumentException $e) {++$n;}
}
cms_db_integrity($db,true);
echo "PASS: $n native filter projection, complete SQL budget, order, access and rollback scenarios.\n";
'''
run = subprocess.run(['php','-d','error_reporting=-1','-r',program,str(root/'system/core')],capture_output=True,text=True,check=True)
assert not run.stderr,run.stderr
print(run.stdout,end='')
print('Native PDO SQLite: '+version)
