<?php
if (PHP_SAPI!=='cli') exit;
// Test request-cache isolation independently of installed SQLite drivers.
class PolicyFixture extends PDO {
    public array $committed=['rss'=>'1'];
    public ?array $pending=null;
    public int $reads=0;
    public function __construct() {}
    public function beginTransaction(): bool {$this->pending=$this->committed;return true;}
    public function inTransaction(): bool {return $this->pending!==null;}
    public function commit(): bool {$this->committed=$this->pending;$this->pending=null;return true;}
    public function rollBack(): bool {$this->pending=null;return true;}
}
function cms_query(PDO $db,string $sql,array $args=[]): object {
    if (!$db instanceof PolicyFixture||$sql!=="SELECT payload FROM core_records WHERE space='core' AND record_key='structure-functions.json'"||$args)
        throw new LogicException('Unexpected fixture query.');
    ++$db->reads;
    return new class(json_encode($db->pending??$db->committed,JSON_THROW_ON_ERROR)) {
        public function __construct(private string $value) {}
        public function fetchColumn(): string {return $this->value;}
    };
}
require $argv[1]??dirname(__DIR__).'/system/core/function-policy.php';
$n=0;function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$a=new PolicyFixture();$b=new PolicyFixture();$b->committed=['rss'=>'0'];
ck(cms_function_policy($a)===['rss'=>'1']&&$a->reads===1,'first read');
ck(cms_function_policy($a)===['rss'=>'1']&&$a->reads===1,'read cache');
ck(cms_function_policy($b)===['rss'=>'0']&&$b->reads===1,'separate database');
$a->beginTransaction();$a->pending=['rss'=>'deny'];
ck(cms_function_policy($a)===['rss'=>'deny'],'fresh transaction read without refresh flag');
ck(!cms_function_effective('rss','1',true,cms_function_policy($a,true)),'explicit override cannot bypass transactional deny');
$a->rollBack();
ck(cms_function_policy($a)===['rss'=>'1'],'rollback cannot publish provisional policy');
ck(cms_function_policy($b)===['rss'=>'0']&&$b->reads===1,'other connection cache unaffected');
$a->beginTransaction();$a->pending=['rss'=>'deny'];
ck(cms_function_policy($a,true)===['rss'=>'deny'],'provisional read before commit');
$a->commit();
ck(cms_function_policy($a)===['rss'=>'deny'],'commit visible on next read');
$a->committed=['rss'=>'auto'];
ck(cms_function_policy($a,true)===['rss'=>'auto'],'explicit refresh observes new value');
$a->beginTransaction();$a->pending=[];
ck(cms_function_policy($a)===[],'empty transactional policy');
$a->rollBack();
ck(cms_function_policy($a)===['rss'=>'auto'],'empty rollback cannot clear saved policy');
echo "PASS: $n policy cache, commit, rollback and connection-isolation checks (PDO fixture).\n";
