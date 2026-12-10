<?php
// SPDX-License-Identifier: MIT
// Full-fidelity undo archive candidate for the existing offline fixture.
// It is NOT the sanitized portable transfer or live-site restore. The same
// signed full-state receipt authenticates every native row and sequence.
require_once __DIR__.'/update-state.php';
require_once dirname(__DIR__,2).'/content-backup.php';

final class CmsPostgresqlUpdateArchive {
    public const FORMAT='skybridge.cms.postgresql-update-archive/1';

    private static function member(string $table): string {
        cms_pg_identifier($table);return 'tables/'.$table.'.jsonl';
    }
    private static function budget(int $bytes,int $row,int $page): void {
        if($bytes<1||$row<1||$row>$bytes||$page<1||$page>4096||$row>intdiv(64*1024*1024,$page))
            throw new InvalidArgumentException('Invalid native archive resource budget.');
    }

    // Only the protected owner opens the closed source. Rows are streamed
    // and signed in one consistent native snapshot, before any mutation.
    public static function create(PDO $db,CmsPostgresqlSchemaPlan $plan,CmsPostgresqlSignedReceipt $baseline,
        CmsPostgresqlRoles $roles,array $context,string $operation,string $offerSha,string $publicKey,callable $signer,
        string $path,string $statePath,int $bytesBudget,int $rowBudget,int $pageRows=16): array {
        self::budget($bytesBudget,$rowBudget,$pageRows);
        $dir=cms_file_private_evidence_path($path,'zip');
        if($db->inTransaction()||cms_file_private_json_path($statePath)!==$dir||
            file_exists($path)||is_link($path)||file_exists($statePath)||is_link($statePath))
            throw new DomainException('New private update checkpoint required.');
        $stage=$dir.'/.pg-update-'.bin2hex(random_bytes(16));$mask=umask(0077);
        $zip=null;$open=false;$created=false;
        try {
            if(!mkdir($stage,0700)) throw new RuntimeException('Native checkpoint staging failed.');
            $created=true;
            if(!mkdir($stage.'/tables',0700)) throw new RuntimeException('Native checkpoint members unavailable.');
            $state=cms_rollback_snapshot($db,static fn(PDO $db)=>CmsPostgresqlUpdateState::sealInside(
                $db,$plan,$baseline,$roles,$context,$operation,$offerSha,$publicKey,$signer,
                $bytesBudget,$rowBudget,$pageRows,static fn(string $table)=>fopen($stage.'/'.self::member($table),'xb')));
            $tmp=$stage.'/checkpoint.zip';$zip=new ZipArchive();
            if($zip->open($tmp,ZipArchive::CREATE|ZipArchive::EXCL)!==true)
                throw new RuntimeException('Native checkpoint ZIP unavailable.');
            $open=true;
            foreach($state->payload['state']['tables'] as $table=>$entry) {
                $member=self::member($table);
                if(!$zip->addFile($stage.'/'.$member,$member)||
                    !$zip->setExternalAttributesName($member,ZipArchive::OPSYS_UNIX,0100600<<16))
                    throw new RuntimeException('Native checkpoint member failed.');
            }
            if(!$zip->addFromString('state.json',$state->bytes)||
                !$zip->setExternalAttributesName('state.json',ZipArchive::OPSYS_UNIX,0100600<<16)||
                !$zip->close()) throw new RuntimeException('Native checkpoint completion failed.');
            $open=false;if(!chmod($tmp,0600)) throw new RuntimeException('Unsafe native checkpoint mode.');
            $receipt=['format'=>self::FORMAT,'state_sha256'=>hash('sha256',$state->bytes)]+cms_file_measure_regular($tmp);
            self::withArchive($tmp,$receipt,$state,$bytesBudget,$rowBudget);
            // Reconfirm the original database after ZIP construction. A
            // backup is not authorized if the offline source changed.
            cms_rollback_snapshot($db,static fn(PDO $db)=>$state->assertInside($db,$plan,$baseline,$roles,$context,
                $operation,$offerSha,$bytesBudget,$rowBudget,$pageRows));
            $expected=['bytes'=>$receipt['bytes'],'sha256'=>$receipt['sha256']];
            cms_file_publish_private_staged($tmp,$path,$expected,'zip');
            // Publish the independent signed evidence last. A crash before
            // this point can leave an orphan ZIP, never a recovery grant.
            $state->persist($statePath);
            $loaded=CmsPostgresqlUpdateState::load($statePath,$publicKey,$plan,$baseline,$roles,$context,$operation,$offerSha);
            self::withArchive($path,$receipt,$loaded,$bytesBudget,$rowBudget);
            return $receipt;
        } finally {
            if($open&&$zip!==null) $zip->close();
            try {if($created) sps_backup_remove_tree($stage);}
            finally {umask($mask);}
        }
    }

