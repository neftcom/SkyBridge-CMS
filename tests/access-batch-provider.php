<?php
// Test-only subprocess provider, never a site endpoint.
if(PHP_SAPI!=='cli') exit(2);
$root=$argv[1];define('DR',$argv[3]);define('HTTPS',true);$_GET=['lang'=>'en'];$_COOKIE=[];
require $root.'/system/core/db.php';
require $root.'/tests/sqlite-bridge.php';
class HealthNativePDO extends PDO {
    public array $queries=[];
    public function prepare(string $query,array $options=[]): PDOStatement|false {$this->queries[]=$query;return parent::prepare($query,$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {$this->queries[]=$query;return parent::query($query,$fetchMode,...$args);}
}
$db=$argv[2]!==''?new HealthNativePDO('sqlite:'.$argv[2],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]):new CmsFixturePDO();
if ($db instanceof HealthNativePDO) {
    $db->exec('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF; PRAGMA busy_timeout=5000');
    if ((int)$db->query('PRAGMA foreign_keys')->fetchColumn()!==1) throw new LogicException('Fixture foreign keys unavailable.');
}
require $root.'/system/core/content-management.php';
require_once $root.'/system/core/site-section-routes.php';
require_once $root.'/system/core/access-admin.php';
require_once $root.'/system/core/content-access-admin.php';
require_once $root.'/system/core/api.php';
$apiContext=CmsCoreApiContext::session($db,'https://example.test');
// The fixture simulates transport credentials, never a caller-provided API principal.
function api_fixture(CmsCoreApiContext $context,array $req): array {
    $_COOKIE=[];$GLOBALS['cms_host']=['origin'=>$req['origin']??'https://example.test'];
    if (isset($req['token'])) $_COOKIE['__Host-cms_user']=$req['token'];
    $_SERVER=['REQUEST_METHOD'=>$req['method']??'GET','HTTP_ORIGIN'=>$req['request_origin']??'https://example.test','HTTP_SEC_FETCH_SITE'=>$req['fetch_site']??'same-origin'];
    $_POST=['csrf'=>$req['csrf']??null];
    try {
        if (isset($req['plan'])) {
            $plan=cms_core_api_read_plan($req['plan'],$context);
            return ['results'=>$plan['results'],'failed'=>array_keys($plan['failed'])];
        }
        return ['value'=>isset($req['batch'])?cms_core_api_read_many($req['operation'],$req['batch'],$context):cms_core_api_call($req['operation'],$req['input']??[],$context)];
    }
    catch(DomainException|InvalidArgumentException $e) {return ['denied'=>true];}
    catch(PDOException $e) {return ['failed'=>true];}
}
function previous_global(PDO $db,int $id,string $permission): bool {
    if (!isset(cms_permission_catalog()[$permission])||!cms_access_current($db,$id)) return false;
    // The owner uses a distinct, second-factor-protected admin session.
    // A public User object never confers owner privileges.
    if (cms_access_owner($db,$id)) return false;
    if (cms_access_individual_enabled($db,$id))
        return cms_query($db,'SELECT 1 FROM core_account_individual_permissions WHERE account_id=? AND permission=?',[$id,$permission])->fetchColumn()!==false;
    $sql='SELECT 1 FROM core_role_permissions p WHERE p.permission=? AND (
      EXISTS(SELECT 1 FROM core_account_roles ar WHERE ar.account_id=? AND ar.role_id=p.role_id)
      OR EXISTS(SELECT 1 FROM core_account_groups ag JOIN core_group_roles gr ON gr.group_id=ag.group_id WHERE ag.account_id=? AND gr.role_id=p.role_id)) LIMIT 1';
    return cms_query($db,$sql,[$permission,$id,$id])->fetchColumn()!==false;
}
function previous_scope_sql(string $typeExpr='?'): string {
    if (!in_array($typeExpr,['?','e.type_key','ca.type_key'],true)) throw new LogicException('Invalid scope expression.');
    return "WITH params(actor,now,type) AS (VALUES(?,?,$typeExpr)), eligible AS (
        SELECT a.id FROM core_accounts a WHERE a.id=(SELECT actor FROM params) AND a.email_checked=1 AND a.banned_until<=(SELECT now FROM params)
        AND NOT EXISTS(SELECT 1 FROM core_site_owner o WHERE o.account_id=a.id)
    ), personal AS (
        SELECT r.permissions FROM core_content_account_roles ar JOIN core_content_roles r USING(type_key,role_key)
        WHERE ar.type_key=(SELECT type FROM params) AND ar.account_id IN (SELECT id FROM eligible)
    ), inherited AS (
        SELECT r.role_key,r.permissions FROM core_account_groups ag
        JOIN core_content_group_roles gr ON gr.group_id=ag.group_id
        JOIN core_content_roles r ON r.type_key=gr.type_key AND r.role_key=gr.role_key
        WHERE ag.account_id IN (SELECT id FROM eligible) AND gr.type_key=(SELECT type FROM params)
    )
    SELECT CASE WHEN NOT EXISTS(SELECT 1 FROM eligible) THEN 0
        WHEN EXISTS(SELECT 1 FROM core_account_individual WHERE account_id IN (SELECT id FROM eligible))
            THEN coalesce((SELECT permissions FROM core_account_individual_scopes WHERE account_id IN (SELECT id FROM eligible) AND type_key=(SELECT type FROM params)),0)
        WHEN EXISTS(SELECT 1 FROM personal) THEN (SELECT permissions FROM personal)
        WHEN EXISTS(SELECT 1 FROM inherited WHERE role_key='blocked') THEN 0
        WHEN EXISTS(SELECT 1 FROM inherited) THEN (SELECT
            max(permissions&1)|max(permissions&2)|max(permissions&4)|max(permissions&8)|max(permissions&16)|max(permissions&32) FROM inherited)
        ELSE coalesce((SELECT r.permissions FROM core_content_access c JOIN core_content_roles r
            ON r.type_key=c.type_key AND r.role_key=c.default_role WHERE c.type_key=(SELECT type FROM params) AND c.visibility<>'assigned'),0) END";
}
function previous_mask(PDO $db,int $actor,string $type): int {
    return (int)cms_query($db,previous_scope_sql(),[$actor,time(),cms_material_field_key($type)])->fetchColumn();
}
function previous_dashboard(PDO $db,int $actor,string $primary): array {
    $out=[];
    if (!cms_access_current($db,$actor)||cms_access_owner($db,$actor)) return $out;
    foreach($db->query("SELECT s.page_uid,s.type_key,s.host_origin,s.route_path,p.title,p.access
        FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid
        JOIN core_page_blocks b ON b.id=s.block_id JOIN core_content_types t ON t.type_key=s.type_key
        WHERE p.published=1 AND p.access IN (1,2) AND b.enabled=1 AND t.enabled=1 ORDER BY p.position,p.uid") as $r) {
        if ((int)$r['access']===2&&!previous_global($db,$actor,'page.restricted')) continue;
        $mask=previous_mask($db,$actor,$r['type_key']);if (!($mask&32)) continue;
        $out[]=['title'=>html_entity_decode(strip_tags($r['title']),ENT_QUOTES|ENT_HTML5,'UTF-8'),
            'url'=>($r['host_origin']??$primary).$r['route_path'],'mask'=>$mask];
    }
    return $out;
}
function previous_types(PDO $db,int $actor): array {
    $out=[];
    foreach(cms_content_types($db) as $key=>$type) {
        $mask=previous_mask($db,$actor,$key);
        if (($mask&32)&&($mask&28)) $out[$key]=['title'=>cms_content_type_title($type),'mask'=>$mask];
    }
    return $out;
}
function previous_model(PDO $db): array {
    $roles=$db->query("SELECT * FROM core_roles WHERE role_id<>'@public-features' ORDER BY role_id")->fetchAll();
    foreach($roles as &$r) $r['permissions']=cms_query($db,'SELECT permission FROM core_role_permissions WHERE role_id=? ORDER BY permission',[$r['role_id']])->fetchAll(PDO::FETCH_COLUMN);
    unset($r);
    $groups=$db->query('SELECT * FROM core_groups ORDER BY group_id')->fetchAll();
    foreach($groups as &$g) $g['roles']=cms_query($db,'SELECT role_id FROM core_group_roles WHERE group_id=? ORDER BY role_id',[$g['group_id']])->fetchAll(PDO::FETCH_COLUMN);
    unset($g);
    $labels=[];
    foreach(cms_permission_catalog() as $key=>$unused) $labels[$key]=cms_access_permission_label($key);
    // Independently project the reserved role, which is not assignable.
    $eligible=[];
    foreach(cms_module_discovery()['packages'] as $id=>$package)
        foreach($package['public_permissions']??[] as $name) $eligible['module.'.$id.'.'.$name]=true;
    $revision=$db->query("SELECT revision FROM core_roles WHERE role_id='@public-features'")->fetchColumn();
    $permissions=$revision===false?[]:array_values(array_filter(
        $db->query("SELECT permission FROM core_role_permissions WHERE role_id='@public-features' ORDER BY permission")->fetchAll(PDO::FETCH_COLUMN),
        static fn($permission)=>isset($eligible[$permission])));
    return ['roles'=>$roles,'groups'=>$groups,'permissions'=>$labels,'role_options'=>array_column($roles,'title','role_id'),
        'group_options'=>array_column($groups,'title','group_id'),'public_features'=>[
            'revision'=>$revision===false?0:(int)$revision,'permissions'=>$permissions,'options'=>array_intersect_key($labels,$eligible)]];
}

while (($line=fgets(STDIN))!==false) {
    $req=json_decode($line,true,32,JSON_THROW_ON_ERROR);$actor=$req['actor'];$key=$req['key'];$mode=$req['mode'];
    if ($db instanceof HealthNativePDO) $db->queries=[];
    $run=static function() use($db,$actor,$key,$mode,$req,$apiContext) {
        return match($mode) {
            'api'=>api_fixture($apiContext,$req),
            'acl-editor'=>(static function()use($db,$req){
                try {return cms_transaction($db,static fn(PDO $db)=>cms_access_editor_write_inside($db,$req['post']));}
                catch(DomainException|InvalidArgumentException $e) {return ['denied'=>true];}
            })(),
            'global-before'=>previous_global($db,$actor,$key),
            'global-after'=>cms_access_allowed($db,$actor,$key),
            'mask-before'=>previous_mask($db,$actor,$key),
            'mask-after'=>cms_content_access_effective($db,$actor,$key),
            'all-before'=>array_combine($keys=$db->query('SELECT type_key FROM core_content_access ORDER BY type_key')->fetchAll(PDO::FETCH_COLUMN),array_map(static fn($k)=>previous_mask($db,$actor,$k),$keys)),
            'all-after'=>cms_content_access_effective_all($db,$actor),
            'dashboard-before'=>previous_dashboard($db,$actor,'https://example.test'),
            'dashboard-after'=>cms_account_structure_catalog($db,$actor,'https://example.test'),
            'types-before'=>previous_types($db,$actor),
            'types-after'=>cms_content_manage_types($db,$actor),
            'placements'=>cms_content_manage_placements($db,$actor,$key===''?null:(int)$key),
            'model-before'=>previous_model($db),
            'model-after'=>cms_access_model_read($db),
            'read'=>cms_content_access_can_read($db,$key,$actor?:null),
            'page'=>cms_content_page_scope_allowed($db,$key,$actor?:null),
            'snapshot'=>cms_content_access_effective_all($db,$actor),
            'individual-rollback'=>(static function() use($db,$actor) {
                $before=cms_content_access_effective_all($db,$actor);
                $db->beginTransaction();
                try {
                    cms_access_individual_mode_inside($db,$actor,true);
                    $inside=cms_content_access_effective_all($db,$actor);
                    $global=cms_access_allowed($db,$actor,'page.restricted');
                    $active=cms_access_individual_enabled($db,$actor);
                } finally {$db->rollBack();}
                return ['before'=>$before,'inside'=>$inside,'after'=>cms_content_access_effective_all($db,$actor),
                    'active_inside'=>$active,'active_after'=>cms_access_individual_enabled($db,$actor),'global_inside'=>$global];
            })()
        };
    };
    $out=!empty($req['transaction'])?cms_transaction($db,static fn(PDO $db)=>$run()):$run();
    if ($db->inTransaction()) throw new LogicException('Read transaction leaked.');
    echo json_encode(['result'=>$out,'queries'=>$db instanceof HealthNativePDO?$db->queries:[]],JSON_THROW_ON_ERROR)."\n";flush();
}
