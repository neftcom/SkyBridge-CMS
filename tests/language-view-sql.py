#!/usr/bin/env python3
"""Measure actual locale record reads in a disposable SQLite database.
Only connection acquisition is replaced in a private copy. Production record
IO, language selection, URL formatting and transaction code are exercised.
--native uses PHP PDO and enforces the production SQLite version gate.
"""
import json
from pathlib import Path
import shutil
import sqlite3
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[1]
NATIVE = sys.argv[1:] == ['--native']
assert sys.argv[1:] in ([], ['--native'])
PHP = r'''
$root=$argv[1];define('DR',$root);require $root.'/system/core/db.php';
class LocaleBridgeStatement extends PDOStatement {
    private array $args=[],$rows=[];
    public function __construct(private string $sql) {}
    public function bindValue(string|int $param,mixed $value,int $type=PDO::PARAM_STR): bool {$this->args[$param]=$value;return true;}
    public function execute(?array $params=null): bool {
        ksort($this->args);$this->rows=LocaleBridgePDO::exchange(['sql'=>$this->sql,'args'=>$params??array_values($this->args)]);return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {return array_shift($this->rows)??false;}
}
class LocaleBridgePDO extends PDO {
    private bool $active=false;
    public function __construct() {}
    public static function exchange(array $message): array {
        echo json_encode($message,JSON_THROW_ON_ERROR)."\n";flush();
        $answer=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
        if (isset($answer['error'])) throw new PDOException('Fixture SQL rejected.');
        return $answer['rows'];
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false {return new LocaleBridgeStatement($query);}
    public function inTransaction(): bool {return $this->active;}
    public function beginTransaction(): bool {self::exchange(['transaction'=>'BEGIN']);return $this->active=true;}
    public function commit(): bool {self::exchange(['transaction'=>'COMMIT']);$this->active=false;return true;}
    public function rollBack(): bool {self::exchange(['transaction'=>'ROLLBACK']);$this->active=false;return true;}
}
class LocaleNativePDO extends PDO {
    public int $reads=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (str_starts_with($query,'SELECT format,payload FROM core_records ')) ++$this->reads;
        return parent::prepare($query,$options);
    }
}
$db=isset($argv[2])?new LocaleNativePDO('sqlite:'.$argv[2],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]):new LocaleBridgePDO();
$GLOBALS['localeFixtureDb']=$db;
require_once $root.'/system/core/locale.php';
$_GET=[];$_COOKIE=[];$GLOBALS['cms_host']=[];
$n=0;function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function report(string $label,array $values=[]): void {
    global $db;echo json_encode(['stage'=>$label,'values'=>$values,'reads'=>$db instanceof LocaleNativePDO?$db->reads:null],JSON_THROW_ON_ERROR)."\n";flush();
    if ($db instanceof LocaleNativePDO) $db->reads=0;
}
function render_rows(int $count): array {
    $out=[];for($i=0;$i<$count;++$i) $out[]=[cms_t('save'),cms_content_locale(),cms_local_path('/row-'.$i),cms_local_path('/row-'.$i,'de')];
    return $out;
}
$before=[];
foreach([1,20,100] as $count) {$before[$count]=render_rows($count);report('before-'.$count);}
foreach([1,20,100] as $count) {CmsLanguageView::begin();ck(render_rows($count)===$before[$count],'identical render '.$count);report('after-'.$count);}
CmsLanguageView::begin();$_GET=['lang'=>'de'];
ck(cms_ui_locale()==='de'&&cms_content_locale()==='de'&&cms_local_path('/row')==='/row?lang=de','explicit locale and link');report('explicit');
$_GET=[];$_COOKIE=['cms_lang'=>'it'];$GLOBALS['cms_host']=['locale'=>'fr'];
ck(cms_ui_locale()==='it'&&cms_content_locale()==='fr','cookie only selects UI');report('host-cookie');
$_COOKIE=[];$GLOBALS['cms_host']=[];CmsLanguageView::begin();
ck(cms_language_view_settings()['default']==='en','initial view');report('prime');
$address=cms_store_address(sps_data_path('config/languages.json'));
$write=static fn(string $lang)=>cms_store_write_inside($db,$address,json_encode(['default'=>$lang,'digest'=>'en'],JSON_THROW_ON_ERROR));
$db->beginTransaction();$write('de');
ck(cms_language_view_settings()['default']==='de'&&cms_language_view_settings()['default']==='de','live provisional reads');
$db->rollBack();ck(cms_language_view_settings()['default']==='en','rollback returns saved value');report('rollback');
$db->beginTransaction();$write('fr');$db->commit();
ck(cms_language_view_settings()['default']==='fr','write invalidates without provisional read');
ck(cms_language_settings()['default']==='fr','settings read remains live');report('commit');
$db->beginTransaction();$write('it');$db->rollBack();
ck(cms_language_view_settings()['default']==='fr','write-only rollback invalidates view');report('write-rollback');
// A new rendering request must reload; settings writes must not be hidden.
CmsLanguageView::begin();ck(cms_language_view_settings()['default']==='fr','new render snapshot');report('new-view');
$db->beginTransaction();$write('../bad');$db->commit();
ck(cms_ui_locale()==='ru','invalid saved default uses existing safe UI fallback');
try {cms_language_settings();throw new LogicException('Invalid default accepted.');}
catch(InvalidArgumentException $expected) {ck(true,'authoritative settings stay strict');}
$db->beginTransaction();$write('en');$db->commit();
ck(cms_language_view_settings()['default']==='en','corrected default reloaded');report('invalid-repair');
require_once $root.'/system/core/hosts.php';
$_SERVER=['HTTPS'=>'on','SERVER_PORT'=>'443','HTTP_HOST'=>'example.test','SERVER_NAME'=>'example.test'];putenv('SPS_SITE_URL');
unset($GLOBALS['cms_host']);cms_request_host();
ck($GLOBALS['cms_host']['origin']==='https://example.test'&&$GLOBALS['cms_host']['primary_origin']==='https://example.test'&&$GLOBALS['cms_host']['primary'],'primary origin remains verified');report('host-bootstrap');
report('done',[$n]);
'''

