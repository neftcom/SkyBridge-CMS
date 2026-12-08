#!/usr/bin/env python3
"""Exercise the actual page history append logic via an isolated SQLite bridge.

This fixture supplies only the logical address, serializer and PDO transport.
The full editor, real record repository and media writer are native-gate work.
"""
from pathlib import Path
import json
import shutil
import sqlite3
import subprocess
import tempfile

root=Path(__file__).resolve().parents[1]
fixture=r'''
class HistoryStatement extends PDOStatement {
    public function __construct() {}
}
class HistoryPDO extends PDO {
    private bool $active=false;
    public function __construct() {}
    public static function exchange(array $msg): array {
        echo json_encode($msg,JSON_THROW_ON_ERROR)."\n";flush();
        $r=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
        if(isset($r['error']))throw new PDOException('Fixture SQL rejected.');
        return $r;
    }
    public function beginTransaction(): bool {self::exchange(['tx'=>'BEGIN']);return $this->active=true;}
    public function commit(): bool {self::exchange(['tx'=>'COMMIT']);$this->active=false;return true;}
    public function rollBack(): bool {self::exchange(['tx'=>'ROLLBACK']);$this->active=false;return true;}
    public function inTransaction(): bool {return $this->active;}
}
function cms_query(PDO $db,string $sql,array $args=[]): PDOStatement {HistoryPDO::exchange(compact('sql','args'));return new HistoryStatement();}
function sps_data_path(string $relative=''): string {return '/fixture/data/'.$relative;}
function cms_store_address(string $path): ?array {return ['space'=>'history','key'=>substr($path,strlen('/fixture/data/history/'))];}
function cms_store_assert_clean(array $a): void {}
function sps_article_bytes($record): string {return json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
require $argv[1].'/system/core/site-editor/history.php';
$n=0;function ck(bool $ok): void {global $n;if(!$ok)throw new LogicException('History check '.($n+1));++$n;}
$db=new HistoryPDO();$uid=str_repeat('a',32);
$row='Title<||>Title<||><||><||>1<||>no/module<||>0<||>def/template<||>1<||><||>'.$uid;
$doc=['schema'=>'sps.article','version'=>1,'source_html'=>'initial','layout'=>[],'summary'=>'','seo'=>['phrase'=>'','title'=>'','description'=>''],
    'composition_version'=>1,'page_view'=>'simple','page_blocks'=>[]];
$initial=$doc;
function prepared_page(PDO $db,string $row,array $doc,array $next,string $uid): array {
    $p=sps_history_prepare_inside($db,$row,$row,$doc,$next,$uid);
    // Test the pure plan with the real immutable store; native integration
    // exercises the full document CAS, references and finalization.
    if ($p['history']!==null) {
        $h=$p['history'];
        cms_history_append_inside($db,'page',$uid,$h['version'],$h['raw'],$h['saved']);
    }
    return $p['record'];
}
try {sps_history_prepare_inside($db,$row,$row,$doc,$doc,$uid);throw new RuntimeException('Nontransactional history accepted.');}
catch(LogicException $e){ck(true);}
$db->beginTransaction();ck(prepared_page($db,$row,$doc,$doc,$uid)===$doc);$db->commit();
$versions=[];
for($i=1;$i<=25;$i++){
    $next=$doc;$next['source_html']='edit '.$i;
    $next['history_id']=str_repeat('b',32);$next['history_version']='ignored';
    $db->beginTransaction();$doc=prepared_page($db,$row,$doc,$next,$uid);$db->commit();
    ck($doc['source_html']==='edit '.$i&&$doc['history_id']===$uid);
    $versions[]=$doc['history_version'];
}
ck(count(array_unique($versions))===25);
$db->beginTransaction();$same=prepared_page($db,$row,$doc,$doc,$uid);$db->commit();
ck($same===$doc);
$db->beginTransaction();$discard=prepared_page($db,$row,$doc,array_replace($doc,['summary'=>'rollback']),$uid);$db->rollBack();
ck($discard['history_version']!==$doc['history_version']);
echo json_encode(['passed'=>$n,'versions'=>$versions,'uid'=>$uid],JSON_THROW_ON_ERROR)."\n";
'''
with tempfile.TemporaryDirectory() as work:
    p=Path(work)
    for path in ('system/core/site-editor/history.php','system/core/history-store.php','system/core/history-draft-backup.php','system/core/site-editor/article.php','system/core/module-store.php','system/storage/paths.php','system/editor-revision.php'):
        dest=p/path;dest.parent.mkdir(parents=True,exist_ok=True)
        if path.endswith(('/history.php','/history-store.php','/history-draft-backup.php')):shutil.copyfile(root/path,dest)
        else:dest.write_text('<?php\n')
    db=sqlite3.connect(':memory:',isolation_level=None)
    db.execute('PRAGMA foreign_keys=ON')
    for name in ('schema.sql','content-schema.sql'):
        db.executescript((root/'system/core'/name).read_text())
    proc=subprocess.Popen(['php','-d','error_reporting=-1','-r',fixture,str(p)],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True)
    result=None
    try:
        for line in proc.stdout:
            request=json.loads(line)
            if 'passed' in request:
                result=request;break
            try:
                cur=db.execute(request['tx']) if 'tx' in request else db.execute(request['sql'],request['args'])
                reply={'changed':max(0,cur.rowcount)}
            except sqlite3.Error as error:reply={'error':str(error)}
            proc.stdin.write(json.dumps(reply)+'\n');proc.stdin.flush()
        assert proc.wait(timeout=10)==0 and result is not None,'history fixture failed'
        stored=dict(db.execute("SELECT kind||'/'||subject||'/'||version||'.dat',snapshot FROM core_history_snapshots WHERE kind='page'"))
        assert len(stored)==25,'all committed revisions retained'
        for i,version in enumerate(result['versions']):
            record=json.loads(stored['page/'+result['uid']+'/'+version+'.dat'])
            assert record['article']['source_html']==('initial' if i==0 else 'edit '+str(i))
            assert 'history_id' not in record['article'] and 'history_version' not in record['article']
        print(f"PASS: {result['passed']} history contract checks; 25 immutable retained snapshots, no-op and rollback; SQLite {sqlite3.sqlite_version}.")
    finally:
        if proc.poll() is None:proc.kill();proc.wait()
