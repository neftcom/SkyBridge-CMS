<?php
// Test-only adapter: execute generated read SQL against a Python SQLite fixture.
// This does not bypass the production PDO/SQLite version gate.
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/content-query.php';
class LocationFixturePDO extends PDO {
    public function __construct() {}
    public function prepare(string $query,array $options=[]): PDOStatement|false {return new LocationFixtureStatement($query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false {$q=$this->prepare($query);$q->execute();return $q;}
}
class LocationFixtureStatement extends PDOStatement {
    private array $args=[],$rows=[];
    public function __construct(private string $sql) {}
    public function bindValue(string|int $param,mixed $value,int $type=PDO::PARAM_STR): bool {$this->args[$param]=$value;return true;}
    public function execute(?array $params=null): bool {
        ksort($this->args);echo json_encode(['sql'=>$this->sql,'args'=>array_values($this->args)],JSON_THROW_ON_ERROR)."\n";flush();
        $this->rows=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);return true;
    }
    public function getIterator(): Iterator {return new ArrayIterator($this->rows);}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {return array_shift($this->rows)??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>array_values($r)[$args[0]??0],$this->rows):$this->rows;}
    public function fetchColumn(int $column=0): mixed {$row=$this->fetch();return $row===false?false:array_values($row)[$column];}
}
$request=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
$GLOBALS['cms_host']=['primary'=>$request['host']==='','origin'=>$request['host']];
try {
    $db=new LocationFixturePDO();
    $out=match($request['mode']) {
        'scope'=>cms_content_selection_scope($request['args'][0]),
        'location'=>cms_content_public_locations($db,...$request['args']),
        'single'=>cms_content_public_location($db,...$request['args']),
        default=>throw new InvalidArgumentException('Unknown test operation.')
    };
    echo json_encode(['result'=>$out],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n";
} catch(InvalidArgumentException $e) {echo json_encode(['rejected'=>true],JSON_THROW_ON_ERROR)."\n";}
