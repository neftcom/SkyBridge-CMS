<?php
// SPDX-License-Identifier: MIT
// Full-fidelity update-state evidence, not the sanitized portable transfer.
// Only the existing offline PostgreSQL qualification fixture is admitted.
// Evidence contains row digests, counts, sequence states and schema identity,
// not the recoverable contents themselves or credentials.
require_once __DIR__.'/receipt.php';
require_once __DIR__.'/recovery.php';

final class CmsPostgresqlUpdateState {
    public const DOMAIN="SkyBridge PostgreSQL update before-state v1\n";
    public const MAX_BYTES=2097152;

    private function __construct(public readonly array $payload,public readonly string $bytes) {}
    public function __serialize(): array {throw new LogicException('Use verified update evidence.');}
    public function __unserialize(array $value): void {throw new LogicException('Use verified update evidence.');}

    private static function hex($value,int $length): bool {
        return is_string($value)&&strlen($value)===$length&&preg_match('/^[a-f0-9]+$/D',$value)===1;
    }

    // The operation ID and offer digest come from the protected common update
    // transaction; never select the plan, site or trust key from the receipt.
    public static function context(CmsPostgresqlSchemaPlan $plan,CmsPostgresqlSignedReceipt $baseline,
        CmsPostgresqlRoles $roles,array $baselineContext,string $operation,string $offerSha): array {
        if(!self::hex($operation,32)||!self::hex($offerSha,64)||
            $baselineContext!==CmsPostgresqlSignedReceipt::context(
                $baselineContext['site_id']??'',$baselineContext['database']??'',$roles)||
            $baseline->reference['plan_sha256']!==$plan->sha256||
            $baseline->reference['logical_schema']!==$plan->version)
            throw new DomainException('Independent update-state context required.');
        return ['format'=>1,'purpose'=>'offline-update-before-state','backend'=>'postgresql',
            'site_id'=>$baselineContext['site_id'],'database'=>$baselineContext['database'],
            'roles'=>$roles->identity(),'operation_id'=>$operation,'offer_sha256'=>$offerSha,
            'logical_schema'=>$plan->version,'plan_sha256'=>$plan->sha256,
            'schema_sha256'=>$baseline->reference['schema_sha256'],
            'baseline_sha256'=>hash('sha256',$baseline->bytes)];
    }

    private static function tableNames(CmsPostgresqlSchemaPlan $plan): array {
        $names=array_keys($plan->tables);sort($names,SORT_STRING);return $names;
    }

    private static function stateShape(array $state,CmsPostgresqlSchemaPlan $plan): void {
        if(array_keys($state)!==['tables','sequences']||!is_array($state['tables'])||
            array_keys($state['tables'])!==self::tableNames($plan)||!is_array($state['sequences']))
            throw new DomainException('Incomplete full-state inventory.');
        foreach($state['tables'] as $entry) {
            if(!is_array($entry)||array_keys($entry)!==['rows','bytes','sha256']||
                !is_int($entry['rows'])||$entry['rows']<0||!is_int($entry['bytes'])||$entry['bytes']<0||
                !self::hex($entry['sha256'],64)||($entry['rows']===0)!==($entry['bytes']===0))
                throw new DomainException('Invalid table state receipt.');
        }
        $names=array_keys($state['sequences']);$sorted=$names;sort($sorted,SORT_STRING);
        if($names!==$sorted) throw new DomainException('Noncanonical sequence inventory.');
        foreach($state['sequences'] as $name=>$entry) {
            cms_pg_identifier($name);
            if(!is_array($entry)||array_keys($entry)!==['last_value','is_called']||
                !is_int($entry['last_value'])||$entry['last_value']<1||!is_bool($entry['is_called']))
                throw new DomainException('Invalid sequence state receipt.');
        }
    }

