<?php
// SPDX-License-Identifier: MIT
// Internal component of the single portable data fixture.
trait CmsPortableDataStreams {
    // The production-shaped ZIP candidate uses one JSONL member per
    // persistent relation. The bounded raw JSON fixture remains a test
    // transport only; scalar and schema validation are shared.
    public function archiveContract(): array {
        if(!$this->completeExport) throw new DomainException('Complete logical composition required for a portable archive.');
        return $this->contract;
    }
    private function primaryKey(string $table,array $row): array {
        $spec=$this->contract['tables'][$table];$keys=[];
        foreach($this->plan->tables[$table]['primary'] as $column) {
            $i=array_search($column,array_keys($spec['columns']),true);
            if($i===false) throw new LogicException('Primary key is not a stored logical column.');
            $v=$row[$i];
            $keys[]=match($spec['columns'][$column]) {
                'integer'=>self::integer($v),
                'text','history-version'=>is_string($v)?$v:throw new DomainException('Missing text identity.'),
                default=>throw new DomainException('Unsupported portable ordering key.')
            };
        }
        if(!$keys) throw new LogicException('Portable ordering key unavailable.');
        return $keys;
    }
    private static function compareKeys(array $a,array $b): int {
        foreach($a as $i=>$v) {
            $r=is_int($v)?$v<=>$b[$i]:strcmp($v,$b[$i]);
            if($r!==0) return $r<=>0;
        }
        return 0;
    }
    private function primaryExpressions(string $table,string $engine): array {
        $expr=[];$collate=$engine==='sqlite'?' COLLATE BINARY':' COLLATE "C"';
        foreach($this->plan->tables[$table]['primary'] as $column) {
            $c=cms_pg_identifier($column);
            $expr[]=match($this->contract['tables'][$table]['columns'][$column]) {
                'integer'=>$c,
                'text'=>$c.$collate,
                'history-version'=>'CAST('.$c.' AS TEXT)'.$collate,
                default=>throw new DomainException('Unsupported portable ordering key.')
            };
        }
        return $expr;
    }
    // Keyset batches prevent PostgreSQL PDO from buffering a whole table.
    // Page size is a runner resource choice, not a row-count/site limit.
    private function orderedRowsInside(PDO $db,string $engine,string $table,int $pageRows): iterable {
        $spec=$this->contract['tables'][$table];
        $order=$this->primaryExpressions($table,$engine);
        $tuple=count($order)===1?$order[0]:'('.implode(',',$order).')';
        $params=count($order)===1?'?':'('.implode(',',array_fill(0,count($order),'?')).')';
        $select='SELECT '.implode(',',$this->selectColumns($spec,$engine)).' FROM '.self::relation($engine,$table);
        $last=null;
        do {
            $n=0;
            $sql=$select.($last===null?'':' WHERE '.$tuple.'>'.$params).' ORDER BY '.implode(',',$order).' LIMIT ?';
            $q=cms_query($db,$sql,[...($last??[]),$pageRows]);
            try {
                while(($raw=$q->fetch(PDO::FETCH_NUM))!==false) {
                    $row=$this->encodeRow($spec,$raw,$engine);$key=$this->primaryKey($table,$row);
                    if($last!==null&&self::compareKeys($last,$key)>=0)
                        throw new RuntimeException('Portable keyset order changed.');
                    $last=$key;++$n;yield $row;
                }
            } finally {$q->closeCursor();}
        } while($n===$pageRows);
    }
    // One bounded receipt scan serves export, pristine target comparison
    // and post-restore readback. With no sink it retains only table receipts.
    private function streamInventoryInside(PDO $db,string $engine,int $bytesBudget,int $pageRows,int $rowBudget,?callable $open=null): array {
        $this->archiveContract();
        if($bytesBudget<0||$pageRows<1||$rowBudget<1||$rowBudget>PHP_INT_MAX-2)
            throw new InvalidArgumentException('Invalid stream resource budget.');
        $this->requireQuiescent($db,$engine);
        cms_portable_verify_logical_inside($db,$this->plan);
        $sequences=$this->sequences($db,$engine);$tables=[];$remaining=$bytesBudget;
        foreach($this->contract['tables'] as $name=>$spec) {
            $member='portable/'.$name.'.jsonl';$out=null;
            $digest=new CmsFileDigest($remaining);$count=0;
            $next=$spec['identity']===null?null:(string)$this->nextId($db,$engine,$name,$spec['identity'],$sequences);
            try {
                if($open!==null) {
                    $out=$open($member);
                    if(!is_resource($out)) throw new RuntimeException('Portable member staging stream unavailable.');
                }
                foreach($this->orderedRowsInside($db,$engine,$name,$pageRows) as $row) {
                    $line=self::json($row);
                    if(strlen($line)>$rowBudget) throw new LengthException('Portable row exceeds runner memory budget.');
                    $this->validateWireRow($spec,$line,$next);
                    $line.="\n";$digest->add($line);
                    if($out!==null) cms_file_stream_write($out,$line);
                    ++$count;
                }
                if($out!==null&&(!fflush($out)||!fsync($out))) throw new RuntimeException('Portable member flush failed.');
            } finally {if(is_resource($out)) fclose($out);}
            $receipt=$digest->result();$remaining-=$receipt['bytes'];
            $tables[$name]=['member'=>$member,'count'=>$count,'next_id'=>$next]+$receipt;
        }
        // Verify actual file bytes across bounded native chunk pages.
        cms_workspace_verify_storage($db,$pageRows);
        return $tables;
    }
    // All streams belong to the same coherent source transaction. The
    // callback may only supply private staging streams; publication is
    // separate and happens after every member and source check succeeds.
    public function exportStreams(PDO $db,?array $reference,callable $open,int $bytesBudget,int $pageRows=16,int $rowBudget=PHP_INT_MAX-2,?CmsPortableSqliteSnapshot $snapshot=null): array {
        $contract=$this->archiveContract();
        return cms_rollback_snapshot($db,function(PDO $db) use($reference,$open,$bytesBudget,$pageRows,$rowBudget,$contract,$snapshot): array {
            if($snapshot===null) $engine=$this->guard($db,$reference);
            else {
                if($reference!==null) throw new DomainException('Unexpected PostgreSQL source receipt.');
                $snapshot->verifyInside($db,$this->plan);$engine='sqlite';
            }
            $tables=$this->streamInventoryInside($db,$engine,$bytesBudget,$pageRows,$rowBudget,$open);
            $files=[];foreach($tables as $t) $files[$t['member']]=$t['sha256'];
            return ['version'=>3,'kind'=>'portable-database-fixture','format'=>self::FORMAT,
                'order'=>'primary-key-v1','schema'=>CMS_DB_SCHEMA,'contract_sha256'=>$this->contractHash,
                'contract'=>$contract,'source'=>$engine,'tables'=>$tables,'files'=>$files];
        });
    }
    public function verifyStreamManifest(array $m): void {
        $contract=$this->archiveContract();
        if(array_keys($m)!==['version','kind','format','order','schema','contract_sha256','contract','source','tables','files']||
            $m['version']!==3||$m['kind']!=='portable-database-fixture'||$m['format']!==self::FORMAT||
            $m['order']!=='primary-key-v1'||$m['schema']!==CMS_DB_SCHEMA||$m['contract_sha256']!==$this->contractHash||
            $m['contract']!==$contract||!in_array($m['source'],['sqlite','postgresql'],true)||
            !is_array($m['tables'])||array_keys($m['tables'])!==array_keys($contract['tables'])||!is_array($m['files']))
            throw new DomainException('Portable archive contract mismatch.');
        $files=[];
        foreach($m['tables'] as $table=>$t) {
            $spec=$contract['tables'][$table];
            if(!is_array($t)||array_keys($t)!==['member','count','next_id','bytes','sha256']||
                $t['member']!=='portable/'.$table.'.jsonl'||!is_int($t['count'])||$t['count']<0||
                !is_int($t['bytes'])||$t['bytes']<0||($t['count']===0)!==($t['bytes']===0)||
                !is_string($t['sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$t['sha256']))
                throw new DomainException('Invalid portable archive member receipt.');
            $next=$t['next_id'];
            if($spec['identity']===null?$next!==null:(!is_string($next)||self::integer($next)<1))
                throw new DomainException('Invalid portable archive sequence floor.');
            $files[$t['member']]=$t['sha256'];
        }
        if($m['files']!==$files) throw new DomainException('Portable archive member inventory mismatch.');
    }
    // This verifier consumes a single member without holding its rows in
    // memory. The expected row budget is an explicit runner memory bound
    // for a single encoded row, not a cap on total backup bytes or records.
    private function streamRows(string $table,$stream,array $receipt,int $rowBudget): iterable {
        if(!isset($this->contract['tables'][$table])||!is_resource($stream)||$rowBudget<1||$rowBudget>PHP_INT_MAX-2)
            throw new InvalidArgumentException('Invalid portable row verification request.');
        $spec=$this->contract['tables'][$table];$last=null;$count=0;$digest=new CmsFileDigest($receipt['bytes']);
        while(($line=fgets($stream,$rowBudget+2))!==false) {
            if(strlen($line)>$rowBudget+1||!str_ends_with($line,"\n"))
                throw new DomainException('Incomplete or oversized portable row.');
            $digest->add($line);$row=$this->validateWireRow($spec,substr($line,0,-1),$receipt['next_id']);
            $key=$this->primaryKey($table,$row);
            if($last!==null&&self::compareKeys($last,$key)>=0) throw new DomainException('Duplicate or unordered portable primary key.');
            $last=$key;++$count;yield $row;
        }
        if(!feof($stream)||$count!==$receipt['count']) throw new DomainException('Portable row count mismatch.');
        $digest->verify($receipt['bytes'],$receipt['sha256']);
    }
    public function verifyStreamRows(string $table,$stream,array $receipt,int $rowBudget): void {
        foreach($this->streamRows($table,$stream,$receipt,$rowBudget) as $_) {}
    }
}
