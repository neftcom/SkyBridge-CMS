<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);define('DR',$root);
require $root.'/system/core/content.php';
require_once $root.'/system/core/access-principals.php';
if (($argv[1]??'')==='--bridge') {
    require __DIR__.'/sqlite-bridge.php';
    class CatalogPDO extends CmsFixturePDO {
        public int $reads=0;
        public function prepare(string $query,array $options=[]): PDOStatement|false {
            if (preg_match('/^\s*(SELECT|WITH)\b/i',$query)) ++$this->reads;
            return parent::prepare($query,$options);
        }
    }
    $db=new CatalogPDO();
} else {
    class NativeCatalogPDO extends PDO {
        public int $reads=0;
        public function prepare(string $query,array $options=[]): PDOStatement|false {
            if (preg_match('/^\s*(SELECT|WITH)\b/i',$query)) ++$this->reads;
            return parent::prepare($query,$options);
        }
    }
    $db=new NativeCatalogPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');foreach(cms_core_base_sql() as $sql) $db->exec($sql);
}
$n=0;
function cb_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function cb_old_fields(PDO $db,string $key): array {
    $rows=array_column(cms_query($db,'SELECT * FROM core_content_fields WHERE type_key=? ORDER BY position,field_key',[$key])->fetchAll(),null,'field_key');
    $choices=array_filter($rows,static fn($f)=>cms_content_choice_type($f['field_type']));
    if ($choices) {
        foreach($choices as $field=>$f) $rows[$field]['options']=[];
        foreach(cms_query($db,'SELECT field_key,option_key,title,title_i18n,position FROM core_content_choice_options WHERE type_key=? ORDER BY field_key,position,option_key',[$key]) as $o)
            $rows[$o['field_key']]['options'][$o['option_key']]=$o;
    }
    return $rows;
}
$types=[];
foreach(range(1,401) as $i) {
    $type='type-'.$i;$types[]=$type;
    cms_query($db,'INSERT INTO core_content_types(type_key,title) VALUES(?,?)',[$type,$type]);
    cms_query($db,"INSERT INTO core_content_fields(type_key,field_key,title,field_type,position,public) VALUES(?, 'b','Text','text',0,1),(?, 'a','Choice','choice',1,0),(?, 'c','Empty','choices',1,1)",[$type,$type,$type]);
    cms_query($db,"INSERT INTO core_content_choice_options(type_key,field_key,option_key,title,title_i18n,position) VALUES(?,'a','z','Z','{}',0),(?,'a','a','A','{\"ru\":\"А\"}',1)",[$type,$type]);
}
foreach([1,20,100,401] as $count) {
    $keys=array_slice($types,0,$count);$db->reads=0;$old=[];
    foreach($keys as $key) $old[$key]=cb_old_fields($db,$key);
    $before=$db->reads;$db->reads=0;$new=cms_content_fields_many($db,$keys);$after=$db->reads;
    cb_check($old===$new,'exact field projection');cb_check($before===2*$count&&$after===2*(int)ceil($count/400),'field query budget');
    cb_check(!$db->inTransaction(),'read completed');
}
$db->reads=0;cb_check(cms_content_fields_many($db,[])===[]&&$db->reads===0,'empty catalog');
cb_check(cms_content_fields_many($db,['missing','type-1','type-1'])===['missing'=>[],'type-1'=>cb_old_fields($db,'type-1')],'missing and repeated type');
cb_check(cms_content_fields($db,'type-1')===cb_old_fields($db,'type-1'),'single adapter');
cms_transaction($db,function(PDO $db) {
    cms_query($db,"UPDATE core_content_fields SET title='Changed' WHERE type_key='type-1' AND field_key='b'");
    cb_check(cms_content_fields_many($db,['type-1'])['type-1']['b']['title']==='Changed'&&$db->inTransaction(),'live outer snapshot');
});
foreach(range(1,257) as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'user'.$i,'user'.$i.'@example.test','fixture']);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)');
$grants=[];$expected=[];
foreach(range(1,257) as $i) {$grants[]=['principal'=>'account','account_id'=>$i,'site_group_id'=>'','project_group_id'=>'','role_id'=>''];$expected[]=$i===1?null:'user'.$i;}
foreach([1,20,100,257] as $count) {
    $db->reads=0;$result=cms_access_principal_labels($db,array_slice($grants,0,$count));
    cb_check($result===array_slice($expected,0,$count),'ordered principal projection');
    cb_check($db->reads===(int)ceil($count/128),'principal query budget');
}
$db->reads=0;cb_check(cms_access_principal_labels($db,[])===[]&&$db->reads===0,'empty grants');
cb_check(cms_access_principal_labels($db,[$grants[2],$grants[0],$grants[2]])===['user3',null,'user3'],'duplicates and owner exclusion');
cb_check(cms_access_principal_label($db,$grants[3])==='user4','single label adapter');
cb_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n catalog batch, query budget and snapshot checks.\n";
