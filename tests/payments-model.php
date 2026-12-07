<?php
// Native PDO fixture plus optional test-only SQL bridge. The authorization
// callback is a fixture; actual placement and session acceptance is separate.
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
require_once $root.'/system/core/db.php';
require_once $root.'/system/core/module-store.php';
require_once $root.'/modules/payments/model.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {
    $db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF;CREATE TABLE core_accounts(id INTEGER PRIMARY KEY) STRICT;CREATE TABLE core_records(revision INTEGER NOT NULL) STRICT');
    $db->exec(file_get_contents($root.'/modules/payments/schema.sql'));
}
$n=0;function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function denied(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException|PDOException $e){ck(true,'rejected');return;}throw new RuntimeException('Invalid request accepted.');}
$db->exec('INSERT INTO core_accounts VALUES(1),(2),(3)');
$o='https://example.test';$other='https://other.test';$enabled=true;
$auth=static function(PDO $db,int $actor,string $origin)use(&$enabled,$o,$other): bool {return $enabled&&in_array($actor,[1,2],true)&&in_array($origin,[$o,$other],true);};
$tx=static fn(callable $f)=>cms_transaction($db,$f);
$post=['service_id'=>'','revision'=>'0','title'=>'Fixture service','currency'=>'RUB','amount'=>'12.34','access_mode'=>'once','duration_seconds'=>'0','units'=>'1'];
denied(fn()=>mod_payments__save_tariff($db,$o,$post,10));
$id=$tx(fn()=>mod_payments__save_tariff($db,$o,$post,10));$row=mod_payments__service($db,$o,$id);
ck($row['state']==='draft'&&(int)$row['revision']===1&&(int)$row['amount_minor']===1234,'new tariff draft exact price');
ck($tx(fn()=>mod_payments__catalog($db,$o,1,10,1,$auth))['total']===0,'draft hidden');
denied(fn()=>$tx(fn()=>mod_payments__tariff_state($db,$o,$id,2,'available',11)));
$tx(fn()=>mod_payments__tariff_state($db,$o,$id,1,'available',11));
$cat=$tx(fn()=>mod_payments__catalog($db,$o,1,10,1,$auth));$t=$cat['items'][0];
ck($cat['total']===1&&$t['price']==='12.34'&&(int)$t['revision']===2,'published revision');
ck($tx(fn()=>mod_payments__catalog($db,$other,1,10,1,$auth))['total']===0,'origin catalogue isolated');
$req=['service_id'=>$id,'revision'=>'2','request_key'=>str_repeat('a',32),'quote_sha256'=>$t['quote_sha256'],'confirm'=>'1'];
foreach([['confirm'=>'0'],['quote_sha256'=>str_repeat('0',64)],['revision'=>'1'],['request_key'=>'bad']] as $v) denied(fn()=>$tx(fn()=>mod_payments__create_order($db,$o,1,array_replace($req,$v),$auth,12)));
denied(fn()=>$tx(fn()=>mod_payments__create_order($db,$other,1,$req,$auth,12)));
denied(fn()=>$tx(fn()=>mod_payments__create_order($db,$o,2,$req,$auth,12)));
denied(fn()=>$tx(fn()=>mod_payments__create_order($db,$o,3,$req,$auth,12)));
$order=$tx(fn()=>mod_payments__create_order($db,$o,1,$req+['amount'=>'0.01','state'=>'paid'], $auth,12));
ck($tx(fn()=>mod_payments__create_order($db,$o,1,$req,$auth,13))===$order,'idempotent confirmed order');
$own=$tx(fn()=>mod_payments__orders($db,$o,1,1,1,$auth));
ck($own['total']===1&&$own['items'][0]['state']==='unpaid'&&$own['items'][0]['price']==='12.34','server price and unpaid state');
ck($tx(fn()=>mod_payments__orders($db,$o,1,20,2,$auth))['total']===0,'other account cannot read');
ck($tx(fn()=>mod_payments__orders($db,$other,1,20,1,$auth))['total']===0,'other origin cannot read');
$edit=array_replace($post,['service_id'=>$id,'revision'=>'2','amount'=>'99.99']);$tx(fn()=>mod_payments__save_tariff($db,$o,$edit,14));
ck($tx(fn()=>mod_payments__catalog($db,$o,1,20,1,$auth))['total']===0,'edit withdraws old offer');
denied(fn()=>$tx(fn()=>mod_payments__save_tariff($db,$o,$edit,14)));
$tx(fn()=>mod_payments__tariff_state($db,$o,$id,3,'available',15));
denied(fn()=>$tx(fn()=>mod_payments__create_order($db,$o,1,array_replace($req,['request_key'=>str_repeat('b',32)]),$auth,16)));
ck($tx(fn()=>mod_payments__create_order($db,$o,1,$req,$auth,16))===$order,'existing receipt survives price change');
$cur=$tx(fn()=>mod_payments__catalog($db,$o,1,10,1,$auth))['items'][0];
denied(fn()=>$tx(fn()=>mod_payments__create_order($db,$o,1,array_replace($req,['revision'=>'4','quote_sha256'=>$cur['quote_sha256']]),$auth,16)));
$next=$tx(fn()=>mod_payments__create_order($db,$o,1,array_replace($req,['revision'=>'4','quote_sha256'=>$cur['quote_sha256'],'request_key'=>str_repeat('b',32)]),$auth,17));
ck($next!==$order&&$tx(fn()=>mod_payments__orders($db,$o,1,1,1,$auth))['pages']===2,'bounded own order pages');
ck($tx(fn()=>mod_payments__orders($db,$o,2,1,1,$auth))['items'][0]['price']==='12.34','old price snapshot retained');
denied(fn()=>$tx(fn()=>mod_payments__cancel_order($db,$o,2,$order,$auth,18)));
denied(fn()=>$tx(fn()=>mod_payments__cancel_order($db,$other,1,$order,$auth,18)));
$enabled=false;denied(fn()=>$tx(fn()=>mod_payments__create_order($db,$o,1,$req,$auth,18)));denied(fn()=>$tx(fn()=>mod_payments__orders($db,$o,1,20,1,$auth)));$enabled=true;
$tx(fn()=>mod_payments__cancel_order($db,$o,1,$order,$auth,18));$tx(fn()=>mod_payments__cancel_order($db,$o,1,$order,$auth,19));
ck(cms_query($db,'SELECT cancelled_at FROM mod_payments__orders WHERE order_id=?',[$order])->fetchColumn()===18,'cancel idempotent');
foreach(["UPDATE mod_payments__orders SET amount_minor=1 WHERE order_id=?","UPDATE mod_payments__orders SET state='paid' WHERE order_id=?","UPDATE mod_payments__orders SET state='unpaid',cancelled_at=NULL WHERE order_id=?","UPDATE mod_payments__orders SET account_id=2 WHERE order_id=?"] as $sql) denied(fn()=>cms_query($db,$sql,[$order]));
$db->exec('DELETE FROM core_accounts WHERE id=1');
ck(cms_query($db,'SELECT account_id FROM mod_payments__orders WHERE order_id=?',[$order])->fetchColumn()===null,'account removal detaches retained order');
ck($tx(fn()=>mod_payments__orders($db,$o,1,20,1,$auth))['total']===0,'detached history not customer-visible');
ck(mod_payments__orders($db,$o,1,20)['total']===2,'owner history retained');
ck($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys valid');
echo "PASS: $n payment tariff, quote, order, isolation, replay and cancellation checks.\n";
