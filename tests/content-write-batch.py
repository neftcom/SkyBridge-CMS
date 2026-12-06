#!/usr/bin/env python3
"""Run the actual material writer against the canonical SQLite schema.

The development bridge executes PHP's real prepared SQL via Python SQLite;
--native uses the production PDO driver and checks its required version.
"""
from document_fixture import insert_document
import json
from pathlib import Path
import runpy
import sqlite3
import subprocess
import sys
import tempfile
from native_runtime import require_native_sqlite

ROOT = Path(__file__).resolve().parents[1]
NATIVE = sys.argv[1:] == ['--native']
assert sys.argv[1:] in ([], ['--native'])
if NATIVE:
    require_native_sqlite(ROOT)

PHP = r'''
$root=$argv[1];define('DR',$root);$_GET=['lang'=>'en'];$_COOKIE=[];
require $root.'/system/core/content.php';require $root.'/system/core/content-history-view.php';require $root.'/system/editor-drafts.php';
class WriteStatement extends PDOStatement {
    private array $args=[],$rows=[];
    public function __construct(private string $sql) {}
    public function bindValue(string|int $param,mixed $value,int $type=PDO::PARAM_STR): bool {$this->args[$param]=$value;return true;}
    public function execute(?array $params=null): bool {
        ksort($this->args);$this->rows=WritePDO::exchange(['sql'=>$this->sql,'args'=>$params??array_values($this->args)]);return true;
    }
    public function getIterator(): Iterator {return new ArrayIterator($this->rows);}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {return array_shift($this->rows)??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>array_values($r)[$args[0]??0],$this->rows):$this->rows;}
}
class WritePDO extends PDO {
    private bool $active=false;
    public function __construct() {}
    public static function exchange(array $message): array {
        echo json_encode($message,JSON_THROW_ON_ERROR)."\n";flush();
        $answer=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
        if (isset($answer['error'])) throw new PDOException('Fixture SQL rejected.');
        return $answer['rows'];
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false {return new WriteStatement($query);}
    public function inTransaction(): bool {return $this->active;}
    public function beginTransaction(): bool {self::exchange(['transaction'=>'BEGIN']);return $this->active=true;}
    public function commit(): bool {self::exchange(['transaction'=>'COMMIT']);$this->active=false;return true;}
    public function rollBack(): bool {self::exchange(['transaction'=>'ROLLBACK']);$this->active=false;return true;}
}
class NativeWritePDO extends PDO {
    public array $queries=[];
    public function prepare(string $query,array $options=[]): PDOStatement|false {$this->queries[]=$query;return parent::prepare($query,$options);}
}
$db=isset($argv[2])?new NativeWritePDO('sqlite:'.$argv[2],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]):new WritePDO();
if ($db instanceof NativeWritePDO) $db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');
while (($line=fgets(STDIN))!==false) {
    $req=json_decode($line,true,32,JSON_THROW_ON_ERROR);
    if ($db instanceof NativeWritePDO) $db->queries=[];
    try {
        $out=cms_transaction($db,static function(PDO $db) use($req) {
            $mode=$req['mode'];$id=$req['id'];
            if ($mode==='history') return cms_content_history_pair($db,$id,$req['revision'],$req['target']);
            if ($mode==='translation') {
                cms_content_write_translation($db,'fixture',$id,$req['locale'],$req['system'],$req['fields'],$req['values'],$req['clear']??false);
                if (!empty($req['rollback'])) throw new DomainException('Fixture rollback.');
                return true;
            }
            if ($mode==='read_translation') return cms_content_translation($db,$id,$req['locale']);
            if ($mode==='append') {cms_content_history_append($db,$id);return true;}
            if ($mode==='finalize') {cms_content_finalize($db,$id);return true;}
            if ($mode==='media') {
                require_once DR.'/system/core/media-references.php';
                cms_media_owner_replace_inside($db,$req['module']??'@page',$req['scope']??'fixture',$req['record']??$id,$req['references'],$req['retain']??false);
                if (!empty($req['rollback'])) throw new DomainException('Fixture rollback.');
                return true;
            }
            if ($mode==='draft_base') {sps_editor_material_draft_base($db,sps_editor_draft_context($req['context']));return true;}
            if ($mode==='draft_bytes') return sps_editor_draft_other_bytes($db,DR.'/data/private/editor-drafts',$req['writes']);
            if ($mode==='validate') return cms_content_validate_values($db,$req['fields'],$req['values'],false,$id);
            if ($mode==='members') {cms_content_write_members($db,$id,$req['sets']);return true;}
            if ($mode==='write') {
                cms_content_write_values($db,'fixture',$id,$req['fields'],$req['values']);
                if (!empty($req['rollback'])) throw new DomainException('Fixture rollback.');
                return true;
            }
            throw new LogicException('Unknown test action.');
        });
        $result=['result'=>$out];
    } catch (DomainException|InvalidArgumentException|PDOException|SpsDraftConflictException $e) {$result=['rejected'=>true];}
    if ($db->inTransaction()) throw new LogicException('Transaction leaked.');
    echo json_encode($result+['queries'=>$db instanceof NativeWritePDO?$db->queries:[]],JSON_THROW_ON_ERROR)."\n";flush();
}
'''

