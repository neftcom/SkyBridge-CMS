<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/site-builder.php';
// Probe actual seed writes without requiring the SQLite extension. The full
// installation and authored custom structures are checked by the SQL tests.
final class ScopeStatement extends PDOStatement {
    private array $args=[];
    public function __construct(private ScopeDatabase $db,private string $sql) {}
    public function bindValue(string|int $param,mixed $value,int $type=PDO::PARAM_STR): bool {$this->args[$param]=$value;return true;}
    public function execute(?array $params=null): bool {$this->db->writes[]=[$this->sql,array_values($this->args)];return true;}
}
final class ScopeDatabase extends PDO {
    public array $writes=[];
    public function __construct() {}
    public function prepare(string $query,array $options=[]): PDOStatement|false {return new ScopeStatement($this,$query);}
}
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$expected=['news'=>'feed','forum'=>'forum','gallery'=>'gallery','blog'=>'blog'];
ck(cms_content_presets()===$expected&&cms_content_preset_keys()===array_keys($expected),'four directions');
ck(cms_content_page_type_keys()===['page'],'generic page definition');
$db=new ScopeDatabase();cms_content_initialize($db);
ck(count($db->writes)===7,'five definitions, one shared image parameter and one binding');
foreach([...array_keys($expected),'page'] as $i=>$type) {
    [$sql,$args]=$db->writes[$i];
    ck(str_starts_with($sql,'INSERT INTO core_content_types')&&$args[0]===$type,'seed '.$type);
    ck(array_slice($args,3,4)===array_values(cms_structure_rule_defaults($type))&&$args[7]===cms_content_typical_input($type),'discussion and author policy '.$type);
    $translations=json_decode($args[2],true,32,JSON_THROW_ON_ERROR);
    foreach(CMS_LOCALE_IDS as $lang) ck($translations[$lang]===cms_t('ctype_'.$type,$lang)&&$translations[$lang]!=='ctype_'.$type,'seed translation '.$type.'/'.$lang);
}
ck(str_starts_with($db->writes[5][0],'INSERT INTO core_content_parameters')&&$db->writes[5][1][0]==='p-00000000000000000000000000000001','stable image definition');
ck(str_starts_with($db->writes[6][0],'INSERT INTO core_content_fields')&&$db->writes[6][1]===['gallery','image',...array_slice($db->writes[5][1],2),1,1,$db->writes[5][1][0]],'gallery required image binding');
ck(array_keys(cms_content_view_labels())===['list','cards','table','feed','forum','gallery','blog','directory','documents','catalog','agenda'],'all generic views preserved');
ck(!array_diff(['text','textarea','number','date','boolean','url','email','file','image','reference','references','choice','choices'],cms_content_field_types()),'all general field types preserved');
ck(cms_content_page_admin_model($db,null,'custom',true)['presentation']==='standard','ordinary page presentation independent of subject');
foreach(['ai-chat','contact-inbox','news-digest','telegram','max','indexnow'] as $id) ck(is_file(dirname(__DIR__).'/modules/'.$id.'/module.json'),'shared service retained '.$id);
echo "PASS: $n content direction, seed write and common service assertions (PDO probe).\n";
