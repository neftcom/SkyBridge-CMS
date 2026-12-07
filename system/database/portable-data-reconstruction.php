<?php
// SPDX-License-Identifier: MIT
// Internal component of the single portable data fixture.
trait CmsPortableDataReconstruction {
    private function pristineInside(PDO $db,string $engine,int $budget,?int $pageRows=null,int $rowBudget=PHP_INT_MAX-2): array {
        // Compare seed content AND identity floors against a fresh trusted
        // reference; no merge or overwrite of a previously used database.
        $fresh=$this->plan->sqliteFixture();
        $baseline=cms_rollback_snapshot($fresh,function(PDO $fresh) use($budget,$pageRows,$rowBudget): array {
            $this->plan->verifySqliteInside($fresh);
            return $pageRows===null?$this->snapshot($fresh,'sqlite',$budget):
                $this->streamInventoryInside($fresh,'sqlite',PHP_INT_MAX,$pageRows,$rowBudget);
        });
        $actual=$pageRows===null?$this->snapshot($db,$engine,$budget):
            $this->streamInventoryInside($db,$engine,(int)array_sum(array_column($baseline,'bytes')),$pageRows,$rowBudget);
        if($actual!==$baseline) throw new DomainException('Complete restore requires a pristine target fixture.');
        foreach($this->plan->tables as $name=>$spec) {
            if(in_array($spec['mode'],['credentials','schema-receipt','rebuildable'],true)&&
                $db->query('SELECT 1 FROM '.self::relation($engine,$name).' LIMIT 1')->fetchColumn()!==false)
                throw new DomainException('Target contains credentials, lifecycle receipts or derived projections.');
        }
        if($engine==='postgresql'&&$db->query('SELECT scope_key,generation FROM cms_site.core_write_scopes ORDER BY scope_key')->fetchAll()!==[
            ['scope_key'=>'legacy','generation'=>0]])
            throw new DomainException('Target write guard is not pristine.');
        $seed=[];
        foreach($baseline as $name=>$table) if($table['count']!==0) $seed[]=$name;
        return $seed;
    }
    private function requireEmptyProjections(PDO $db,string $engine): void {
        foreach($this->plan->tables as $name=>$spec) if($spec['mode']==='rebuildable'&&
            $db->query('SELECT 1 FROM '.self::relation($engine,$name).' LIMIT 1')->fetchColumn()!==false)
            throw new RuntimeException('Restored projection must be rebuilt from canonical rows.');
    }
    private function rawRows(array $table): iterable {
        foreach($table['rows'] as $line) yield json_decode($line,true,8,JSON_THROW_ON_ERROR);
    }
    private function insertRowsInside(PDO $db,string $engine,array $tables,?callable $read=null): void {
        foreach($this->contract['tables'] as $name=>$spec) {
            $columns=[];$values=[];$relation=self::relation($engine,$name);
            foreach($spec['columns'] as $column=>$kind) {
                $columns[]=cms_pg_identifier($column);
                $values[]=$kind==='bytes'?($engine==='sqlite'?'unhex(?)':"decode(?,'hex')"):'?';
            }
            $sql='INSERT INTO '.$relation.'('.implode(',',$columns).') VALUES('.implode(',',$values).')';
            $rows=$read===null?$this->rawRows($tables[$name]):$read($name,$tables[$name]);
            foreach($rows as $row) {
                $args=[];$i=0;
                foreach($spec['columns'] as $kind) {
                    $raw=$row[$i++];
                    if($kind==='history-version') {
                        $v=self::historyVersion($row[0],$raw,'wire');
                        $args[]=$engine==='sqlite'&&in_array($row[0],['material','translation'],true)?self::integer($v):$v;
                    } else $args[]=self::cell($raw,$kind,true);
                }
                if(cms_query($db,$sql,$args)->rowCount()!==1) throw new RuntimeException('Portable row not inserted.');
            }
        }
    }
    private function reseedInside(PDO $db,string $engine,?array $reference,array $tables): void {
        $floors=[];$seq=$this->sequences($db,$engine);
        foreach($this->contract['tables'] as $name=>$spec) {
            if($spec['identity']===null) continue;
            $source=self::integer($tables[$name]['next_id']);
            $current=$this->nextId($db,$engine,$name,$spec['identity'],$seq);
            $next=max($source,$current);
            if($engine==='postgresql') {$floors[$seq[$name]]=$next;continue;}
            $q=cms_query($db,'UPDATE main.sqlite_sequence SET seq=? WHERE name=?',[$next-1,$name]);
            if($q->rowCount()===0) cms_query($db,'INSERT INTO main.sqlite_sequence(name,seq) VALUES(?,?)',[$name,$next-1]);
        }
        if($engine==='postgresql') {
            cms_pg_fixture_reseed_inside($db,$this->physical,$reference,$floors);
            $db->exec('SET CONSTRAINTS ALL IMMEDIATE');
        } else cms_db_integrity($db,true);
    }
    // The full archive is preflighted against a separately retained
    // receipt. Each member is verified again during insertion and read
    // back from the target in bounded keyset pages before commit.
    public function restoreArchive(PDO $db,?array $reference,string $path,array $receipt,int $bytesBudget,int $rowBudget,int $pageRows=16): array {
        $this->archiveContract();
        if($db->inTransaction()||$bytesBudget<0||$rowBudget<1||$rowBudget>PHP_INT_MAX-2||$pageRows<1)
            throw new InvalidArgumentException('Invalid portable restore resource or transaction boundary.');
        require_once __DIR__.'/portable-archive.php';
        $archive=new CmsPortableArchiveFixture($this);
        return $archive->withVerifiedInput($path,$receipt,$bytesBudget,$rowBudget,
            function(ZipArchive $zip,array $manifest,callable $confirm) use($db,$reference,$bytesBudget,$rowBudget,$pageRows): array {
                $tables=$manifest['tables'];
                return cms_transaction($db,function(PDO $db) use($reference,$zip,$tables,$bytesBudget,$rowBudget,$pageRows,$confirm): array {
                    $engine=$this->guard($db,$reference);
                    $seed=$this->pristineInside($db,$engine,$bytesBudget,$pageRows,$rowBudget);
                    $read=function(string $table,array $t) use($zip,$rowBudget): iterable {
                        $in=$zip->getStream($t['member']);
                        if(!$in) throw new RuntimeException('Portable restore member unavailable.');
                        try {yield from $this->streamRows($table,$in,$t,$rowBudget);}
                        finally {fclose($in);}
                    };
                    CmsPortableRestoreStage::loadInside($db,$this->plan,$reference,$seed,
                        fn()=>$this->insertRowsInside($db,$engine,$tables,$read));
                    $this->requireEmptyProjections($db,$engine);
                    $this->reseedInside($db,$engine,$reference,$tables);
                    $actual=$this->streamInventoryInside($db,$engine,$bytesBudget,$pageRows,$rowBudget);
                    // Both engines use precisely the same canonical ordered
                    // bytes and durable identity floors in the current schema.
                    if($actual!==$tables) throw new RuntimeException('Portable streamed restore readback mismatch.');
                    $this->guard($db,$reference);
                    require_once __DIR__.'/portable-lifecycle.php';
                    CmsPortableLifecycleFixture::rebuildInside($db,$this->plan,$reference,time());
                    // A change to the pinned archive before finalization is
                    // a transaction failure, never an accepted partial load.
                    $confirm();
                    return $actual;
                });
            });
    }
    // Own one transaction from pristine-state validation through row writes,
    // reviewed DDL reconstruction, counter restoration and exact readback.
    // An exception cannot leave a partial restore or altered trigger/FK
    // definition committed. The source checkpoint remains untouched.
    private function restoreVerified(PDO $db,?array $reference,string $wire,int $budget): array {
        $tables=$this->preflight($wire,$budget);
        return cms_transaction($db,function(PDO $db) use($reference,$tables,$budget): array {
            $engine=$this->guard($db,$reference);
            if($this->completeExport) {
                $seed=$this->pristineInside($db,$engine,$budget);
                CmsPortableRestoreStage::loadInside($db,$this->plan,$reference,$seed,
                    fn()=>$this->insertRowsInside($db,$engine,$tables));
            } else {
                foreach($this->contract['tables'] as $name=>$spec) {
                    $relation=self::relation($engine,$name);
                    if($db->query("SELECT 1 FROM $relation LIMIT 1")->fetchColumn()!==false)
                        throw new DomainException('Portable target relation is not empty.');
                }
                $this->insertRowsInside($db,$engine,$tables);
            }
            $this->requireEmptyProjections($db,$engine);
            $this->reseedInside($db,$engine,$reference,$tables);
            $after=$this->snapshot($db,$engine,$budget);$receipt=[];
            foreach($tables as $name=>$before) {
                $actual=$after[$name];
                if($actual['rows']!==$before['rows']||$actual['sha256']!==$before['sha256']||
                    ($before['next_id']!==null&&self::integer($actual['next_id'])<self::integer($before['next_id'])))
                    throw new RuntimeException('Portable restore readback mismatch.');
                unset($actual['rows']);$receipt[$name]=$actual;
            }
            // Recheck the independently derived exact reference after every
            // operation, including the transactional sequence restart.
            $this->guard($db,$reference);
            return $receipt;
        });
    }
}
