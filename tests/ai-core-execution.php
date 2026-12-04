<?php
// Real gateway and journal, with an isolated PDO/policy/dispatcher fixture.
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);$root=sys_get_temp_dir().'/cms-ai-execution-'.bin2hex(random_bytes(12));
mkdir($root.'/system/ai',0700,true);mkdir($root.'/system/core',0700);mkdir($root.'/modules/ai-chat',0700,true);
register_shutdown_function(static function() use($root) {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)
        $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir($root);
});
foreach(['ai/core-api.php','ai/policy-format.php','core/operation-events.php'] as $file) copy($source.'/system/'.$file,$root.'/system/'.$file);
foreach(['ai/policy.php','ai/providers.php','ai/prompts.php','core/api.php','core/content-access.php','content-backup.php'] as $file) file_put_contents($root.'/system/'.$file,"<?php\n");
require $root.'/system/ai/policy-format.php';require $root.'/system/ai/core-api.php';
class FixtureDb extends PDO {
    public bool $active=false,$writer=false;
    function __construct() {}
    function inTransaction(): bool {return $this->active;}
    function exec(string $sql): int|false {if (!$this->active||$sql!=='UPDATE core_operation_events SET revision=revision WHERE 0') throw new LogicException('Unexpected fixture SQL.');$this->writer=true;return 0;}
}
class FixtureStatement extends PDOStatement {public function __construct() {}}
class CmsCoreApiContext {
    private function __construct(private string $origin,public readonly ?PDO $db=null) {}
    static function anonymous(string $origin): self {return new self($origin);}
    static function session(PDO $db,string $origin): self {return new self($origin,$db);}
    function origin(): string {if ($this->origin!=='https://example.test') throw new DomainException('Invalid origin.');return $this->origin;}
}
$db=new FixtureDb();$live=true;$session=7;$fail=false;$revoke=false;$events=[];$calls=0;$stamp=str_repeat('a',64);
$defs=['search.evidence'=>['version'=>1,'access'=>'public','effect'=>'read','ai_public'=>true,'description'=>'Public read','fields'=>['question'=>'string'],'required'=>['question'],'result'=>['sources'=>'array']]];
$defs['structures.catalog']=['version'=>1,'access'=>'account','effect'=>'read','ai_account'=>true,'description'=>'Account read','fields'=>[],'required'=>[],'result'=>['structures'=>'array']];
$GLOBALS['cms_host']=['origin'=>'https://example.test'];
function cms_ai_check_caller(string $module,string $file): void {global $root;if ($module!=='ai-chat'||!str_starts_with($file,$root.'/modules/ai-chat/')) throw new DomainException('Owner mismatch.');}
function cms_ai_assert_stamp(string $module,string $task,string $expected): void {global $live,$stamp;if (!$live||$module!=='ai-chat'||$task!=='private-chat'||$expected!==$stamp) throw new DomainException('Revoked.');}
function cms_module_package(string $id): array {$ops=['search.evidence'=>1,'structures.catalog'=>1];return ['api_operations'=>$ops,'capabilities'=>['ai'=>['tasks'=>['private-chat'=>['data'=>'private-own','operations'=>$ops]]]]];}
function cms_core_builtin_api_definitions(): array {return $GLOBALS['defs'];}
function cms_core_api_compile_read_job(array $nodes): array {if (!$nodes) throw new InvalidArgumentException('Empty graph.');return $nodes;}
function cms_db_exists(): bool {return true;}
function cms_db(): PDO {return $GLOBALS['db'];}
function cms_content_access_session_actor(PDO $db): ?int {return $GLOBALS['session'];}
function sps_backup_lock(bool $exclusive) {return fopen('php://temp','w+b');}
function cms_transaction(PDO $db,callable $fn): mixed {
    global $events;$before=$events;$db->active=true;$db->writer=false;
    try {return $fn($db);}catch(Throwable $e){$events=$before;throw $e;}finally{$db->active=false;$db->writer=false;}
}
function cms_query(PDO $db,string $sql,array $args=[]): PDOStatement {
    global $events;
    if (!$db->inTransaction()||!$db->writer||!str_starts_with($sql,'INSERT INTO core_operation_events(')) throw new LogicException('Unexpected fixture query.');
    $events[]=$args;return new FixtureStatement();
}
function cms_core_api_read_jobs(array $jobs,CmsCoreApiContext $context): array {
    global $db,$calls,$fail,$revoke,$live;
    if (!$db->inTransaction()||!$db->writer||$context->origin()!=='https://example.test') throw new LogicException('No guarded snapshot.');
    ++$calls;$id=array_key_first($jobs);$out=[];
    foreach($jobs[$id] as $name=>$node) {
        if ($node['operation']==='structures.catalog') {
            if ($context->db!==$db) throw new DomainException('Missing delegated session.');
            $out[$name]=['structures'=>[['title'=>'account '.$GLOBALS['session']]]];
        } else $out[$name]=['sources'=>[['title'=>'public result']]];
    }
    if ($revoke) $live=false;
    return $fail?['results'=>[],'failed'=>[$id=>new RuntimeException('private internal diagnostic')]]:['results'=>[$id=>$out],'failed'=>[]];
}
file_put_contents($root.'/modules/ai-chat/caller.php', '<?php return static fn($stamp,$requests,$guard,$actor,$scope=[])=>cms_ai_core_read("ai-chat","private-chat",$stamp,"https://example.test",$requests,$guard,$actor,$scope);');
$call=require $root.'/modules/ai-chat/caller.php';
$n=0;function ck(bool $ok): void {global $n;if (!$ok) throw new LogicException('AI execution check '.($n+1));++$n;}
function rejected(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException|LogicException $e){ck(true);return;}throw new RuntimeException('Expected execution rejection.');}
$guard=static function() use(&$live): void {if (!$live) throw new DomainException('Context revoked.');};
$requests=['lookup'=>['operation'=>'search.evidence','version'=>1,'input'=>['question'=>'private question']]];
$result=$call($stamp,$requests,$guard,7);
ck($calls===1&&$result['results']['lookup']['sources'][0]['title']==='public result');
ck(count($events)===1&&$events[0][0]==='ai.api.read.completed'&&$events[0][1]===7&&$events[0][2]==='ai-chat/private-chat/search.evidence/'.$result['execution_id']&&$events[0][3]===1);
ck(!str_contains(json_encode($events),'private question')&&!str_contains(json_encode($events),'public result'));
$session=8;rejected(fn()=>$call($stamp,$requests,$guard,7));ck($calls===1&&count($events)===1);$session=7;
$live=false;rejected(fn()=>$call($stamp,$requests,$guard,7));ck($calls===1&&count($events)===1);$live=true;
$revoke=true;rejected(fn()=>$call($stamp,$requests,$guard,7));ck($calls===2&&count($events)===1);$revoke=false;$live=true;
$fail=true;rejected(fn()=>$call($stamp,$requests,$guard,7));ck(count($events)===2&&$events[1][0]==='ai.api.read.failed'&&!str_contains(json_encode($events),'private internal diagnostic'));$fail=false;
rejected(fn()=>cms_ai_core_read('ai-chat','private-chat',$stamp,'https://example.test',$requests,$guard,7));
ck($calls===3&&!$db->inTransaction());
$delegated=['site'=>['operation'=>'structures.catalog','version'=>1,'input'=>[]]];
$before=$calls;rejected(fn()=>$call($stamp,$delegated,$guard,7));ck($calls===$before);
rejected(fn()=>$call($stamp,$delegated,$guard,null,['structures.catalog']));ck($calls===$before);
$GLOBALS['cms_host']['origin']='https://other.test';
rejected(fn()=>$call($stamp,$delegated,$guard,7,['structures.catalog']));ck($calls===$before);
$GLOBALS['cms_host']['origin']='https://example.test';
$session=8;rejected(fn()=>$call($stamp,$delegated,$guard,7,['structures.catalog']));ck($calls===$before);$session=7;
$result=$call($stamp,$delegated,$guard,7,['structures.catalog']);
ck($result['results']['site']['structures']===[['title'=>'account 7']]&&$calls===$before+1);
ck(end($events)[1]===7&&str_contains(end($events)[2],'/structures.catalog/'));
ck(!str_contains(json_encode($events),'account 7'));
$revoke=true;rejected(fn()=>$call($stamp,$delegated,$guard,7,['structures.catalog']));$revoke=false;$live=true;
ck(count($events)===3&&!$db->inTransaction());
echo "PASS: $n guarded AI API execution and audit receipt checks (PDO/policy/dispatcher fixture).\n";
