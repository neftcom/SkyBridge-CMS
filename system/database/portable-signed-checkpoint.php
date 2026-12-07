<?php
// SPDX-License-Identifier: MIT
// Authenticated portable database checkpoint. A separate operator supplies
// the expected deployment/operation context and signing authority. No site
// configuration or archive can select its own trust key or migration plan.
require_once __DIR__.'/signed-evidence.php';
require_once __DIR__.'/portable-archive.php';

final class CmsPortableSignedCheckpoint {
    public const DOMAIN="SkyBridge portable database checkpoint v1\n";
    public const MAX_BYTES=262144;
    private function __construct(public readonly array $payload,public readonly string $bytes) {}
    public function __serialize(): array {throw new LogicException('Use the verified checkpoint envelope.');}
    public function __unserialize(array $data): void {throw new LogicException('Checkpoint envelope cannot be unserialized.');}

    private static function hex($value,int $length): bool {
        return is_string($value)&&strlen($value)===$length&&ctype_xdigit($value)&&strtolower($value)===$value;
    }
    public static function context(CmsPortableDataFixture $data,string $site,string $checkpoint,string $operationPlan,string $source,string $target): array {
        if(!self::hex($site,32)||!self::hex($checkpoint,32)||!self::hex($operationPlan,64)||
            !in_array($source,['sqlite','postgresql'],true)||!in_array($target,['sqlite','postgresql'],true))
            throw new InvalidArgumentException('Invalid independently selected checkpoint context.');
        return ['format'=>1,'purpose'=>'database-migration-checkpoint','site_id'=>$site,'checkpoint_id'=>$checkpoint,
            'operation_plan_sha256'=>$operationPlan,'schema'=>CMS_DB_SCHEMA,
            'contract_sha256'=>(new CmsPortableArchiveFixture($data))->contractHash(),
            'source'=>$source,'target'=>$target];
    }
    private static function validateContext(CmsPortableDataFixture $data,array $context): void {
        if(array_keys($context)!==['format','purpose','site_id','checkpoint_id','operation_plan_sha256','schema','contract_sha256','source','target']||
            self::context($data,$context['site_id'],$context['checkpoint_id'],$context['operation_plan_sha256'],$context['source'],$context['target'])!==$context)
            throw new DomainException('Checkpoint context or logical composition mismatch.');
    }
    private static function checkArchiveReceipt(array $receipt,array $context): void {
        if(array_keys($receipt)!==['format','contract_sha256','bytes','sha256']||
            $receipt['format']!==CmsPortableArchiveFixture::RECEIPT||$receipt['contract_sha256']!==$context['contract_sha256']||
            !is_int($receipt['bytes'])||$receipt['bytes']<1||!self::hex($receipt['sha256'],64))
            throw new DomainException('Checkpoint archive receipt differs.');
    }
    private static function checkSnapshot(?array $snapshot,array $context): void {
        if($snapshot===null) return;
        if($context['source']!=='sqlite'||array_keys($snapshot)!==['schema','bytes','sha256']||
            $snapshot['schema']!==$context['schema']||!is_int($snapshot['bytes'])||$snapshot['bytes']<1||
            !self::hex($snapshot['sha256'],64))
            throw new DomainException('Checkpoint physical source receipt differs.');
    }
    // Sign the exact independently verified archive, rather than a receipt
    // provided by an uploaded manifest. No signature is published on failure.
    public static function seal(CmsPortableDataFixture $data,string $path,array $archiveReceipt,array $context,
        string $publicKey,callable $signer,int $rowBudget,?array $sourceSnapshot=null): self {
        self::validateContext($data,$context);self::checkArchiveReceipt($archiveReceipt,$context);
        self::checkSnapshot($sourceSnapshot,$context);
        $archive=new CmsPortableArchiveFixture($data);
        $manifest=$archive->verify($path,$archiveReceipt,$rowBudget);
        if($manifest['source']!==$context['source'])
            throw new DomainException('Checkpoint source engine differs.');
        $payload=$context+['archive'=>$archiveReceipt,'source_snapshot'=>$sourceSnapshot,'created_at'=>time()];
        $wire=CmsSignedEvidence::seal($payload,self::DOMAIN,$publicKey,$signer,self::MAX_BYTES);
        // An external signing operation may take time. Recheck the archive
        // before declaring a signed checkpoint ready for publication.
        if($archive->verify($path,$archiveReceipt,$rowBudget)!==$manifest)
            throw new RuntimeException('Checkpoint archive changed during signing.');
        return self::verify($data,$wire,$publicKey,$context);
    }
    public static function verify(CmsPortableDataFixture $data,string $wire,string $publicKey,array $context): self {
        self::validateContext($data,$context);
        $p=CmsSignedEvidence::verify($wire,$publicKey,self::DOMAIN,self::MAX_BYTES);
        if(array_keys($p)!==[...array_keys($context),'archive','source_snapshot','created_at']||
            array_diff_key($p,['archive'=>true,'source_snapshot'=>true,'created_at'=>true])!==$context||
            !is_int($p['created_at'])||$p['created_at']<1||!is_array($p['archive'])||
            ($p['source_snapshot']!==null&&!is_array($p['source_snapshot'])))
            throw new DomainException('Signed checkpoint context differs.');
        self::checkArchiveReceipt($p['archive'],$context);self::checkSnapshot($p['source_snapshot'],$context);
        return new self($p,$wire);
    }
    public static function load(CmsPortableDataFixture $data,string $receiptPath,string $publicKey,array $context): self {
        cms_file_private_json_path($receiptPath);
        return self::verify($data,CmsSignedEvidence::read($receiptPath,self::MAX_BYTES),$publicKey,$context);
    }
    // Only the verified envelope is persisted. Publication is atomic and
    // non-replacing; a missing receipt means no authenticated checkpoint.
    public function persist(string $receiptPath): array {
        return cms_file_publish_private_json($receiptPath,$this->bytes);
    }
    public function verifyArchive(CmsPortableDataFixture $data,string $path,int $rowBudget): array {
        $manifest=(new CmsPortableArchiveFixture($data))->verify($path,$this->payload['archive'],$rowBudget);
        if($manifest['source']!==$this->payload['source'])
            throw new DomainException('Signed source engine does not match archive.');
        return $manifest;
    }
    public function restore(CmsPortableDataFixture $data,PDO $db,?array $reference,string $path,int $bytesBudget,int $rowBudget,int $pageRows=16): array {
        $target=CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter?'postgresql':'sqlite';
        if($target!==$this->payload['target']) throw new DomainException('Signed target backend differs.');
        $this->verifyArchive($data,$path,$rowBudget);
        // The archive loader repeats the pinned byte and member checks in
        // the transaction; the independent target physical gate is retained.
        return (new CmsPortableArchiveFixture($data))->restore($db,$reference,$path,$this->payload['archive'],$bytesBudget,$rowBudget,$pageRows);
    }
    // Current SQLite checkpoint bridge: reuse the physical snapshot and
    // sanitization service. The operator owns the offline/site lock and
    // immutable plan selection. This API never applies a migration itself.
    public static function createFromSqliteSnapshot(CmsPortableDataFixture $data,string $source,array $snapshotReceipt,
        string $archivePath,string $receiptPath,array $context,string $publicKey,callable $signer,
        int $bytesBudget,int $rowBudget,int $pageRows=16): self {
        if(PHP_SAPI!=='cli') throw new DomainException('Checkpoint creation requires trusted CLI.');
        self::validateContext($data,$context);self::checkSnapshot($snapshotReceipt,$context);
        if($context['source']!=='sqlite'||dirname($archivePath)!==dirname($receiptPath))
            throw new DomainException('Wrong checkpoint source or evidence directory.');
        cms_file_private_json_path($receiptPath);
        if(file_exists($receiptPath)||is_link($receiptPath))
            throw new DomainException('Checkpoint receipt already exists.');
        $archive=new CmsPortableArchiveFixture($data);
        $r=$archive->createFromSqliteSnapshot($source,$snapshotReceipt,$archivePath,$bytesBudget,$rowBudget,$pageRows);
        $signed=self::seal($data,$archivePath,$r,$context,$publicKey,$signer,$rowBudget,$snapshotReceipt);
        // Verify the exact physical source again before publishing the
        // authenticated checkpoint. No source DB is opened for writes.
        CmsPortableSqliteSnapshot::open($source,$snapshotReceipt,$data->plan)->confirm();
        $signed->persist($receiptPath);
        $verified=self::load($data,$receiptPath,$publicKey,$context);
        if($verified->bytes!==$signed->bytes) throw new RuntimeException('Checkpoint receipt readback mismatch.');
        $verified->verifyArchive($data,$archivePath,$rowBudget);
        return $verified;
    }
}