    private static function rows(ZipArchive $zip,string $table,array $entry,int $rowBudget,?callable $consume=null): void {
        $in=$zip->getStream(self::member($table));
        if(!is_resource($in)) throw new RuntimeException('Native recovery member unavailable.');
        $hash=hash_init('sha256');$count=0;$bytes=0;$previous=null;
        try {
            while(($line=fgets($in,$rowBudget+2))!==false) {
                if(!str_ends_with($line,"\n")||strlen($line)>$rowBudget+1)
                    throw new DomainException('Incomplete or oversized native recovery row.');
                $wire=substr($line,0,-1);$length=strlen($wire);
                if($length<2||$wire[0]!=='{'||!str_ends_with($wire,'}')||str_contains($wire,"\r")||
                    ($previous!==null&&strcmp($previous,$wire)>0)||
                    $length>$entry['bytes']-$bytes||$count>=$entry['rows'])
                    throw new DomainException('Native recovery row inventory differs.');
                $previous=$wire;$bytes+=$length;++$count;
                hash_update($hash,$length.':');hash_update($hash,$wire);
                if($consume!==null) $consume($wire);
            }
            if(!feof($in)||$bytes!==$entry['bytes']||$count!==$entry['rows']||
                !hash_equals($entry['sha256'],hash_final($hash)))
                throw new DomainException('Signed native recovery rows differ.');
        } finally {fclose($in);}
    }

