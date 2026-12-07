<?php
// SPDX-License-Identifier: MIT
// Internal component of the single portable data fixture.
trait CmsPortableDataCheckpoint {
    private function snapshot(PDO $db,string $engine,int $budget): array {
        $this->requireQuiescent($db,$engine);
        if($this->completeExport) cms_portable_verify_logical_inside($db,$this->plan);
        $remaining=$budget;$tables=[];$sequences=$this->sequences($db,$engine);
        foreach($this->contract['tables'] as $name=>$spec) {
            $columns=$this->selectColumns($spec,$engine);
            $q=$db->query('SELECT '.implode(',',$columns).' FROM '.self::relation($engine,$name));$rows=[];
            try {
                while(($raw=$q->fetch(PDO::FETCH_NUM))!==false) {
                    $line=self::json($this->encodeRow($spec,$raw,$engine));$remaining-=strlen($line);
                    if($remaining<0) throw new LengthException('Fixture transfer memory budget exceeded.');
                    $rows[]=$line;
                }
            } finally {$q->closeCursor();}
            sort($rows,SORT_STRING);
            $next=$spec['identity']===null?null:(string)$this->nextId($db,$engine,$name,$spec['identity'],$sequences);
            $tables[$name]=['count'=>count($rows),'sha256'=>self::digest($rows),'next_id'=>$next,'rows'=>$rows];
        }
        // The existing file service verifies the physical byte sequence,
        // length and SHA-256, independently of the portable row checksums.
        if($this->completeExport) cms_workspace_verify_storage($db);
        else {
            $wanted=[];
            foreach($db->query('SELECT sha256,bytes FROM '.self::relation($engine,'core_file_payloads')) as $r)
                $wanted[$r['sha256']]=self::integer($r['bytes']);
            cms_file_record_payloads_verify($db,$wanted);
        }
        return $tables;
    }
    // Explicit qualification resource budget, not a site/file size limit.
    // The full production format must support streaming and disk staging.
    public function export(PDO $db,?array $reference,int $budget): string {
        if($budget<1) throw new InvalidArgumentException('Positive fixture budget required.');
        return cms_rollback_snapshot($db,function(PDO $db) use($reference,$budget): string {
            $engine=$this->guard($db,$reference);
            $body=['format'=>self::FORMAT,'contract_sha256'=>$this->contractHash,'contract'=>$this->contract,
                'source'=>$engine,'tables'=>$this->snapshot($db,$engine,$budget)];
            $wire=self::json(['sha256'=>self::digest($body),'body'=>$body]);
            if(strlen($wire)>$budget) throw new LengthException('Fixture transfer memory budget exceeded.');
            return $wire;
        });
    }
    // Persist the source snapshot before attempting an independent target
    // restore. The returned receipt is kept by the trusted caller, not
    // inferred from an untrusted file. Fixture only; no live cutover.
    public function checkpoint(PDO $db,?array $reference,string $path,int $budget): array {
        $wire=$this->export($db,$reference,$budget);
        $this->preflight($wire,$budget);
        $receipt=['format'=>self::FORMAT,'contract_sha256'=>$this->contractHash]+cms_file_publish_private_json($path,$wire);
        $this->readCheckpoint($path,$receipt,$budget);
        return $receipt;
    }
    private function readCheckpoint(string $path,array $receipt,int $budget): string {
        if(array_keys($receipt)!==['format','contract_sha256','bytes','sha256']||
            $receipt['format']!==self::FORMAT||$receipt['contract_sha256']!==$this->contractHash||
            !is_int($receipt['bytes'])||!is_string($receipt['sha256']))
            throw new DomainException('Wrong portable checkpoint receipt.');
        return cms_file_read_private_json($path,$receipt['bytes'],$receipt['sha256'],$budget);
    }
    public function restoreCheckpoint(PDO $db,?array $reference,string $path,array $receipt,int $budget): array {
        return $this->restoreVerified($db,$reference,$this->readCheckpoint($path,$receipt,$budget),$budget);
    }
    private function preflight(string $wire,int $budget): array {
        if($budget<1||strlen($wire)>$budget) throw new LengthException('Fixture transfer memory budget exceeded.');
        $e=json_decode($wire,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($e)||array_keys($e)!==['sha256','body']||self::json($e)!==$wire||
            !is_array($body=$e['body'])||!is_string($e['sha256'])||!hash_equals(self::digest($body),$e['sha256'])||
            array_keys($body)!==['format','contract_sha256','contract','source','tables']||
            $body['format']!==self::FORMAT||$body['contract_sha256']!==$this->contractHash||
            $body['contract']!==$this->contract||!in_array($body['source'],['sqlite','postgresql'],true)||
            !is_array($body['tables'])||array_keys($body['tables'])!==array_keys($this->contract['tables']))
            throw new DomainException('Invalid portable data envelope or composition.');
        foreach($this->contract['tables'] as $name=>$spec) {
            $t=$body['tables'][$name];
            if(!is_array($t)||array_keys($t)!==['count','sha256','next_id','rows']||
                !is_array($t['rows'])||!array_is_list($t['rows'])||$t['count']!==count($t['rows'])||
                !is_string($t['sha256'])||!hash_equals(self::digest($t['rows']),$t['sha256']))
                throw new DomainException('Invalid portable table receipt.');
            $next=$t['next_id'];
            if($spec['identity']===null?$next!==null:(!is_string($next)||self::integer($next)<1))
                throw new DomainException('Invalid portable identity floor.');
            $previous=null;
            foreach($t['rows'] as $line) {
                if(!is_string($line)||($previous!==null&&strcmp($previous,$line)>=0))
                    throw new DomainException('Unordered or duplicate portable row.');
                $this->validateWireRow($spec,$line,$next);
                $previous=$line;
            }
        }
        return $body['tables'];
    }
    // Untrusted raw archive data never authorizes bypass of write-time
    // triggers. Full reconstruction requires a source checkpoint with an
    // independently retained receipt, not a self-resealed JSON envelope.
    public function restore(PDO $db,?array $reference,string $wire,int $budget): array {
        if($this->completeExport) throw new DomainException('Complete logical restore requires an independently verified checkpoint.');
        return $this->restoreVerified($db,$reference,$wire,$budget);
    }
}
