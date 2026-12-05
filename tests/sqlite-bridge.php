<?php
// Test-only adapter executes the real PHP SQL on a disposable Python SQLite
// connection. This is not a substitute for the native PDO acceptance gate.
class CmsFixtureStatement extends PDOStatement {
    private array $args=[],$rows=[];private int $changed=0;
    public function __construct(private string $sql) {}
    public function bindValue(string|int $param,mixed $value,int $type=PDO::PARAM_STR): bool {$this->args[$param]=$type===PDO::PARAM_LOB?['blob'=>base64_encode($value)]:$value;return true;}
    public function execute(?array $params=null): bool {
        ksort($this->args);$answer=CmsFixturePDO::response(['sql'=>$this->sql,'args'=>$params??array_values($this->args)]);$this->rows=array_map(static fn(array $r)=>array_map(static fn($v)=>is_array($v)&&isset($v['blob'])?base64_decode($v['blob'],true):$v,$r),$answer['rows']);$this->changed=$answer['changed']??0;return true;
    }
    public function rowCount(): int {return $this->changed;}
    public function getIterator(): Iterator {return new ArrayIterator($this->rows);}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {
        $row=array_shift($this->rows);return $row===null?false:($mode===PDO::FETCH_NUM?array_values($row):$row);
    }
    public function closeCursor(): bool {$this->rows=[];return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>array_values($r)[$args[0]??0],$this->rows):$this->rows;}
    public function fetchColumn(int $column=0): mixed {$row=$this->fetch();return $row===false?false:array_values($row)[$column];}
}
class CmsFixturePDO extends PDO {
    private bool $active=false;
    public function __construct() {}
    public function quote(string $string,int $type=PDO::PARAM_STR): string|false {return "'".str_replace("'","''",$string)."'";}
    public static function response(array $message): array {
        echo json_encode($message,JSON_THROW_ON_ERROR)."\n";flush();
        $answer=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
        if (isset($answer['error'])) throw new PDOException('Fixture SQL rejected.');
        return $answer;
    }
    public static function exchange(array $message): array {return self::response($message)['rows'];}
    public function prepare(string $query,array $options=[]): PDOStatement|false {return new CmsFixtureStatement($query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {$q=$this->prepare($query);$q->execute();return $q;}
    public function lastInsertId(?string $name=null): string|false {return (string)$this->query('SELECT last_insert_rowid()')->fetchColumn();}
    public function exec(string $statement): int|false {return self::response(['sql'=>$statement,'args'=>[]])['changed']??0;}
    public function inTransaction(): bool {return $this->active;}
    public function beginTransaction(): bool {self::exchange(['transaction'=>'BEGIN']);return $this->active=true;}
    public function commit(): bool {self::exchange(['transaction'=>'COMMIT']);$this->active=false;return true;}
    public function rollBack(): bool {self::exchange(['transaction'=>'ROLLBACK']);$this->active=false;return true;}
}