    // The independently retained journal supplies the ZIP digest; the
    // independently loaded signed state supplies the exact member inventory.
    private static function withArchive(string $path,array $receipt,CmsPostgresqlUpdateState $state,
        int $bytesBudget,int $rowBudget,?callable $consume=null): mixed {
        cms_file_private_evidence_path($path,'zip');
        self::budget($bytesBudget,$rowBudget,1);
        if(array_keys($receipt)!==['format','state_sha256','bytes','sha256']||$receipt['format']!==self::FORMAT||
            $receipt['state_sha256']!==hash('sha256',$state->bytes)||!is_int($receipt['bytes'])||$receipt['bytes']<1||
            !is_string($receipt['sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$receipt['sha256']))
            throw new DomainException('Independent native checkpoint receipt required.');
        $expected=['bytes'=>$receipt['bytes'],'sha256'=>$receipt['sha256']];
        // Bound the ZIP scan as well as each decompressed row. The explicit
        // runner budget is not a permanent site-size limit. Allow newline,
        // ZIP headers and the independently bounded signed receipt overhead.
        $overhead=2*CmsPostgresqlUpdateState::MAX_BYTES+1024*count($state->payload['state']['tables']);
        if($bytesBudget>intdiv(PHP_INT_MAX-$overhead,3)||$expected['bytes']>3*$bytesBudget+$overhead)
            throw new LengthException('Native recovery ZIP exceeds runner budget.');
        $stat=cms_file_regular_stat($path);
        if(!$stat||($stat['mode']&0077)!==0||$stat['size']!==$expected['bytes'])
            throw new DomainException('Unsafe native recovery ZIP.');
        $confirm=static function() use($path,$stat,$expected): void {
            $live=cms_file_regular_stat($path);
            if(!$live||($live['mode']&0077)!==0||cms_file_stat_identity($live)!==cms_file_stat_identity($stat)||
                cms_file_measure_regular($path,$expected['bytes'])!==$expected)
                throw new DomainException('Native recovery ZIP changed.');
        };
        $confirm();
        $want=['state.json'=>strlen($state->bytes)];$remaining=$bytesBudget;
        foreach($state->payload['state']['tables'] as $table=>$entry) {
            if($entry['bytes']>$remaining||$entry['rows']>PHP_INT_MAX-$entry['bytes'])
                throw new LengthException('Native recovery row budget exceeded.');
            $remaining-=$entry['bytes'];
            $want[self::member($table)]=$entry['bytes']+$entry['rows'];
        }
        $zip=new ZipArchive();
        if($zip->open($path,ZipArchive::RDONLY|ZipArchive::CHECKCONS)!==true)
            throw new RuntimeException('Native recovery ZIP cannot be opened.');
        try {
            if($zip->numFiles!==count($want)) throw new DomainException('Unexpected native recovery ZIP members.');
            $seen=[];
            for($i=0;$i<$zip->numFiles;++$i) {
                $info=$zip->statIndex($i);$name=$info['name']??null;
                if(!is_string($name)||isset($seen[$name])||!array_key_exists($name,$want)||
                    ($info['size']??null)!==$want[$name]||($info['encryption_method']??null)!==ZipArchive::EM_NONE||
                    !$zip->getExternalAttributesIndex($i,$system,$attributes)||$system!==ZipArchive::OPSYS_UNIX||
                    (($attributes>>16)&0177777)!==0100600)
                    throw new DomainException('Unexpected native recovery member identity.');
                $seen[$name]=true;
            }
            if($zip->getFromName('state.json',strlen($state->bytes))!==$state->bytes)
                throw new DomainException('Native ZIP signed state differs.');
            foreach($state->payload['state']['tables'] as $table=>$entry) self::rows($zip,$table,$entry,$rowBudget);
            $confirm();
            return $consume===null?true:$consume($zip,$confirm);
        } finally {$zip->close();}
    }

    private static function insertRows(PDO $db,ZipArchive $zip,CmsPostgresqlSchemaPlan $plan,
        CmsPostgresqlUpdateState $state,int $rowBudget): void {
        // Tables and types come solely from the already verified fresh
        // physical plan. Generated columns are recomputed by PostgreSQL.
        // JSON is bound as text and parsed into native SQL types; PHP never
        // decodes large numbers or bytea into a lossy representation.
        $columns=[];
        foreach($db->query("SELECT c.relname,a.attname,a.attgenerated,a.attidentity
            FROM pg_catalog.pg_attribute a JOIN pg_catalog.pg_class c ON c.oid=a.attrelid
            JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace
            WHERE n.nspname='cms_site' AND c.relkind='r' AND a.attnum>0 AND NOT a.attisdropped
            ORDER BY c.relname COLLATE \"C\",a.attnum") as $col) {
            if(!isset($plan->tables[$col['relname']])) throw new DomainException('Unowned native recovery relation.');
            if($col['attgenerated']==='') $columns[$col['relname']][]=cms_pg_identifier($col['attname']);
        }
        if(array_keys($columns)!==array_keys($plan->tables)) throw new DomainException('Native recovery relation inventory differs.');
        // Only a new schema created in this very transaction can reach
        // here. Remove its trusted initial seed rows, not existing site data.
        foreach(array_reverse(array_keys($plan->tables)) as $table)
            $db->exec('DELETE FROM cms_site.'.cms_pg_identifier($table));
        foreach($state->payload['state']['tables'] as $table=>$entry) {
            $relation='cms_site.'.cms_pg_identifier($table);$names=$columns[$table];
            $sql='INSERT INTO '.$relation.'('.implode(',',$names).') OVERRIDING SYSTEM VALUE SELECT '.
                implode(',',array_map(static fn(string $name)=>'r.'.$name,$names)).
                ' FROM pg_catalog.json_populate_record(NULL::'.$relation.',CAST(? AS json)) AS r';
            $query=$db->prepare($sql);
            self::rows($zip,$table,$entry,$rowBudget,static function(string $wire) use($query): void {
                if(!$query->execute([$wire])||$query->rowCount()!==1)
                    throw new RuntimeException('Native recovery row not inserted.');
                $query->closeCursor();
            });
        }
    }

    private static function sequences(PDO $db,CmsPostgresqlSchemaPlan $plan,CmsPostgresqlUpdateState $state): void {
        $actual=cms_pg_schema_sequences($db);$expected=$state->payload['state']['sequences'];
        if(array_column($actual,'name')!==array_keys($expected))
            throw new DomainException('Native recovery sequence inventory differs.');
        foreach($actual as $sequence) {
            $name=$sequence['name'];$value=$expected[$name];
            if(!isset($plan->tables[$sequence['relation']])||$sequence['deptype']!=='i'||
                $sequence['type']!=='bigint'||(int)$sequence['seqincrement']!==1||(int)$sequence['seqcache']!==1||
                $sequence['seqcycle']||$value['last_value']<(int)$sequence['seqmin']||$value['last_value']>(int)$sequence['seqmax'])
                throw new DomainException('Unsupported native recovery sequence.');
            $qualified='cms_site.'.cms_pg_identifier($name);
            $db->exec('ALTER SEQUENCE '.$qualified.' RESTART WITH '.$value['last_value']);
            // Recreate the raw is_called flag as well as the next floor.
            // These sequences were created in this same transaction. Any
            // failure rolls the entire new schema back, including nextval.
            if($value['is_called']&&(int)cms_query($db,'SELECT pg_catalog.nextval(CAST(? AS regclass))',[$qualified])->fetchColumn()!==$value['last_value'])
                throw new RuntimeException('Native recovery sequence state differs.');
        }
    }

    public static function restore(PDO $db,CmsPostgresqlSchemaPlan $plan,CmsPostgresqlSignedReceipt $baseline,
        CmsPostgresqlRoles $roles,array $context,string $operation,string $offerSha,string $publicKey,
        string $path,string $statePath,array $receipt,int $bytesBudget,int $rowBudget,int $pageRows=16): array {
        $state=CmsPostgresqlUpdateState::load($statePath,$publicKey,$plan,$baseline,$roles,$context,$operation,$offerSha);
        return self::restoreInto($db,$plan,$baseline,$roles,$context,$operation,$offerSha,$state,
            $path,$receipt,$bytesBudget,$rowBudget,$pageRows);
    }

    // Stage a second generation without touching the source. Its physical
    // reference is independently derived on that database and separately
    // signed for the candidate name; the archive stays source-bound.
    public static function restoreCandidate(PDO $db,CmsPostgresqlSchemaPlan $plan,
        CmsPostgresqlSignedReceipt $sourceBaseline,array $sourceContext,
        CmsPostgresqlSignedReceipt $candidateBaseline,array $candidateContext,
        CmsPostgresqlRoles $roles,string $operation,string $offerSha,string $publicKey,
        string $path,string $statePath,array $receipt,int $bytesBudget,int $rowBudget,int $pageRows=16): array {
        if($sourceContext['database']!=='cms_adapter_fixture'||
            $candidateContext!==array_replace($sourceContext,['database'=>'cms_adapter_fixture_candidate'])||
            $db->query('SELECT current_database()')->fetchColumn()!==$candidateContext['database']||
            $sourceBaseline->reference!==$candidateBaseline->reference)
            throw new DomainException('Independent candidate database and matching native baseline required.');
        $state=CmsPostgresqlUpdateState::load($statePath,$publicKey,$plan,$sourceBaseline,$roles,$sourceContext,$operation,$offerSha);
        return self::restoreInto($db,$plan,$candidateBaseline,$roles,$candidateContext,$operation,$offerSha,$state,
            $path,$receipt,$bytesBudget,$rowBudget,$pageRows);
    }

    private static function restoreInto(PDO $db,CmsPostgresqlSchemaPlan $plan,CmsPostgresqlSignedReceipt $baseline,
        CmsPostgresqlRoles $roles,array $context,string $operation,string $offerSha,CmsPostgresqlUpdateState $state,
        string $path,array $receipt,int $bytesBudget,int $rowBudget,int $pageRows): array {
        self::budget($bytesBudget,$rowBudget,$pageRows);
        if($db->inTransaction()) throw new LogicException('Idle native recovery target required.');
        return self::withArchive($path,$receipt,$state,$bytesBudget,$rowBudget,
            static fn(ZipArchive $zip,callable $confirm)=>cms_transaction($db,
                static function(PDO $db) use($zip,$confirm,$plan,$baseline,$roles,$context,$operation,$offerSha,$state,
                    $bytesBudget,$rowBudget,$pageRows): array {
                    cms_pg_fixture_exclusive_inside($db);
                    // Never drop or replace an existing database or schema.
                    if($db->query("SELECT 1 FROM pg_catalog.pg_namespace WHERE nspname='cms_site'")->fetchColumn()!==false)
                        throw new DomainException('Native recovery requires an absent target schema.');
                    $plan->applyFixtureInside($db,$roles);
                    $baseline->verifyInside($db,$plan,$roles,$context,false);
                    cms_pg_fixture_restore_rows_inside($db,$plan,$baseline->reference,
                        static fn()=>self::insertRows($db,$zip,$plan,$state,$rowBudget));
                    self::sequences($db,$plan,$state);
                    if(CmsPostgresqlUpdateState::captureInside($db,$plan,$baseline,$roles,$context,
                        $bytesBudget,$rowBudget,$pageRows)!==$state->payload['state'])
                        throw new DomainException('Restored generation differs from signed source state.');
                    $confirm();
                    return ['status'=>'RESTORED_FIXTURE_NOT_ADMITTED','state_sha256'=>hash('sha256',$state->bytes)];
                }));
    }
}
