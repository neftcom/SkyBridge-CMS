<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
require_once $root.'/system/core/db.php';
require_once $root.'/system/core/membership.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');$db->exec(file_get_contents(__DIR__.'/membership-transitions.sql'));}
$p=CmsMembershipStore::coreProject();$c=CmsMembershipStore::moduleRetained('mod_ai_chat__members','chat_id');$n=0;
function ck(bool $b,string $label): void {global $n;if (!$b) throw new LogicException($label);++$n;}
function denied(callable $fn,string $label): void {try {$fn();}catch(DomainException|InvalidArgumentException|LogicException|PDOException $e){ck(true,$label);return;}throw new LogicException($label);}
function row(PDO $db,string $table,string $group,int $actor): array|false {$col=$table==='core_project_members'?'group_id':'chat_id';return cms_query($db,"SELECT * FROM $table WHERE $col=? AND account_id=?",[$group,$actor])->fetch();}
$tx=fn(callable $f)=>cms_transaction($db,$f);
$pr=fn(string $g,int $a)=>row($db,'core_project_members',$g,$a);$cr=fn(string $g,int $a)=>row($db,'mod_ai_chat__members',$g,$a);
denied(fn()=>$p->changeInside($db,'a',1,'join'),'transaction required');
$tx(function() use($db,$p,$c,$pr,$cr) {
    ck($p->changeInside($db,'a',1,'join',now:1),'project join');
    ck($pr('a',1)['state']==='active','active');
    ck($pr('a',1)['joined_at']===1,'timestamp');
    ck($p->changeInside($db,'b',1,'join',now:2),'second group');
    ck($p->changeInside($db,'a',2,'invite',1),'invite');
    ck($pr('a',2)['state']==='invited'&&$pr('a',2)['joined_at']===null,'pending does not join');
    denied(fn()=>$p->changeInside($db,'a',2,'invite',1),'duplicate invitation');
    ck($pr('a',2)['revision']===1,'revision unchanged');
    ck($p->changeInside($db,'a',2,'accept',now:5),'accept');
    ck($pr('a',2)['state']==='active'&&$pr('a',2)['joined_at']===5&&$pr('a',2)['revision']===2,'accept CAS revision');
    denied(fn()=>$p->changeInside($db,'a',2,'accept'),'cannot accept twice');
    ck($p->changeInside($db,'a',2,'remove'),'remove');
    ck($pr('a',2)===false&&$pr('b',1)['state']==='active','isolation');
    ck($p->changeInside($db,'a',3,'invite',1),'third invite');
    ck($p->changeInside($db,'a',3,'decline')&&$pr('a',3)===false,'decline removes');
    ck($p->changeInside($db,'a',3,'invite',1),'invite again');
    ck($p->changeInside($db,'a',3,'leave')&&$pr('a',3)===false,'leave pending');
    ck(!$p->changeInside($db,'a',3,'forget'),'idempotent cleanup');
    denied(fn()=>$p->changeInside($db,'a',3,'reinvite',1),'project rejoin forbidden');
    denied(fn()=>$p->changeInside($db,'a',3,'invite',3),'self invite');
    ck($c->changeInside($db,'a',1,'join',role:'owner'),'chat owner');
    ck($cr('a',1)['role']==='owner','owner role');
    ck($c->changeInside($db,'a',2,'invite',1,10),'chat invite');
    ck($cr('a',2)['visible_after']===10&&$cr('a',2)['read_through']===10,'invitation watermark');
    ck($c->changeInside($db,'a',2,'invite',1,12),'repeat pending invite');
    ck($cr('a',2)['visible_after']===12,'refresh watermark');
    ck($c->changeInside($db,'a',2,'accept',cursor:15),'chat accept');
    ck($cr('a',2)['state']==='active'&&$cr('a',2)['visible_after']===15,'accept watermark');
    ck(!$c->changeInside($db,'a',2,'invite',1,99),'active invite no-op');
    ck($cr('a',2)['visible_after']===15,'active watermark stable');
    ck(!$c->changeInside($db,'a',1,'remove'),'owner protected');
    ck($c->changeInside($db,'a',2,'remove'),'chat remove');
    ck($cr('a',2)['state']==='left'&&$cr('a',2)['visible_after']===15,'left retained');
    ck($c->changeInside($db,'a',2,'reinvite',1,20),'chat reinvite');
    ck($cr('a',2)['state']==='invited'&&$cr('a',2)['visible_after']===20,'reinvite boundary');
    ck($c->changeInside($db,'a',2,'decline')&&$cr('a',2)['state']==='left','decline retained');
    ck($c->changeInside($db,'a',2,'rejoin',cursor:25),'direct rejoin');
    ck($cr('a',2)['read_through']===25&&$cr('a',2)['role']==='member','rejoin boundary');
    ck($c->changeInside($db,'a',2,'leave'),'leave');
    ck($c->changeInside($db,'b',2,'join',role:'owner'),'other chat');
    ck($cr('b',2)['role']==='owner'&&$cr('a',2)['state']==='left','chat isolation');
    denied(fn()=>$c->changeInside($db,'a',2,'forget'),'retained record protected');
    denied(fn()=>CmsMembershipStore::moduleRetained('core_project_members','group_id'),'core table guard');
    denied(fn()=>CmsMembershipStore::moduleRetained('mod_ai_chat__members','state'),'invalid scope');
});
$tx(function() use($db,$p,$c,$cr) {
    ck($c->activeOwner($db,'a')===1,'existing active owner');
    ck($c->changeInside($db,'a',2,'rejoin',cursor:30),'active candidate');
    ck(!$c->promoteOwnerInside($db,'a',2),'cannot replace active owner');
    ck($c->activeOwner($db,'a')===1,'existing owner preserved');
    $c->advanceReadInside($db,'a',2,45);$c->advanceReadInside($db,'a',2,41);
    ck($cr('a',2)['read_through']===45,'monotonic cursor');
    denied(fn()=>$c->advanceReadInside($db,'a',2,30),'pre-membership cursor denied');
    denied(fn()=>$c->advanceReadInside($db,'b',1,45),'other scope denied');
    denied(fn()=>$p->promoteOwnerInside($db,'a',1),'project owner cannot use chat policy');
    ck($c->promoteOwnerInside($db,'a',2,1),'explicit authorized replacement');
    ck($c->activeOwner($db,'a')===2&&$cr('a',1)['role']==='member','one owner');
    ck($c->changeInside($db,'a',2,'leave'),'owner leaves');
    ck($c->promoteOwnerInside($db,'a'),'automatic succession');
    ck($c->activeOwner($db,'a')===1&&$c->activeOwner($db,'b')===2,'successor scoped');
    denied(fn()=>$c->advanceReadInside($db,'a',2,46),'left cursor denied');
});
denied(fn()=>$tx(function()use($p,$db){$p->changeInside($db,'a',3,'invite',1);throw new DomainException('rollback');}),'rollback');
ck($pr('a',3)===false,'project rollback');
denied(fn()=>$tx(function()use($c,$db){$c->changeInside($db,'a',2,'rejoin',cursor:31);throw new DomainException('rollback');}),'chat rollback');
ck($cr('a',2)['state']==='left'&&$cr('a',2)['visible_after']===30,'chat rollback state and cursor');
ck($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n membership transition and isolation checks.\n";