with tempfile.TemporaryDirectory(prefix='cms-language-sql-') as tmp:
    root = Path(tmp)/'site'
    shutil.copytree(ROOT/'system', root/'system')
    shutil.copytree(ROOT/'modules', root/'modules')
    # Replace only the bootstrap connection accessor in this isolated fixture.
    source = root/'system/core/db.php'
    code = source.read_text()
    start = code.index('function cms_db(): PDO {')
    end = code.index('function cms_query(', start)
    source.write_text(code[:start]+"function cms_db(): PDO {return $GLOBALS['localeFixtureDb'];}\n"+code[end:])
    path = root/'data/private/core/site.sqlite3'
    path.parent.mkdir(parents=True)
    (root/'data/config').mkdir()
    db = sqlite3.connect(path, isolation_level=None)
    db.row_factory = sqlite3.Row
    db.executescript((ROOT/'system/core/module-store.sql').read_text())
    db.execute('INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES(?,?,?,?,?)',
               ('core','languages.json','json',json.dumps(dict(default='en',digest='en')),1))
    db.execute('INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES(?,?,?,?,?)',
               ('core','site-profile.json','json',json.dumps(dict(schema='cms.site-profile',version=1,profile='generic',origin='https://example.test')),1))
    path.chmod(0o600)
    if NATIVE:
        subprocess.run(['php','-r','require $argv[1]; if(!cms_sqlite_supported(cms_sqlite_version())) exit(1);',str(ROOT/'system/core/db.php')],check=True)
    cmd = ['php','-d','error_reporting=-1','-r',PHP,str(root)]
    if NATIVE:
        cmd.append(str(path))
    stages = {}
    reads = 0
    with subprocess.Popen(cmd, stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True) as proc:
        for line in proc.stdout:
            msg = json.loads(line)
            if 'stage' in msg:
                stages[msg['stage']] = msg['reads'] if NATIVE else reads
                if msg['stage']=='done':
                    checks = msg['values'][0]
                reads=0
                continue
            assert not NATIVE, msg
            if 'transaction' in msg:
                sql = msg['transaction']
                assert sql in ('BEGIN','COMMIT','ROLLBACK')
                db.execute(sql)
                reply = dict(rows=[])
            else:
                sql = msg['sql']
                assert sql.startswith(('SELECT format,payload FROM core_records ', 'INSERT INTO core_records(')), sql
                reads += sql.startswith('SELECT ')
                reply = dict(rows=[dict(r) for r in db.execute(sql,msg['args'])])
            proc.stdin.write(json.dumps(reply)+'\n')
            proc.stdin.flush()
        proc.stdin.close()
        err = proc.stderr.read()
        assert proc.wait()==0, err
        assert not err, err
    for count in (1,20,100):
        assert stages[f'before-{count}']==5*count and stages[f'after-{count}']==1, stages
        print(f'{count} rows: {stages[f"before-{count}"]} -> {stages[f"after-{count}"]} language SELECTs')
    assert {k:stages[k] for k in ('explicit','host-cookie','prime','rollback','commit','write-rollback','new-view','invalid-repair','host-bootstrap')} == {'explicit':0,'host-cookie':0,'prime':1,'rollback':3,'commit':2,'write-rollback':1,'new-view':1,'invalid-repair':3,'host-bootstrap':1}, stages
    print(f'PASS: {checks} locale equivalence/transaction checks and 15 SELECT-count assertions; '+('native PDO' if NATIVE else 'PHP bridge / Python SQLite '+sqlite3.sqlite_version))
    db.close()
