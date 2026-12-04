#!/usr/bin/env python3
"""Differential ACL and query-count regression on disposable SQLite; --native uses PDO."""
import json
from pathlib import Path
import shutil
import sqlite3
import subprocess
from native_runtime import require_native_sqlite
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[1]
NATIVE = sys.argv[1:] == ['--native']
assert sys.argv[1:] in ([], ['--native'])
if NATIVE:
    require_native_sqlite(ROOT)

PHP = r'''
$root=$argv[1];define('DR',$root);define('HTTPS',true);$_GET=['lang'=>'en'];$_COOKIE=[];
require $root.'/system/core/db.php';
class HealthStatement extends PDOStatement {
    private array $args=[],$rows=[];private int $changed=0;
    public function __construct(private string $sql) {}
    public function bindValue(string|int $param,mixed $value,int $type=PDO::PARAM_STR): bool {$this->args[$param]=$value;return true;}
    public function execute(?array $params=null): bool {
        ksort($this->args);$answer=HealthPDO::response(['sql'=>$this->sql,'args'=>$params??array_values($this->args)]);$this->rows=$answer['rows'];$this->changed=$answer['changed']??0;return true;
    }
    public function rowCount(): int {return $this->changed;}
    public function getIterator(): Iterator {return new ArrayIterator($this->rows);}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {return array_shift($this->rows)??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>array_values($r)[$args[0]??0],$this->rows):$this->rows;}
    public function fetchColumn(int $column=0): mixed {$row=$this->fetch();return $row===false?false:array_values($row)[$column];}
}
class HealthPDO extends PDO {
    private bool $active=false;
    public function __construct() {}
    public static function response(array $message): array {
        echo json_encode($message,JSON_THROW_ON_ERROR)."\n";flush();
        $answer=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
        if (isset($answer['error'])) throw new PDOException('Fixture SQL rejected.');
        return $answer;
    }
    public static function exchange(array $message): array {return self::response($message)['rows'];}
    public function prepare(string $query,array $options=[]): PDOStatement|false {return new HealthStatement($query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {$q=$this->prepare($query);$q->execute();return $q;}
    public function inTransaction(): bool {return $this->active;}
    public function beginTransaction(): bool {self::exchange(['transaction'=>'BEGIN']);return $this->active=true;}
    public function commit(): bool {self::exchange(['transaction'=>'COMMIT']);$this->active=false;return true;}
    public function rollBack(): bool {self::exchange(['transaction'=>'ROLLBACK']);$this->active=false;return true;}
}
class HealthNativePDO extends PDO {
    public array $queries=[];
    public function prepare(string $query,array $options=[]): PDOStatement|false {$this->queries[]=$query;return parent::prepare($query,$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {$this->queries[]=$query;return parent::query($query,$fetchMode,...$args);}
}
$db=$argv[2]!==''?new HealthNativePDO('sqlite:'.$argv[2],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]):new HealthPDO();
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
    $roles=$db->query('SELECT * FROM core_roles ORDER BY role_id')->fetchAll();
    foreach($roles as &$r) $r['permissions']=cms_query($db,'SELECT permission FROM core_role_permissions WHERE role_id=? ORDER BY permission',[$r['role_id']])->fetchAll(PDO::FETCH_COLUMN);
    unset($r);
    $groups=$db->query('SELECT * FROM core_groups ORDER BY group_id')->fetchAll();
    foreach($groups as &$g) $g['roles']=cms_query($db,'SELECT role_id FROM core_group_roles WHERE group_id=? ORDER BY role_id',[$g['group_id']])->fetchAll(PDO::FETCH_COLUMN);
    unset($g);
    $labels=[];
    foreach(cms_permission_catalog() as $key=>$unused) $labels[$key]=cms_access_permission_label($key);
    return ['roles'=>$roles,'groups'=>$groups,'permissions'=>$labels,'role_options'=>array_column($roles,'title','role_id'),'group_options'=>array_column($groups,'title','group_id')];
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
'''

