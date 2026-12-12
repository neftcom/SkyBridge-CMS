#!/usr/bin/env python3
"""Compare administrative page lists and matrix models using real SQLite reads."""
from document_fixture import insert_document
import json
from collections import Counter
from pathlib import Path
import shutil
import runpy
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
$root=$argv[1];define('DR',$root);$_GET=['lang'=>'en'];$_COOKIE=[];
require $root.'/system/core/db.php';
class HealthStatement extends PDOStatement {
    private array $args=[],$rows=[];
    public function __construct(private string $sql) {}
    public function bindValue(string|int $param,mixed $value,int $type=PDO::PARAM_STR): bool {$this->args[$param]=$value;return true;}
    public function execute(?array $params=null): bool {
        ksort($this->args);$this->rows=HealthPDO::exchange(['sql'=>$this->sql,'args'=>$params??array_values($this->args)]);return true;
    }
    public function getIterator(): Iterator {return new ArrayIterator($this->rows);}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {return array_shift($this->rows)??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>array_values($r)[$args[0]??0],$this->rows):$this->rows;}
    public function fetchColumn(int $column=0): mixed {$row=$this->fetch();return $row===false?false:array_values($row)[$column];}
}
class HealthPDO extends PDO {
    private bool $active=false;
    public static int $reads=0;
    public function __construct() {}
    public static function exchange(array $message): array {
        if (isset($message['sql'])) ++self::$reads;
        echo json_encode($message,JSON_THROW_ON_ERROR)."\n";flush();
        $answer=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
        if (isset($answer['error'])) throw new PDOException('Fixture SQL rejected.');
        return $answer['rows'];
    }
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
$GLOBALS['healthFixtureDb']=$db;
require $root.'/system/classes/Module.dat';require $root.'/system/module-health.php';
require $root.'/system/core/site-builder-admin.php';require_once $root.'/system/page-routes.php';
$Config=(object)['indexPage'=>'index','template'=>'base-minimal'];
CmsLanguageView::begin();
function previous_pages(): array {
    $out=[];$routes=sps_page_route_list();
    foreach($routes as $id) {
        $m=sps_page_read_metadata($id,null,$routes);
        if ($m===null) continue;
        $address=sps_site_page_path($id);
        $route=cms_site_section_route(cms_db(),$m['uid']);
        if ($route!==null) $address=($route['host_origin']??'').$route['route_path'];
        $out[$m['uid']]=['id'=>$id,'label'=>html_entity_decode(strip_tags($m['fields'][0]),ENT_QUOTES|ENT_HTML5,'UTF-8').' · '.$address,'public'=>$m['public']];
    }
    return $out;
}
function previous_matrix(PDO $db,?string $edit): array {
    $primary='https://example.test';$tab='@functions';$rows=[];$draft=null;$selected=null;
    $model=$edit===null?cms_site_builder_model($db,$primary,$tab):['presets'=>[],'rows'=>cms_site_builder_columns($db,$primary,cms_language_settings()['default'],$edit)];
    $tabs=$model['presets'];
    foreach($model['rows'] as $r) if ($r['token']!=='')
        $tabs[$r['preset']]??=cms_t('ctype_'.$r['preset'])==='ctype_'.$r['preset']?$r['preset']:cms_t('ctype_'.$r['preset']);
    // Compare against the current navigation contract. Blocks have their own workspace.
    $tabs=['@functions'=>cms_t('structure_functions')]+$tabs;
    $policy=cms_function_policy($db,true);$functions=cms_structure_function_catalog();
    $columns=array_filter($model['rows'],static fn($r)=>$r['token']!=='');
    if ($edit!==null) $selected=cms_structure_admin_context($db,$columns[$edit],$policy,$functions);
    foreach($columns as &$column) {
        $column['matrix']=cms_structure_function_projection($column,$functions,false,$policy);
        $column['states']=$column['matrix']['states'];
    }
    unset($column);
    return compact('tabs','tab','rows','draft','selected','columns','functions','policy')+['defaults_for'=>null,'catalog_token'=>cms_function_policy_token($functions,$policy)];
}
$mode=$argv[3];$uid=$argv[4]===''?null:$argv[4];
if ($db instanceof HealthNativePDO) $db->queries=[];
$reads=static fn()=> $db instanceof HealthNativePDO?count($db->queries):HealthPDO::$reads;
$baseline=$reads();$memory=memory_get_usage();memory_reset_peak_usage();$start=hrtime(true);
$result=match($mode) {
    'pages-before'=>previous_pages(), 'pages-after'=>cms_admin_pages(),
    'matrix-before'=>previous_matrix($db,$uid),
    'matrix-after'=>cms_structure_catalog($db,'https://example.test','@functions',$uid),
};
$modelReads=$reads()-$baseline;$modelNs=hrtime(true)-$start;
$renderNs=0;$html='';
if (str_starts_with($mode,'matrix-')) {
    // Real matrix template, with a deterministic test-only session value.
    require_once $root.'/system/admin-session.php';
    require_once $root.'/templates/base-minimal/components/field-control.php';
    $_SESSION=['csrf'=>str_repeat('a',64)];$vm=['structures'=>$result];
    $renderStart=hrtime(true);ob_start();
    require $root.'/templates/admin/components/structures.php';
    $html=ob_get_clean();$renderNs=hrtime(true)-$renderStart;
}
$profile=['model_reads'=>$modelReads,'render_reads'=>$reads()-$baseline-$modelReads,
    'model_ns'=>$modelNs,'render_ns'=>$renderNs,'peak_delta_bytes'=>max(0,memory_get_peak_usage()-$memory),
    'html_bytes'=>strlen($html),'html_sha256'=>hash('sha256',$html)];
echo json_encode(['result'=>$result,'profile'=>$profile,'queries'=>$db instanceof HealthNativePDO?$db->queries:[]],JSON_THROW_ON_ERROR)."\n";
'''

with tempfile.TemporaryDirectory(prefix='cms-admin-read-') as tmp:
    root = Path(tmp)/'site'
    for name in ('system','templates','modules'):
        shutil.copytree(ROOT/name, root/name)
    (root/'data/config').mkdir(parents=True)
    path=root/'data/private/core/site.sqlite3'
    path.parent.mkdir(parents=True)
    db=sqlite3.connect(path,isolation_level=None)
    schema=runpy.run_path(str(ROOT/'tests/content-unified-chain.py'))
    source_db=schema['fresh'](schema['target'])
    try: source_db.backup(db)
    finally: source_db.close()
    db.row_factory=sqlite3.Row
    db.execute('PRAGMA foreign_keys=ON')
    db.execute('PRAGMA trusted_schema=OFF')
    for key,payload in [('module-state.dat',{}),('languages.json',{'default':'en','digest':'en'}),('structure-functions.json',{'rss':'deny','json':'1'})]:
        db.execute('INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES(?,?,?,?,?)',('core',key,'json',json.dumps(payload),1))
    seed=json.loads((ROOT/'system/core/page-seed.json').read_text())
    def page(uid,slug,name,position,access=1,published=1):
        body=dict(seed['body']);body['source_html']=''
        insert_document(db,'INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,?,?,?,?,?,?,?,?)',(uid,slug,name,name,access,published,1,position,1,json.dumps(body)))
    page(seed['uid'],'index','Home &amp; welcome',0)
    typed='a'*32; page(typed,'typed','',1,2)
    db.execute("INSERT INTO core_content_types(type_key,title) VALUES('typed','Typed'),('unused','Unused')")
    entry='c-'+'b'*32
    insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'typed','Typed <title> & text','','en','published',1,1,1)",(entry,))
    db.execute('INSERT INTO core_content_pages(page_uid,entry_id) VALUES(?,?)',(typed,entry))
    path.chmod(0o600)
    source=root/'system/core/db.php'
    code=source.read_text();start=code.index('function cms_db(): PDO {');end=code.index('function cms_query(',start)
    source.write_text(code[:start]+"function cms_db(): PDO {return $GLOBALS['healthFixtureDb'];}\n"+code[end:])
    # Cold PHP process per read. Connection acquisition is isolated; the
    # scalar baseline also uses the original uncached translation closure.
    # Startup/migration checks and HTTP are excluded.
    template=root/'templates/admin/components/structure-functions.php'
    current_template=template.read_text()
    cached='$tr=static function($key) use($uiLocale,&$texts) {return $texts[$key]??=cms_t($key,$uiLocale);};'
    assert current_template.count(cached)==1
    previous_template=current_template.replace(cached,'$tr=static fn($key)=>cms_t($key,$uiLocale);')
    def call(mode,uid=''):
        if mode.startswith('matrix-'):
            template.write_text(previous_template if mode=='matrix-before' else current_template)
        cmd=['php','-d','error_reporting=-1','-r',PHP,str(root),str(path) if NATIVE else '',mode,uid]
        queries=[]
        with subprocess.Popen(cmd,stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True) as proc:
            for line in proc.stdout:
                msg=json.loads(line)
                if 'result' in msg:
                    proc.stdin.close();err=proc.stderr.read();assert proc.wait()==0 and not err,err
                    return msg['result'], msg['queries'] if NATIVE else queries, msg['profile']
                assert not NATIVE,msg
                if 'transaction' in msg:
                    sql=msg['transaction'];assert sql in ('BEGIN','COMMIT','ROLLBACK');db.execute(sql);reply=dict(rows=[])
                else:
                    sql=msg['sql'];assert sql.startswith(('SELECT ','WITH ')) or sql=='PRAGMA schema_version',sql
                    queries.append(sql)
                    db.execute('PRAGMA query_only=ON')
                    try: reply=dict(rows=[dict(r) for r in db.execute(sql,msg['args'])])
                    except sqlite3.Error: reply=dict(error=True)
                    finally: db.execute('PRAGMA query_only=OFF')
                proc.stdin.write(json.dumps(reply)+'\n');proc.stdin.flush()
            raise AssertionError(proc.stderr.read())
    def profile(label, old, new, queries):
        assert old['html_sha256']==new['html_sha256'] and new['html_bytes']>0, label
        assert new['render_reads']==0 and new['model_reads']==len(queries), label
        # SQL text only, on synthetic data; never dump bound values.
        groups=Counter(' '.join(sql.split()) for sql in queries)
        print(json.dumps(dict(profile=label,before=old,after=new,query_groups=dict(groups)),ensure_ascii=False))
    previous=0
    for count in (1,20,100):
        for i in range(previous,count):
            uid=f'{i+1:032x}';key=f'forum-{i}';setkey=f'set-{i}'
            page(uid,'section-'+str(i),'Forum &amp; '+str(i),i+2,1,i%2)
            db.execute('INSERT INTO core_content_types(type_key,title,comments,allow_create) VALUES(?,?,1,1)',(key,key))
            db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES(?,?,'catalog')",(setkey,setkey))
            cfg=dict(type=key,set=setkey,view='forum',size=20,accept_entries=1,feed_format='both',feed_inherit=['json'])
            block=db.execute("INSERT INTO core_page_blocks(page_uid,module_id,position,config_json) VALUES(?,'@content',0,?)",(uid,json.dumps(cfg))).lastrowid
            if i==0: db.execute('INSERT INTO core_site_hosts(origin,locale,home_uid) VALUES(?,?,?)',('https://forum.example.test','fr',uid))
            db.execute('INSERT INTO core_site_sections VALUES(?,?,?,?,?,?,?)',(uid,block,'forum',key,setkey,'https://forum.example.test' if i==0 else None,'/' if i==0 else '/forum-'+str(i)))
        if previous==0:
            # A real second forum block, not a separate structure or preset.
            uid=f'{1:032x}'
            db.execute("INSERT INTO core_content_types(type_key,title,comments,allow_create) VALUES('forum-child','Technical forum',1,1)")
            db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES('forum-child-set','Technical forum','catalog')")
            db.execute("INSERT INTO core_page_blocks(page_uid,module_id,position,config_json) VALUES(?,'@content',1,?)",(uid,json.dumps(dict(type='forum-child',set='forum-child-set',view='forum',size=20))))
            db.execute("INSERT INTO core_site_instances(block_id,page_uid) SELECT id,page_uid FROM core_page_blocks WHERE page_uid=? AND position=1",(uid,))
            db.execute("INSERT INTO core_content_types(type_key,title) VALUES('custom-unplaced','Custom type')")
        previous=count
        p,oq,_=call('pages-before');q,nq,_=call('pages-after')
        assert p==q and len(q)==count+2 and len(oq)==1+3*(count+2) and len(nq)==1,(len(oq),len(nq))
        assert q[typed]['label']=='Typed <title> & text · /typed' and not q[typed]['public']
        assert q['0'*31+'1']['label']=='Forum & 0 · https://forum.example.test/'
        old,oq,op=call('matrix-before');new,nq,np=call('matrix-after')
        assert '@blocks' not in new['tabs'] and '@functions' in new['tabs']
        assert 'forum' in new['tabs'] and 'forum-child' not in new['tabs'] and 'custom-unplaced' in new['tabs']
        assert old==new and len(new['columns'])==count,([k for k in old if old[k]!=new.get(k)],len(oq),len(nq))
        assert len(nq)<len(oq),(oq,nq)
        assert len(nq)==6, ("matrix uses one shared provider/feed activity snapshot",count,len(nq))
        assert sum(q.strip()=='SELECT * FROM core_module_schema' for q in nq)==1, "duplicate module schema read"
        print(f'{count} structures: {len(oq)} -> {len(nq)} matrix SELECT/PRAGMA reads; {count+2} pages: {1+3*(count+2)} -> 1 SELECT')
        profile(f'{count}:all',op,np,nq)
        old,oq,op=call('matrix-before','0'*31+'1');new,nq,np=call('matrix-after','0'*31+'1')
        assert old==new and len(new['columns'])==1
        assert len(nq)==6,(oq,nq)
        assert sum(q.strip()=='SELECT * FROM core_module_schema' for q in nq)==1, "duplicate selected module schema read"
        print(f'{count} structures, selected column: {len(oq)} -> {len(nq)} SELECT/PRAGMA reads')
        profile(f'{count}:selected',op,np,nq)
    print('PASS: identical page lists, typed titles, host addresses, global and selected matrix models at 1/20/100 structures; '+('native PDO' if NATIVE else 'PHP bridge / Python SQLite '+sqlite3.sqlite_version))
    db.close()
