<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/paid-access.php';
$n=0;function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function denied(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException $e){ck(true,'rejected');return;}throw new RuntimeException('Invalid request accepted.');}
foreach(cms_paid_currencies() as $c=>$scale) foreach([1,10,101,PHP_INT_MAX] as $nMinor)
    ck(cms_paid_minor(cms_paid_money($nMinor,$c),$c)===$nMinor,'exact integer round trip');
ck(cms_paid_minor('0.01','RUB')===1&&cms_paid_minor('1.2','EUR')===120,'decimal padding');
ck(cms_paid_minor('10','JPY')===10&&cms_paid_minor('1.002','KWD')===1002,'currency precision');
foreach(['0','0.00','-1','1e2','1,50','01',' 1','1.001','92233720368547758.08',1.0,[],null] as $bad) denied(fn()=>cms_paid_minor($bad,'RUB'));
foreach(['1.0','0.1'] as $bad) denied(fn()=>cms_paid_minor($bad,'JPY'));
denied(fn()=>cms_paid_minor('1','XXX'));
$terms=['service_id'=>str_repeat('a',32),'revision'=>1,'title'=>'Consultation','currency'=>'RUB','amount_minor'=>12345,'access_mode'=>'once','duration_seconds'=>0,'units'=>1];
ck(cms_paid_terms($terms)===$terms,'canonical terms');
foreach([['access_mode'=>'timed','duration_seconds'=>3600,'units'=>0],['access_mode'=>'metered','units'=>3],['access_mode'=>'unlimited','units'=>0]] as $v) ck(cms_paid_terms(array_replace($terms,$v))['access_mode']===$v['access_mode'],'valid access mode');
foreach([['revision'=>0],['amount_minor'=>1.0],['amount_minor'=>0],['currency'=>'XXX'],['service_id'=>'../x'],['title'=>' '],['access_mode'=>'timed'],['units'=>2],['duration_seconds'=>-1],['secret'=>'x']] as $v) denied(fn()=>cms_paid_terms(array_replace($terms,$v)));
$o='https://example.test';$quote=cms_paid_quote_snapshot($terms,1,$o);$hash=cms_paid_quote_digest($quote);
ck(strlen($hash)===64&&cms_paid_quote_digest(array_reverse($quote,true))===$hash,'canonical digest');
foreach([['amount_minor'=>12346],['revision'=>2],['title'=>'Changed'],['currency'=>'EUR'],['access_mode'=>'metered','units'=>2]] as $v) ck(cms_paid_quote_digest(cms_paid_quote_snapshot(array_replace($terms,$v),1,$o))!==$hash,'terms bound');
ck(cms_paid_quote_digest(cms_paid_quote_snapshot($terms,2,$o))!==$hash,'actor bound');
ck(cms_paid_quote_digest(cms_paid_quote_snapshot($terms,1,'https://other.test'))!==$hash,'origin bound');
foreach(['http://example.test','https://EXAMPLE.test','https://example.test/path','https://u@example.test'] as $bad) denied(fn()=>cms_paid_quote_snapshot($terms,1,$bad));
denied(fn()=>cms_paid_quote_snapshot($terms,0,$o));
denied(fn()=>cms_paid_quote_digest($quote+['paid'=>true]));
class PaidFixturePDO extends PDO {public bool $active=false;public function __construct() {} public function inTransaction(): bool {return $this->active;}}
$db=new PaidFixturePDO();$calls=0;$authorize=static function(PDO $actual,int $actor,array $t,string $origin)use($db,$terms,$o,&$calls): bool {++$calls;return $actual===$db&&$actor===1&&$t===$terms&&$origin===$o;};
denied(fn()=>cms_paid_quote($db,$terms,1,$o,$authorize));ck($calls===0,'no call without snapshot');$db->active=true;
ck(cms_paid_quote($db,$terms,1,$o,$authorize)===$quote&&$calls===1,'explicit live authorization');
denied(fn()=>cms_paid_quote($db,$terms,2,$o,$authorize));denied(fn()=>cms_paid_quote($db,$terms,1,$o,static fn()=>1));
echo "PASS: $n shared paid terms, exact money, quote identity and authorization checks.\n";