with tempfile.TemporaryDirectory(prefix='cms-acl-batch-') as tmp:
    root=ROOT
    path=Path(tmp)/'acl.sqlite3'
    db=sqlite3.connect(path,isolation_level=None)
    db.row_factory=sqlite3.Row
    db.executescript('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF;')
    for name in ('schema.sql','access-schema.sql','content-schema.sql','content-language.sql','site-sections.sql','content-pages.sql','content-access.sql'):
        db.executescript((root/'system/core'/name).read_text())
    for actor,checked in ((1,1),(2,1),(3,0),(4,1),(5,1)):
        db.execute('INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,?,1)',(actor,str(actor),str(actor)+'@example.test','fixture',checked))
    db.execute('INSERT INTO core_site_owner(singleton,account_id) VALUES(1,4)')
    for group in ('staff','reviewers','blocked-users'):
        db.execute('INSERT INTO core_groups(group_id,title) VALUES(?,?)',(group,group))
    db.execute("INSERT INTO core_roles(role_id,title) VALUES('visitor','Visitor')")
    db.execute("INSERT INTO core_role_permissions VALUES('visitor','page.restricted'),('visitor','files.private')")
    db.execute("INSERT INTO core_group_roles VALUES('staff','visitor')")
    db.execute("INSERT INTO core_account_groups VALUES(1,'staff'),(1,'reviewers'),(2,'blocked-users'),(4,'staff')")
    db.execute("INSERT INTO core_account_roles VALUES(2,'visitor')")
    checks=0
    cmd=['php','-d','error_reporting=-1','-r',PHP,str(root),str(path) if NATIVE else '']
    with subprocess.Popen(cmd,stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True) as proc:
        def call(mode,actor=1,key='',transaction=False,**extra):
            queries=[]
            proc.stdin.write(json.dumps(dict(mode=mode,actor=actor,key=key,transaction=transaction,**extra))+'\n');proc.stdin.flush()
            for line in proc.stdout:
                msg=json.loads(line)
                if 'result' in msg: return msg['result'], msg['queries'] if NATIVE else queries
                assert not NATIVE,msg
                if 'transaction' in msg:
                    sql=msg['transaction'];assert sql in ('BEGIN','COMMIT','ROLLBACK')
                    try:
                        db.execute(sql);reply=dict(rows=[])
                    except sqlite3.IntegrityError:
                        reply=dict(error='transaction failed')
                else:
                    sql=msg['sql'];assert sql.startswith(('SELECT ','WITH ','INSERT INTO core_placement_','UPDATE core_placement_','DELETE FROM core_placement_')) or sql in (
                        'INSERT INTO core_account_individual(account_id) VALUES(?)',
                        'INSERT INTO core_account_individual_permissions(account_id,permission) VALUES(?,?)',
                        'INSERT INTO core_account_individual_scopes(account_id,type_key,permissions) VALUES(?,?,?)',
                        'UPDATE core_content_types SET comments=?,moderated=?,allow_create=?,submit_moderated=?,revision=revision+1 WHERE type_key=? AND revision=?',
                        "UPDATE core_page_blocks SET config_json=?,revision=revision+1 WHERE id=? AND page_uid=? AND revision=? AND enabled=1 AND module_id='@content'"),sql
                    queries.append(sql)
                    try:
                        cursor=db.execute(sql,msg['args']);reply=dict(rows=[dict(r) for r in cursor],changed=max(cursor.rowcount,0))
                    except sqlite3.Error as exc: raise AssertionError((sql,str(exc))) from exc
                proc.stdin.write(json.dumps(reply)+'\n');proc.stdin.flush()
            raise AssertionError(proc.stderr.read())
        def ck(ok,label):
            global checks
            assert ok,label
            checks+=1
        def pair(mode,actor=1,key='',transaction=False):
            a,old=call(mode+'-before',actor,key,transaction);b,new=call(mode+'-after',actor,key,transaction)
            ck(a==b,(mode,actor,key,a,b))
            return a,len(old),len(new)
        try:
            for actor in (1,2,3,4,5,99):
                for perm in ('page.restricted','files.private','files.upload','unknown'):
                    result,old,new=pair('global',actor,perm)
                    ck(new==(0 if perm=='unknown' else 1),'single statement or unknown permission rejected before SQL')
            ck(pair('global',1,'page.restricted')==(True,4,1),'known eligible global permission 4 -> 1')
            previous=0
            for count in (1,20,100):
                for i in range(previous,count):
                    key=f'forum-{i:03}';uid=f'{i+1:032x}';setkey=f'set-{i:03}'
                    db.execute('INSERT INTO core_content_types(type_key,title) VALUES(?,?)',(key,key))
                    db.execute('UPDATE core_content_access SET visibility=? WHERE type_key=?',(('public','registered','assigned')[i%3],key))
                    db.execute('INSERT INTO core_content_group_roles VALUES(?,?,?)',(key,'staff','administrator'))
                    db.execute('INSERT INTO core_content_group_roles VALUES(?,?,?)',(key,'reviewers','reader'))
                    db.execute('INSERT INTO core_content_group_roles VALUES(?,?,?)',(key,'blocked-users','blocked'))
                    db.execute('INSERT INTO core_content_sets(set_key,title,kind) VALUES(?,?,?)',(setkey,setkey,'catalog'))
                    db.execute("INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,?,?,?,1,1,?,1,'{}')",(uid,key,key,key,2 if i%2==0 else 1,i))
                    block=db.execute("INSERT INTO core_page_blocks(page_uid,module_id,position,config_json) VALUES(?,'@content',0,?)",(uid,json.dumps(dict(type=key,set=setkey)))).lastrowid
                    db.execute('INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,route_path) VALUES(?,?,?,?,?,?)',(uid,block,'forum',key,setkey,'/'+key))
                    db.execute('INSERT INTO core_roles(role_id,title) VALUES(?,?)',(f'role-{i:03}',key))
                    db.execute('INSERT INTO core_groups(group_id,title) VALUES(?,?)',(f'group-{i:03}',key))
                    if i%2: db.execute('INSERT INTO core_role_permissions VALUES(?,?)',(f'role-{i:03}','files.upload'))
                previous=count
                for mode in ('all','types','dashboard','model'):
                    result,old,new=pair(mode)
                    expected=4 if mode=='model' else 1
                    ck(new==expected,(mode,old,new));print(f'{count} structures: {mode}: {old} -> {new} SELECTs')
                for actor in (1,2,3,4,5,99):
                    masks,old,new=pair('all',actor)
                    ck(len(masks)==count and new==1,'one set-wide resolver')
                    pair('dashboard',actor);pair('types',actor)
                    for key in ('forum-000',f'forum-{count-1:03}','missing'):
                        value,old,new=pair('mask',actor,key)
                        ck(value==masks.get(key,0),'same scalar and set-wide precedence')
            key='forum-000';uid='0'*31+'1'
            db.execute("UPDATE core_content_access SET visibility='assigned' WHERE type_key=?",(key,))
            ck(call('page',0,uid)[0] is False and call('read',0,key)[0] is False,'anonymous denied assigned')
            ck(call('page',1,uid)[0] is True and call('read',1,key)[0] is True,'scoped member can read assigned')
            db.execute("INSERT INTO core_content_account_roles VALUES(?,1,'blocked')",(key,))
            ck(pair('mask',1,key)[0]==0 and call('page',1,uid)[0] is False,'personal blocked overrides group')
            db.execute("DELETE FROM core_content_account_roles WHERE account_id=1 AND type_key=?",(key,))
            db.execute("INSERT INTO core_account_groups VALUES(1,'blocked-users')")
            ck(pair('mask',1,key)[0]==0,'blocked group overrides combination')
            db.execute("INSERT INTO core_content_account_roles VALUES(?,1,'reader')",(key,))
            ck(pair('mask',1,key)[0]==32,'personal role overrides group deny')
            db.execute("INSERT INTO core_account_individual VALUES(1)")
            db.execute("INSERT INTO core_account_individual_scopes VALUES(?,?,?)",(1,key,63))
            db.execute("INSERT INTO core_account_individual_permissions VALUES(1,'files.upload')")
            ck(pair('mask',1,key)[0]==63 and pair('mask',1,'forum-001')[0]==0,'individual scope replaces roles')
            ck(pair('global',1,'files.upload')[0] and not pair('global',1,'page.restricted')[0],'individual global grants replace role grants')
            pair('dashboard',1);pair('all',1)
            db.execute('DELETE FROM core_account_individual WHERE account_id=1')
            db.execute('UPDATE core_accounts SET banned_until=9999999999 WHERE id=1')
            ck(not any(pair('all',1)[0].values()) and not pair('global',1,'page.restricted')[0],'ban immediately revokes grants')
            ck(pair('dashboard',1)[0]==[],'banned catalog empty')
            db.execute('UPDATE core_accounts SET banned_until=0 WHERE id=1')
            ck(pair('mask',1,key)[0]==32,'restored status uses live policy')
            db.execute('DELETE FROM core_content_account_roles WHERE account_id=1 AND type_key=?',(key,))
            db.execute("DELETE FROM core_account_groups WHERE account_id=1 AND group_id='blocked-users'")
            ck(pair('mask',1,key)[0]==63,'role changes observed without retained cache')
            pair('all',1,transaction=True);pair('model',transaction=True);pair('dashboard',1,transaction=True)
            result,_=call('individual-rollback',1)
            ck(result['before']==result['inside']==result['after'] and result['active_inside'] and not result['active_after'] and result['global_inside'], 'snapshot activation and rollback preserve inherited grants')
            ck(db.execute('SELECT count(*) FROM core_account_individual WHERE account_id=1').fetchone()[0]==0,'rolled-back individual state not persisted')
            typed='f'*32;entry='c-'+'d'*32
            db.execute("INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,?,?,'Body','en','published',0,1,1)",(entry,key,key))
            body='{"source_html":"","page_view":"simple","layout":[],"page_blocks":[],"summary":""}'
            db.execute("INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,'typed','','',1,1,1,999,1,?)",(typed,body))
            db.execute('INSERT INTO core_content_pages(page_uid,entry_id) VALUES(?,?)',(typed,entry))
            ck(call('page',0,typed)[0] is False and call('page',1,typed)[0] is True,'typed page follows assigned scope')
            db.execute("UPDATE core_content_access SET visibility='public' WHERE type_key=?",(key,))
            ck(call('page',0,typed)[0] is True,'public typed page restored')
            db.execute("UPDATE core_content_access SET visibility='assigned' WHERE type_key=?",(key,))
            ck(call('page',0,typed)[0] is False,'typed page revocation immediately observed')
            ck(call('read',1,'missing')[0] is False,'missing scope denied')
            # A second managed instance on the same route has its own block ID;
            # an ordinary view reusing a type is not a delegated settings target.
            db.execute("INSERT INTO core_content_types(type_key,title) VALUES('secondary','Secondary')")
            db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES('second-set','Secondary','catalog')")
            db.execute("INSERT INTO core_content_account_roles VALUES('secondary',1,'administrator')")
            second=db.execute("INSERT INTO core_page_blocks(page_uid,module_id,position,config_json) VALUES(?,'@content',1,?)",
                (uid,json.dumps(dict(type='secondary',set='second-set',view='forum',title='Secondary',accept_entries=1)))).lastrowid
            db.execute('INSERT INTO core_site_instances VALUES(?,?)',(second,uid))
            projection=db.execute("INSERT INTO core_page_blocks(page_uid,module_id,position,config_json) VALUES(?,'@content',2,?)",
                (uid,json.dumps(dict(type=key,set='set-000',view='forum')))).lastrowid
            placements,queries=call('placements',1)
            ck(len(queries)==1 and len(placements)==101,'all managed placements in one SQL statement')
            ck(str(second) in placements and str(projection) not in placements,'instance identity not inferred from arbitrary view')
            ck(placements[str(second)]['address']=='/forum-000#block-'+str(second),'secondary placement address')
            ck(call('placements',1,str(second))[0]=={str(second):placements[str(second)]},'targeted placement lookup')
            ck(call('placements',2,str(second))[0]==[],'ungranted placement denied')
            db.execute("UPDATE core_content_account_roles SET role_key='blocked' WHERE type_key='secondary' AND account_id=1")
            ck(call('placements',1,str(second))[0]==[],'live revocation denied')
            db.execute("UPDATE core_content_account_roles SET role_key='administrator' WHERE type_key='secondary' AND account_id=1")
            db.execute('UPDATE core_page_blocks SET enabled=0 WHERE id=?',(second,))
            ck(call('placements',1,str(second))[0]==[],'disabled placement denied')
            # Real session lookup, catalog and settings through the common API.
            # Keep the PHP context object alive across requests: it may not cache grants.
            import hashlib
            import time
            token='a'*64; bob='b'*64; owner='c'*64; unchecked='d'*64
            for account,secret in ((1,token),(2,bob),(4,owner),(3,unchecked)):
                db.execute('INSERT INTO core_user_sessions VALUES(?,?,?,?)',
                    (hashlib.sha256(secret.encode()).hexdigest(),account,'https://example.test',int(time.time())+600))
            def api(op,secret=None,args=None,origin='https://example.test',transaction=False,**transport):
                return call('api',operation=op,token=secret,input=args or {},origin=origin,transaction=transaction,**transport)[0]
            catalog=api('structures.catalog',token)['value']['structures']
            ck(catalog==call('dashboard-after',1)[0],'session API uses common structure catalog')
            ck(api('structures.catalog',token,transaction=True)['value']['structures']==catalog,'existing snapshot reused')
            value,sqls=call('api',operation='structures.catalog',token=token,batch=[{},{}])
            ck(value=={'value':[{'structures':catalog},{'structures':catalog}]},'batch reuses live authorized context')
            ck(sum('FROM core_user_sessions s JOIN core_accounts' in sql for sql in sqls)==1,'one session check per batch')
            ck(api('structures.catalog',None,batch=[{},{}])=={'denied':True},'batch rejects anonymous account read')
            ck(api('structures.catalog',token,batch=[{}, {'actor':2}])=={'denied':True},'invalid later input rejects batch before execution')
            model=api('content.management',token)['value']['model']
            ck(len(model['placements'])==100 and all('config' not in p for p in model['placements'].values()),'authorized settings projection excludes internal configuration')
            single,one=call('api',operation='structures.catalog',token=token)
            double,two=call('api',operation='structures.catalog',token=token,batch=[{},{}])
            ck(double['value']==[single['value']]*2 and len(one)==len(two),'identical deterministic reads execute once')
            plan={'structures.catalog':[{},{}],'content.management':[{}]}
            value,sqls=call('api',plan=plan,token=token)
            ck(value=={'results':{'structures.catalog':[{'structures':catalog}]*2,'content.management':[{'model':model}]},'failed':[]},'different operations share a verified snapshot')
            ck(sum('FROM core_user_sessions s JOIN core_accounts' in sql for sql in sqls)==1,'one session check across operations')
            value,sqls=call('api',plan=plan|{'content.management':[{'actor':1}]},token=token)
            ck(value=={'denied':True} and not sqls,'invalid later group prevents all execution')
            value,sqls=call('api',plan={'structures.catalog':[{}],'content.management':[{'manage_block':second}]},token=token)
            ck(value=={'results':{'structures.catalog':[{'structures':catalog}]},'failed':['content.management']},'denied placement isolated from other group')
            value,_=call('api',plan=plan)
            ck(not value['results'] and set(value['failed'])==set(plan),'anonymous plan has no account results')

            selected=api('content.management',token,{'manage_type':key})['value']['model']
            rules=json.loads((root/'system/core/presentation-functions.json').read_text())['type_rules']
            ck(set(selected['settings'])==({'revision'}|set(rules)),'only type rule fields returned')
            # The secondary instance was disabled above; even a valid session cannot select it.
            ck(api('content.management',token,{'manage_block':second})=={'denied':True},'disabled placement denied by API')
            db.execute('UPDATE core_page_blocks SET enabled=1 WHERE id=?',(second,))
            placement=api('content.management',token,{'manage_block':second})['value']['model']['placement']
            ck(placement['id']==second and 'config' not in placement,'settings target uses block identity')
            ck(api('content.management',bob,{'manage_block':second})=={'denied':True},'foreign placement denied by API')
            ck(api('content.management',token,{'manage_block':second,'manage_type':key})=={'denied':True},'mixed scope rejected')
            ck(api('content.management',token,{'actor':1})=={'denied':True},'actor injection rejected')
            ck(api('structures.catalog',token,{'origin':'https://other.test'})=={'denied':True},'origin injection rejected')
            for secret in (None,'invalid',owner,unchecked):
                ck(api('structures.catalog',secret)=={'denied':True},'missing or ineligible session denied')
            ck(api('structures.catalog',token,origin='https://other.test')=={'denied':True},'cross-origin session denied')
            # The real API owns its write transaction; a valid browser request is
            # necessary but not sufficient (live actor, scope, revision, full schema).
            import hmac
            proof=hmac.new(token.encode(),b'cms-user-csrf:https://example.test',hashlib.sha256).hexdigest()
            def write(op,args,secret=token,**options):
                return api(op,secret,args,**(dict(method='POST',csrf=proof)|options))
            type_input={'type_key':key,'revision':selected['settings']['revision'],
                        'rules':{r:selected['settings'][r] for r in rules}}
            type_input['rules']['allow_create']=1-type_input['rules']['allow_create']
            place_input={'block_id':second,'revision':placement['revision'],'accept_entries':0}
            before=db.execute('SELECT revision,allow_create FROM core_content_types WHERE type_key=?',(key,)).fetchone()
            place_before=db.execute('SELECT revision,config_json FROM core_page_blocks WHERE id=?',(second,)).fetchone()
            for opts in ({'method':'GET'},{'csrf':'invalid'},{'request_origin':'https://other.test'},{'fetch_site':'same-site'},{'transaction':True}):
                ck(write('types.rules.write',type_input,**opts)=={'denied':True},'invalid write transport or nested transaction denied')
            ck(tuple(db.execute('SELECT revision,allow_create FROM core_content_types WHERE type_key=?',(key,)).fetchone())==tuple(before),'rejected writes preserve type')
            receipt=write('types.rules.write',type_input)['value']
            ck(receipt=={'type_key':key,'revision':before['revision']+1,'rules':type_input['rules']},'typed type-write receipt')
            ck(db.execute('SELECT allow_create FROM core_content_types WHERE type_key=?',(key,)).fetchone()[0]==type_input['rules']['allow_create'],'type write persisted')
            ck(write('types.rules.write',type_input)=={'denied':True},'stale type revision denied')
            ck(db.execute("SELECT count(*) FROM core_operation_events WHERE kind='types.rules.changed' AND subject=?",(key,)).fetchone()[0]==1,'one committed event after successful type write')
            ck(tuple(db.execute('SELECT revision,config_json FROM core_page_blocks WHERE id=?',(second,)).fetchone())==tuple(place_before),'type write preserves placement')
            bad={'block_id':second,'revision':placement['revision'],'accept_entries':2}
            ck(write('placements.submission.write',bad)=={'denied':True},'invalid placement flag denied')
            ck(write('placements.submission.write',place_input,secret=bob)=={'denied':True},'foreign session CSRF denied')
            bob_proof=hmac.new(bob.encode(),b'cms-user-csrf:https://example.test',hashlib.sha256).hexdigest()
            ck(write('placements.submission.write',place_input,secret=bob,csrf=bob_proof)=={'denied':True},'foreign placement with valid CSRF denied')
            receipt=write('placements.submission.write',place_input)['value']
            ck(receipt=={'block_id':second,'revision':placement['revision']+1,'accept_entries':0},'typed placement-write receipt')
            ck(write('placements.submission.write',place_input)=={'denied':True},'stale placement revision denied')
            ck(db.execute('SELECT revision FROM core_content_types WHERE type_key=?',(key,)).fetchone()[0]==before['revision']+1,'placement write preserves type revision')
            new_place=place_input|{'revision':receipt['revision']}
            ck(write('placements.submission.write',new_place)['value']==receipt,'unchanged placement is not rewritten')
            ck(db.execute("SELECT count(*) FROM core_operation_events WHERE kind='placements.submission.changed' AND subject=?",(str(second),)).fetchone()[0]==1,'no event for no-op or denied placement write')
            # Force an error at COMMIT, after the actual domain UPDATE succeeds.
            # The API must own rollback of both the changed revision and trigger write.
            db.executescript("""CREATE TABLE test_parent(id INTEGER PRIMARY KEY);
                CREATE TABLE test_child(id INTEGER REFERENCES test_parent(id) DEFERRABLE INITIALLY DEFERRED);
                CREATE TRIGGER test_fail_commit AFTER UPDATE ON core_page_blocks
                BEGIN INSERT INTO test_child VALUES(1); END;""")
            snapshot=tuple(db.execute('SELECT revision,config_json FROM core_page_blocks WHERE id=?',(second,)).fetchone())
            ck(write('placements.submission.write',new_place|{'accept_entries':1})=={'failed':True},'commit failure reported')
            ck(tuple(db.execute('SELECT revision,config_json FROM core_page_blocks WHERE id=?',(second,)).fetchone())==snapshot,'commit failure rolled back placement and revision')
            ck(db.execute('SELECT count(*) FROM test_child').fetchone()[0]==0,'deferred FK rollback removed trigger write')
            ck(db.execute("SELECT count(*) FROM core_operation_events WHERE kind='placements.submission.changed' AND subject=?",(str(second),)).fetchone()[0]==1,'commit failure rolled back event')
            db.executescript('DROP TRIGGER test_fail_commit; DROP TABLE test_child; DROP TABLE test_parent;')
            # Use a valid catalog and current type definition for re-enabling.
            ck(write('placements.submission.write',new_place|{'accept_entries':1})['value']['revision']==receipt['revision']+1,'placement restored')
            # Real owner editor domain transaction: separate policy revision,
            # roles and assignments; ordinary session cannot edit the ACL.
            policy=dict(complete='1',act='save_default',placement_id=second,revision=0,policy_mode='local',visibility='assigned',default_role='blocked')
            def acl(post): return call('acl-editor',post=post)[0]
            ck(acl(policy)=={'placement_id':second},'owner policy writer initializes local policy')
            ck(acl(policy)=={'denied':True},'stale initial revision rejected')
            ck(api('content.management',token,{'manage_block':second})=={'denied':True},'local policy removes settings grant')
            ck(all('#block-'+str(second) not in row['url'] for row in api('structures.catalog',token)['value']['structures']),'local closed placement omitted from catalog')
            grant=dict(complete='1',act='assign_account',placement_id=second,revision=1,login='1',role_key='administrator')
            ck(acl(grant)=={'placement_id':second},'owner assigns local role')
            ck(api('content.management',token,{'manage_block':second})['value']['model']['placement']['id']==second,'local grant restores settings')
            ck(acl(grant)=={'denied':True},'stale assignment rejected')
            ck(acl(grant|{'revision':2,'ctype':key})=={'denied':True},'mixed access scope rejected')
            ck(acl(grant|{'revision':2,'login':'4'})=={'denied':True},'owner assignment denied')
            ck(db.execute('SELECT revision FROM core_placement_access WHERE block_id=?',(second,)).fetchone()[0]==2,'rejected grant rolls back revision')
            group=dict(complete='1',act='assign_group',placement_id=second,revision=2,group_id='staff',role_key='blocked')
            ck(acl(group)=={'placement_id':second},'local group assignment')
            ck('value' in api('content.management',token,{'manage_block':second}),'personal role overrides blocked group')
            ck(acl(grant|{'revision':3,'role_key':''})=={'placement_id':second},'remove local personal role')
            ck(api('content.management',token,{'manage_block':second})=={'denied':True},'blocked group denies local settings')
            ck(acl(policy|{'revision':4,'policy_mode':'inherit'})=={'placement_id':second},'owner restores inheritance')
            ck('value' in api('content.management',token,{'manage_block':second}),'inherited policy restores type grant')
            ck(acl(policy|{'revision':4})=={'denied':True},'stale policy toggle rejected')
            ck(acl(policy|{'revision':5})=={'placement_id':second},'reactivate local assignments')
            ck(api('content.management',token,{'manage_block':second})=={'denied':True},'reactivation restores group denial')
            ck(acl(policy|{'revision':6,'policy_mode':'inherit'})=={'placement_id':second},'restore inherited policy for legacy checks')
            db.execute("UPDATE core_content_account_roles SET role_key='blocked' WHERE type_key='secondary' AND account_id=1")
            ck(api('content.management',token,{'manage_block':second})=={'denied':True},'same context observes grant revocation')
            ck(write('placements.submission.write',new_place|{'revision':receipt['revision']+1})=={'denied':True},'write observes grant revocation')
            db.execute('UPDATE core_accounts SET banned_until=9999999999 WHERE id=1')
            ck(api('content.management',token)=={'denied':True},'same context observes ban')
            db.execute('UPDATE core_accounts SET banned_until=0 WHERE id=1')
            ck('value' in api('content.management',token),'restored eligible session')
            db.execute('UPDATE core_user_sessions SET expires_at=1 WHERE token_hash=?',(hashlib.sha256(token.encode()).hexdigest(),))
            ck(api('content.management',token)=={'denied':True},'same context observes expiry')
            ck(write('types.rules.write',type_input|{'revision':before['revision']+1})=={'denied':True},'expired session cannot write')
            ck(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys')
        finally:
            proc.stdin.close();err=proc.stderr.read();assert proc.wait()==0,err;assert not err,err
    print(f'PASS: {checks} ACL equivalence, revocation and SQL budget checks; '+('native PDO' if NATIVE else 'PHP bridge / Python SQLite '+sqlite3.sqlite_version))
    db.close()