    private static function tableInside(PDO $db,string $name,int &$remaining,int $rowBudget,int $pageRows,$out=null): array {
        // The signed schema determines SQL types and column order. Native
        // row JSON is hashed as bytes, not decoded into floating-point values.
        // C-collation order of the complete row preserves duplicates. Bound
        // every fetched row before sending it to the PHP client, and use a
        // server cursor so total record count is not a PHP memory limit.
        $relation='cms_site.'.cms_pg_identifier($name);
        $db->exec("DECLARE cms_update_state_rows NO SCROLL CURSOR FOR
            SELECT CASE WHEN octet_length(wire)<=$rowBudget THEN wire ELSE NULL END AS wire
            FROM (SELECT pg_catalog.row_to_json(t)::text AS wire FROM $relation AS t) AS rows
            ORDER BY wire COLLATE \"C\"");
        $hash=hash_init('sha256');$count=0;$bytes=0;$failure=false;
        try {
            while(true) {
                $page=$db->query('FETCH FORWARD '.$pageRows.' FROM cms_update_state_rows');
                $read=0;
                try {
                    while(($row=$page->fetch(PDO::FETCH_ASSOC))!==false) {
                        $wire=$row['wire']??null;
                        if(!is_string($wire)||strlen($wire)>$rowBudget||$wire==='')
                            throw new LengthException('Update-state row exceeds qualification budget.');
                        $length=strlen($wire);
                        if($length>$remaining||$count===PHP_INT_MAX)
                            throw new LengthException('Update-state scan exceeds qualification budget.');
                        $remaining-=$length;$bytes+=$length;++$count;++$read;
                        hash_update($hash,$length.':');hash_update($hash,$wire);
                        if($out!==null) cms_file_stream_write($out,$wire."\n");
                    }
                } finally {$page->closeCursor();}
                if($read<$pageRows) break;
            }
        } catch(Throwable $e) {$failure=true;throw $e;}
        finally {
            try {$db->exec('CLOSE cms_update_state_rows');}
            catch(Throwable $close) {if(!$failure) throw $close;}
        }
        return ['rows'=>$count,'bytes'=>$bytes,'sha256'=>hash_final($hash)];
    }