# Use the actual installed schema including triggers and foreign keys.
fresh = runpy.run_path(str(ROOT/'tests/content-unified-chain.py'))
source = fresh['fresh'](fresh['target'])
with tempfile.TemporaryDirectory(prefix='cms-value-write-') as tmp:
    path = Path(tmp)/'fixture.sqlite3'
    db = sqlite3.connect(path,isolation_level=None)
    source.backup(db); source.close()
    db.row_factory=sqlite3.Row
    db.execute('PRAGMA foreign_keys=ON')
    db.execute('PRAGMA trusted_schema=OFF')
    for t in ('fixture','other'):
        db.execute('INSERT INTO core_content_types(type_key,title) VALUES(?,?)',(t,t))
    root='c-'+'a'*32; other='c-'+'b'*32; reply='c-'+'c'*32
    targets=['c-'+format(i,'032x') for i in range(1,802)]
    for params in [(root,'fixture'),(other,'other')]+[(i,'fixture') for i in targets]:
        insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,?,'Record','Text','en','published',0,1,1)",params)
    insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no) VALUES(?,'fixture','','Reply','en','published',0,1,1,?,1)",(reply,root))
    fields={f'f{i:03}':{'field_type':'text','target_type':None} for i in range(200)}
    fields.update({'links':{'field_type':'references','target_type':'fixture'},'link':{'field_type':'reference','target_type':'fixture'},'options':{'field_type':'choices','target_type':None,'options':{'one':{},'two':{}}},'number':{'field_type':'number','target_type':None}})
    for name,f in {**fields,'archived':{'field_type':'text','target_type':None}}.items():
        db.execute('INSERT INTO core_content_fields(type_key,field_key,title,field_type,target_type,archived) VALUES(\'fixture\',?,?,?,?,?)',(name,name,f['field_type'],f['target_type'],int(name=='archived')))
    db.executemany("INSERT INTO core_content_choice_options(type_key,field_key,option_key,title,position) VALUES('fixture','options',?,?,?)",[('one','One',0),('two','Two',1)])
    db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('fixture',?,'archived','Retain')",(root,))
    values={f'f{i:03}':f'Value {i}' for i in range(200)}
    values.update(links='\n'.join(targets[:20]),link=targets[0],options='one\ntwo',number='2.5')
    n=0
    def check(ok,label):
        global n
        assert ok,label
        n+=1
    def state():
        return [list(map(tuple,db.execute(f'SELECT * FROM {table} ORDER BY 1,2,3,4'))) for table in ('core_content_values','core_content_links','core_content_choice_values','core_content_value_translations')]
    cmd=['php','-d','error_reporting=-1','-r',PHP,str(ROOT)]
    if NATIVE: cmd.append(str(path))
    with subprocess.Popen(cmd,stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True) as proc:
        def call(mode,**kwargs):
            proc.stdin.write(json.dumps(dict(mode=mode,id=root,**kwargs))+'\n');proc.stdin.flush()
            queries=[]
            for line in proc.stdout:
                msg=json.loads(line)
                if 'result' in msg or 'rejected' in msg:
                    return msg,msg['queries'] if NATIVE else queries
                assert not NATIVE,msg
                try:
                    if 'transaction' in msg:
                        assert msg['transaction'] in ('BEGIN','COMMIT','ROLLBACK')
                        db.execute(msg['transaction']); rows=[]
                    else:
                        sql=msg['sql'];args=msg['args'];queries.append(sql)
                        check(len(args)<=800,'bounded bind count')
                        if sql.startswith("SELECT 'scalar' AS kind") or sql.startswith('SELECT entry_id,type_key FROM core_content_entries WHERE thread_id IS NULL AND entry_id IN'):
                            plans=[r[3] for r in db.execute('EXPLAIN QUERY PLAN '+sql,args)]
                            check(any('SEARCH core_content_' in plan for plan in plans) and not any('SCAN core_content_' in plan for plan in plans),'indexed lookups instead of full table scans')
                        rows=[dict(r) for r in db.execute(sql,args)]
                    response={'rows':rows}
                except sqlite3.Error:
                    response={'error':True}
                proc.stdin.write(json.dumps(response)+'\n');proc.stdin.flush()
            raise AssertionError(proc.stderr.read())
        try:
            result,q=call('validate',fields=fields,values=values)
            check(result.get('result')==values and len(q)==1,'twenty unique references validated with one query')
            result,q=call('write',fields=fields,values=values)
            check(result.get('result') is True and len(q)==5,'initial values use one read and four insert batches')
            print('204 active fields (200 text, one number, two relation fields, one choice field): initial write',len(q),'SQL statements')
            tr_fields={k:f for k,f in fields.items() if f['field_type']=='text'}
            tr_values={k:'Tr '+k for k in tr_fields}
            tr_system=dict(title='Titre',summary='',body='<p>Texte</p>')
            tr=dict(locale='fr',system=tr_system,fields=tr_fields,values=tr_values)
            result,q=call('translation',**tr)
            check(result.get('result') is True and len(q)==4,'200 translated fields grouped into one read and three writes')
            print('200 translated fields: initial',len(q),'SQL statements')
            result,q=call('read_translation',locale='fr')
            check(result['result']==dict(tr_system,values=tr_values) and len(q)==1,'complete translation projected in one query')
            result,q=call('translation',**tr)
            check(result.get('result') is True and len(q)==1,'unchanged translation fields and header do not write')
            print('200 unchanged translated fields:',len(q),'SQL statement (read only)')
            db.execute("INSERT INTO core_content_value_translations VALUES('fixture',?,'archived','fr','Archived translation')",(root,))
            changed_tr=dict(tr_values);del changed_tr['f003'];changed_tr['f004']='Changed'
            result,q=call('translation',**dict(tr,values=changed_tr))
            check(result.get('result') is True and len(q)==3,'one deletion and one update batched')
            check(db.execute("SELECT value FROM core_content_value_translations WHERE entry_id=? AND locale='fr' AND field_key='archived'",(root,)).fetchone()[0]=='Archived translation','archive untouched')
            result,_=call('translation',**dict(tr,values=tr_values,rollback=True))
            check(result.get('rejected'),'translation transaction rollback')
            result,_=call('read_translation',locale='fr')
            check(result['result']['values']==dict(changed_tr,archived='Archived translation'),'rolled back to exact saved translation')
            result,q=call('translation',**dict(tr,clear=True))
            check(result.get('result') is True and len(q)==1,'explicit language removal cascades once')
            result,q=call('read_translation',locale='fr')
            check(result['result']==dict(title='',summary='',body='',values=[]),'removed language returns empty model')
            result,q=call('translation',**dict(tr,values={},system=dict(title='',summary='',body='')))
            check(result.get('result') is True and len(q)==1 and db.execute("SELECT 1 FROM core_content_translations WHERE entry_id=? AND locale='fr'",(root,)).fetchone() is None,'empty absent language no write')
            # Keep archived translations when all active ones are removed, then clear explicitly.
            result,q=call('translation',**tr)
            db.execute("INSERT INTO core_content_value_translations VALUES('fixture',?,'archived','fr','Archived translation')",(root,))
            result,q=call('translation',**dict(tr,values={},system=dict(title='',summary='',body='')))
            check(result.get('result') is True and len(q)==3,'blank header plus removal of active values')
            result,_=call('read_translation',locale='fr')
            check(result['result']==dict(title='',summary='',body='',values={'archived':'Archived translation'}),'archived translation prevents removing language')
            result,_=call('translation',**dict(tr,clear=True))
            check(result.get('result') is True,'explicit cleanup')
            db.execute("INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'de','Titel')",(root,))
            db.execute("INSERT INTO core_content_value_translations VALUES('fixture',?,'f000','de','Übersetzung')",(root,))
            db.execute("INSERT INTO core_content_value_translations VALUES('fixture',?,'f002','de','Entfernen')",(root,))
            before=state()
            result,q=call('write',fields=fields,values=values)
            check(result.get('result') is True and len(q)==1 and state()==before,'unchanged fields require one read and zero writes')
            print('204 unchanged fields:',len(q),'SQL statement (read only)')
            invalid=dict(values,f001='Changed',link='c-'+'f'*32)
            result,_=call('write',fields=fields,values=invalid)
            check(result.get('rejected') and state()==before,'constraint failure rolls back prior scalar batches')
            changed=dict(values,f001='Changed',f002='',links='\n'.join(reversed(targets[:20])),options='two\none')
            result,q=call('write',fields=fields,values=changed,rollback=True)
            check(result.get('rejected') and state()==before,'rollback preserves all four stores')
            result,q=call('write',fields=fields,values=changed)
            check(result.get('result') is True and len(q)==7,'mixed update grouped into one read and six writes')
            print('Mixed update, deletion and reordered relations/options:',len(q),'SQL statements')
            check(db.execute("SELECT value FROM core_content_values WHERE entry_id=? AND field_key='f001'",(root,)).fetchone()[0]=='Changed','scalar update')
            check(db.execute("SELECT 1 FROM core_content_values WHERE entry_id=? AND field_key='f002'",(root,)).fetchone() is None,'scalar deletion')
            check(db.execute("SELECT value FROM core_content_value_translations WHERE entry_id=? AND field_key='f000'",(root,)).fetchone()[0]=='Übersetzung','unchanged translation')
            check(db.execute("SELECT 1 FROM core_content_value_translations WHERE entry_id=? AND field_key='f002'",(root,)).fetchone() is None,'translation of deleted scalar cascades')
            check(db.execute("SELECT value FROM core_content_values WHERE entry_id=? AND field_key='archived'",(root,)).fetchone()[0]=='Retain','archived value retained')
            check([r[0] for r in db.execute("SELECT target_id FROM core_content_links WHERE entry_id=? AND field_key='links' ORDER BY position",(root,))]==list(reversed(targets[:20])),'link ordering')
            check([r[0] for r in db.execute("SELECT option_key FROM core_content_choice_values WHERE entry_id=? AND field_key='options' ORDER BY position",(root,))]==['two','one'],'choice ordering')
            large=dict(changed,links='\n'.join(targets))
            result,q=call('validate',fields=fields,values=large)
            check(result.get('result')=={k:v for k,v in large.items() if v!=''} and len(q)==2,'801 distinct targets across batch boundary')
            result,q=call('write',fields=fields,values=large)
            check(result.get('result') is True and db.execute("SELECT count(*) FROM core_content_links WHERE entry_id=? AND field_key='links'",(root,)).fetchone()[0]==801,'all links persisted without truncation')
            for invalid in (root,other,reply,'c-'+'f'*32):
                result,_=call('validate',fields=fields,values=dict(values,link=invalid))
                check(result.get('rejected'),'self, wrong type, reply and absent target rejected')
            result,_=call('validate',fields=fields,values=dict(values,options='unknown'))
            check(result.get('rejected'),'unknown choice rejected')
            result,q=call('write',fields={},values={})
            check(result.get('result') is True and not q,'no fields no statements')
            groups=[f'group{i:03}' for i in range(805)]
            db.executemany("INSERT INTO core_content_sets(set_key,title,kind) VALUES(?,?,'catalog')",[(g,g) for g in groups])
            result,q=call('members',sets=groups[:801])
            check(result.get('result') is True and len(q)==4,'801 memberships in three bounded insert batches')
            result,q=call('members',sets=groups[:801])
            check(result.get('result') is True and len(q)==1,'unchanged memberships do not write')
            result,q=call('members',sets=groups[801:])
            check(result.get('result') is True and len(q)==4,'801 removals and four insertions grouped')
            check([r[0] for r in db.execute('SELECT set_key FROM core_content_members WHERE entry_id=? ORDER BY set_key',(root,))]==groups[801:],'membership update exact')
            print('801 initial group memberships: 4 SQL statements; unchanged: 1; full replacement with 4 groups: 4.')
            for rid,rev in ((root,1),(root,3),(root,8),(other,7)):
                db.execute("INSERT INTO core_history_snapshots(kind,subject,version,snapshot,created_at) VALUES('material',?,?,?,1)",(rid,rev,json.dumps({'entry':{'entry_id':rid,'revision':rev},'sets':[],'values':{},'translations':{}})))
            for revision,target,expected in ((8,1,1),(8,'previous',3),(3,'previous',1),(1,'previous',False),(8,7,7),(8,8,8)):
                result,q=call('history',revision=revision,target=target)
                pair=result['result'];check(len(q)==1 and pair['target']==expected,'single-statement comparison')
                check(pair['other'] is False if expected in (False,7) else json.loads(pair['other'])['entry']['revision']==expected,'same record, real predecessor, or absent target')
            # Use two unused revisions to measure the actual immutable history writer
            # and the integrated media/history finalizer with the same data.
            db.execute("UPDATE core_content_entries SET revision=20 WHERE entry_id=?",(root,))
            db.execute("UPDATE core_content_documents SET body=? WHERE subject=?",('<p><img src="/files/current.png"></p>',root))
            db.execute("UPDATE core_content_translations SET body=? WHERE entry_id=? AND locale='de'",('<a href="/files/translated.pdf">File</a>',root))
            db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type) VALUES('fixture','photo','Photo','image')")
            db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('fixture',?,'photo','/files/field.png')",(root,))
            db.execute("INSERT INTO core_media_claims(path) VALUES('/files/current.png'),('/files/translated.pdf'),('/files/field.png'),('/files/old.pdf')")
            db.executemany("INSERT INTO core_media_references(module_id,scope_key,record_key,field_key,path,public) VALUES('@content','catalog',?,?,?,1)",[(root,p,p) for p in ('/files/current.png','/files/translated.pdf','/files/field.png','/files/old.pdf')])
            result,q=call('append')
            check(result.get('result') is True and len(q)==5,'history capture: three reads, history insert and private event')
            check(q[-1].startswith('INSERT INTO core_operation_events('),'private receipt is the only additional statement')
            def revisions():
                return [tuple(r) for r in db.execute("SELECT revision,actor_id,detail_json FROM core_operation_events WHERE kind='document.material.finalized' AND subject=? ORDER BY event_id",(root,))]
            check(revisions()==[(20,None,'{}')],'one private system receipt for immutable history')
            print('Snapshot append:',len(q),'SQL statements (three reads, two inserts)')
            original=json.loads(db.execute("SELECT snapshot FROM core_history_snapshots WHERE kind='material' AND subject=? AND version=20",(root,)).fetchone()[0])
            check(original['sets']==groups[801:] and original['values']['archived']=='Retain' and original['values']['links']=='\n'.join(targets),'snapshot contains groups, archived values and complete ordered links')
            check(original['translations']['de']['values']['f000']=='Übersetzung' and original['translations']['de']['body']=='<a href="/files/translated.pdf">File</a>','snapshot contains translation fields and body')
            db.execute('UPDATE core_content_entries SET revision=21 WHERE entry_id=?',(root,))
            result,q=call('finalize')
            check(result.get('result') is True and len(q)==7,'combined media and history: four reads and three writes with one historical media demotion and private event')
            check(q[-1].startswith('INSERT INTO core_operation_events(') and revisions()==[(20,None,'{}'),(21,None,'{}')],'one additional private receipt for combined finalization')
            print('Combined media/history finalizer (one demotion):',len(q),'SQL statements (four reads, three writes)')
            snapshot=json.loads(db.execute("SELECT snapshot FROM core_history_snapshots WHERE kind='material' AND subject=? AND version=21",(root,)).fetchone()[0])
            check(snapshot==dict(original,entry=dict(original['entry'],revision=21)),'combined finalizer preserves exact snapshot')
            flags=dict(db.execute("SELECT path,public FROM core_media_references WHERE module_id='@content' AND record_key=?",(root,)))
            check(flags=={'/files/current.png':1,'/files/translated.pdf':1,'/files/field.png':1,'/files/old.pdf':0},'media references from live text, translation and fields; historical path private')
            # A duplicate revision fails the entire finalizer, including media writes.
            db.execute("UPDATE core_media_references SET public=1 WHERE record_key=? AND path='/files/old.pdf'",(root,))
            result,_=call('finalize')
            check(result.get('rejected') and db.execute("SELECT public FROM core_media_references WHERE record_key=? AND path='/files/old.pdf'",(root,)).fetchone()[0]==1 and revisions()==[(20,None,'{}'),(21,None,'{}')],'failed history insert rolls back media changes and adds no receipt')
            # Generic owner replacement: actual common writer, same reference set before/after.
            refs={f'f{i:03}':{'path':f'/files/batch/{i:03}.png','public':True} for i in range(200)}
            result,q=call('media',references=refs)
            check(result.get('result') is True and len(q)==4,'200 new references: one read, one claim batch, two reference batches')
            print('200 new media references:',len(q),'SQL statements')
            result,q=call('media',references=refs)
            check(result.get('result') is True and len(q)==1,'identical references read only')
            demoted={k:dict(v,public=False) for k,v in refs.items()}
            result,q=call('media',references=demoted)
            check(result.get('result') is True and len(q)==3,'200 existing paths change public flags, no claim writes')
            print('200 media visibility changes:',len(q),'SQL statements')
            result,q=call('media',references={},rollback=True)
            check(result.get('rejected') and db.execute("SELECT count(*) FROM core_media_references WHERE module_id='@page' AND scope_key='fixture'").fetchone()[0]==200,'batch delete rolls back')
            result,q=call('media',references={})
            check(result.get('result') is True and len(q)==2,'200 references removed with one read and one delete')
            print('200 media reference deletions:',len(q),'SQL statements')
            check(db.execute("SELECT count(*) FROM core_media_claims WHERE path LIKE '/files/batch/%'").fetchone()[0]==200,'claims retained')
            result,q=call('media',references=refs,retain=True)
            check(result.get('rejected') and not q,'historical retain option is content-only')
            many={f'f{i:03}':{'path':f'/files/many/{i:03}.png','public':True} for i in range(801)}
            result,q=call('media',references=many)
            check(result.get('result') is True and len(q)==10,'801 attachments processed without truncation (bounded batches)')
            result,q=call('media',references={'same':next(iter(many.values()))},scope='peer')
            check(result.get('result') is True and len(q)==3,'same path can have another independent owner')
            result,q=call('media',references={})
            check(result.get('result') is True and len(q)==3,'801 removals use two batches')
            check(db.execute("SELECT count(*) FROM core_media_references WHERE scope_key='peer'").fetchone()[0]==1,'another owner unaffected')
            # Stale/forged drafts can never pass the owner endpoint's live base check.
            schema=db.execute("SELECT revision FROM core_content_types WHERE type_key='fixture'").fetchone()[0]
            revision=db.execute('SELECT revision FROM core_content_entries WHERE entry_id=?',(root,)).fetchone()[0]
            context=dict(kind='material',mode='edit',id='fixture:'+root,base=f'{schema}:{revision}:0')
            result,q=call('draft_base',context=context)
            check(result.get('result') is True and len(q)==1,'live material draft base one indexed query')
            for bad in [dict(context,base=f'{schema}:{revision+1}:0'),dict(context,id='fixture:'+reply),dict(context,id='other:'+root),dict(context,id='missing:'+root),dict(context,base=f'{schema}:21:9')]:
                result,q=call('draft_base',context=bad)
                check(result.get('rejected') and len(q)==1,'reject changed source, type, reply or page binding')
            result,q=call('draft_base',context=dict(kind='material',mode='new',id='fixture:',base=f'{schema}:0:0'))
            check(result.get('result') is True and len(q)==1,'new material context uses current type')
            # Read quota in one query, exactly UTF-8 bytes and excluding replaced drafts.
            draftrows=[(format(i,'064x')+'.json',json.dumps({'body':'Пример'*i},ensure_ascii=False)) for i in range(1,201)]
            db.executemany("INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('drafts',?,'json',?,1)",draftrows)
            replaced=str(ROOT/'data/private/editor-drafts'/draftrows[0][0])
            result,q=call('draft_bytes',writes={replaced:'new'})
            check(result.get('result')==sum(len(v.encode()) for k,v in draftrows[1:]) and len(q)==1,'draft quota byte count and excluded replacement')
            print('200 existing draft sizes:',len(q),'SQL statement')
            check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'all constraints intact')
        finally:
            proc.stdin.close()
            assert proc.wait()==0,proc.stderr.read()
            assert not proc.stderr.read()
    print(f'PASS: {n} batch write, reference validation, rollback, history and query checks; {"native PDO" if NATIVE else "PHP/SQLite bridge"}, SQLite {sqlite3.sqlite_version}.')
