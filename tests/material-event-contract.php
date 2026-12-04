<?php
if (PHP_SAPI!=='cli') exit;
$root=sys_get_temp_dir().'/cms-event-contract-'.bin2hex(random_bytes(12));
if (!mkdir($root,0700)) throw new RuntimeException('Cannot create event fixture.');
register_shutdown_function(static function() use($root) {
    foreach(glob($root.'/*.php') as $path) unlink($path);
    rmdir($root);
});
copy(dirname(__DIR__).'/system/core/operation-events.php',$root.'/operation-events.php');
file_put_contents($root.'/content-query.php','<?php function cms_content_has_public_placement(PDO $db,string $id): bool {++$GLOBALS["reads"];return $GLOBALS["visible"];}');
require $root.'/operation-events.php';
class EventContractPDO extends PDO {
    public bool $active=false;
    public function __construct() {}
    public function inTransaction(): bool {return $this->active;}
}
class EventContractStatement extends PDOStatement {
    public function __construct() {}
}
function cms_query(PDO $db,string $sql,array $args=[]): PDOStatement {
    if (!str_contains($sql,"SELECT 'public.catalog.changed',NULL,'catalog'")||count($args)!==1||!is_int($args[0]))
        throw new LogicException('Unexpected event write.');
    ++$GLOBALS['events'];return new EventContractStatement();
}
$n=0;function ck(bool $ok): void {global $n;if (!$ok) throw new LogicException('Material event contract check '.($n+1));++$n;}
$db=new EventContractPDO();$id='c-'.str_repeat('a',32);
$GLOBALS['events']=$GLOBALS['reads']=0;$GLOBALS['visible']=true;
try {cms_core_event_public_material_changed($db,$id,false);throw new RuntimeException('Non-transactional event accepted.');}
catch(LogicException $e) {ck($GLOBALS['events']===0&&$GLOBALS['reads']===0);}
$db->active=true;
foreach([[false,false,0,1],[false,true,1,1],[true,false,1,0],[true,true,1,0]] as [$before,$after,$events,$reads]) {
    $GLOBALS['events']=$GLOBALS['reads']=0;$GLOBALS['visible']=$after;
    cms_core_event_public_material_changed($db,$id,$before);
    ck($GLOBALS['events']===$events);ck($GLOBALS['reads']===$reads);
}
echo "PASS: $n material event boundary checks (fixture projection).\n";
