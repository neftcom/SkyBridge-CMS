<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/db.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec(<<<'SQL'
CREATE TABLE core_rate_events (
 scope TEXT NOT NULL,
 actor TEXT NOT NULL,
 bucket INTEGER NOT NULL,
 count INTEGER NOT NULL CHECK(count>0),
 PRIMARY KEY(scope,actor,bucket)
) STRICT;
SQL);
$n=0;function ck($v): void {global $n;if (!$v) throw new LogicException('Rate check '.($n+1));++$n;}
$reserve=static fn($scope,$actor,$limit,$at)=>cms_transaction($db,static fn(PDO $db)=>cms_rate_reserve_inside($db,$scope,$actor,$limit,60,$at));
for($i=0;$i<5;$i++) ck($reserve('form-1','a',5,120));
ck(!$reserve('form-1','a',5,121));
ck($reserve('form-2','a',5,121)&&$reserve('form-1','b',5,121));
ck($reserve('form-1','a',5,180));
for($i=0;$i<200;$i++) ck($reserve('form-1','all',200,180));
ck(!$reserve('form-1','all',200,181)&&$reserve('form-1','all',200,240));
try {cms_rate_reserve_inside($db,'x','y',1,60,240);throw new LogicException('Transaction not required');}
catch(LogicException $ex) {ck($ex->getMessage()==='Rate transaction required.');}
echo "PASS: $n shared form rate checks.\n";