    // Full owned-table verification includes local sessions, credentials,
    // pending operations, metadata, generated fields and write scopes.
    // It is intentionally not the cross-backend portable export policy.
    public static function captureInside(PDO $db,CmsPostgresqlSchemaPlan $plan,
        CmsPostgresqlSignedReceipt $baseline,CmsPostgresqlRoles $roles,array $baselineContext,
        int $bytesBudget,int $rowBudget,int $pageRows=16,?callable $open=null): array {
        if($bytesBudget<1||$rowBudget<1||$rowBudget>$bytesBudget||$pageRows<1||$pageRows>4096||
            $rowBudget>intdiv(64*1024*1024,$pageRows))
            throw new InvalidArgumentException('Invalid state scan resource budget.');
        cms_pg_fixture_exclusive_inside($db);
        $baseline->verifyInside($db,$plan,$roles,$baselineContext,false);
        $db->exec("SET LOCAL bytea_output TO hex; SET LOCAL TimeZone TO 'UTC';
            SET LOCAL DateStyle TO 'ISO, YMD'; SET LOCAL extra_float_digits TO 3;
            SET LOCAL row_security TO off");
        $remaining=$bytesBudget;$tables=[];
        foreach(self::tableNames($plan) as $name) {
            $out=$open===null?null:$open($name);
            if($open!==null&&!is_resource($out)) throw new RuntimeException('Private update member stream required.');
            try {
                $tables[$name]=self::tableInside($db,$name,$remaining,$rowBudget,$pageRows,$out);
                if($out!==null&&(!fflush($out)||!fsync($out)))
                    throw new RuntimeException('Update member sync failed.');
            } finally {if(is_resource($out)) fclose($out);}
        }
        $sequences=[];
        foreach(cms_pg_schema_sequences($db) as $sequence) {
            if(!isset($plan->tables[$sequence['relation']])||$sequence['deptype']!=='i')
                throw new DomainException('Unowned update-state sequence.');
            $name=$sequence['name'];$sql='SELECT last_value,is_called FROM cms_site.'.cms_pg_identifier($name);
            $state=$db->query($sql)->fetch(PDO::FETCH_ASSOC);
            if(!$state||!is_int($state['last_value'])||!is_bool($state['is_called']))
                throw new RuntimeException('Unexpected native sequence state.');
            $sequences[$name]=['last_value'=>$state['last_value'],'is_called'=>$state['is_called']];
        }
        ksort($sequences,SORT_STRING);
        cms_pg_fixture_exclusive_inside($db);
        $baseline->verifyInside($db,$plan,$roles,$baselineContext,false);
        $state=['tables'=>$tables,'sequences'=>$sequences];self::stateShape($state,$plan);
        return $state;
    }

    public static function verify(string $wire,string $publicKey,CmsPostgresqlSchemaPlan $plan,
        CmsPostgresqlSignedReceipt $baseline,CmsPostgresqlRoles $roles,array $baselineContext,
        string $operation,string $offerSha): self {
        $context=self::context($plan,$baseline,$roles,$baselineContext,$operation,$offerSha);
        $payload=CmsSignedEvidence::verify($wire,$publicKey,self::DOMAIN,self::MAX_BYTES);
        if(array_keys($payload)!==[...array_keys($context),'state']||
            array_diff_key($payload,['state'=>true])!==$context||!is_array($payload['state']))
            throw new DomainException('Update-state evidence context differs.');
        self::stateShape($payload['state'],$plan);
        return new self($payload,$wire);
    }

    // The operator owns the private transaction directory. The receipt is
    // immutable and independent of the DB it describes.
    public function persist(string $path): array {
        return cms_file_publish_private_json($path,$this->bytes);
    }

    public static function load(string $path,string $publicKey,CmsPostgresqlSchemaPlan $plan,
        CmsPostgresqlSignedReceipt $baseline,CmsPostgresqlRoles $roles,array $baselineContext,
        string $operation,string $offerSha): self {
        cms_file_private_json_path($path);
        return self::verify(CmsSignedEvidence::read($path,self::MAX_BYTES),$publicKey,$plan,
            $baseline,$roles,$baselineContext,$operation,$offerSha);
    }

    public static function sealInside(PDO $db,CmsPostgresqlSchemaPlan $plan,
        CmsPostgresqlSignedReceipt $baseline,CmsPostgresqlRoles $roles,array $baselineContext,
        string $operation,string $offerSha,string $publicKey,callable $signer,
        int $bytesBudget,int $rowBudget,int $pageRows=16,?callable $open=null): self {
        $context=self::context($plan,$baseline,$roles,$baselineContext,$operation,$offerSha);
        $state=self::captureInside($db,$plan,$baseline,$roles,$baselineContext,$bytesBudget,$rowBudget,$pageRows,$open);
        $wire=CmsSignedEvidence::seal($context+['state'=>$state],self::DOMAIN,$publicKey,$signer,self::MAX_BYTES);
        $verified=self::verify($wire,$publicKey,$plan,$baseline,$roles,$baselineContext,$operation,$offerSha);
        // Keep the exclusive transaction across the external signing step.
        // A signer cannot return a valid before-state for changed rows.
        $verified->assertInside($db,$plan,$baseline,$roles,$baselineContext,$operation,$offerSha,
            $bytesBudget,$rowBudget,$pageRows);
        return $verified;
    }

    public function assertInside(PDO $db,CmsPostgresqlSchemaPlan $plan,
        CmsPostgresqlSignedReceipt $baseline,CmsPostgresqlRoles $roles,array $baselineContext,
        string $operation,string $offerSha,int $bytesBudget,int $rowBudget,int $pageRows=16): void {
        $context=self::context($plan,$baseline,$roles,$baselineContext,$operation,$offerSha);
        if(array_diff_key($this->payload,['state'=>true])!==$context||
            self::captureInside($db,$plan,$baseline,$roles,$baselineContext,$bytesBudget,$rowBudget,$pageRows)!==$this->payload['state'])
            throw new DomainException('Recovered PostgreSQL state differs from protected before-state.');
    }
}
