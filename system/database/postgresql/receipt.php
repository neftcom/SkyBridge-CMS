<?php
// SPDX-License-Identifier: MIT
// Authenticated schema evidence. The signing key is never part of site
// configuration or the database. A pinned external public key and expected
// deployment identity are required; metadata cannot authorize installation.
require_once __DIR__.'/plan.php';
require_once dirname(__DIR__).'/signed-evidence.php';

final class CmsPostgresqlSignedReceipt {
    public const DOMAIN="SkyBridge PostgreSQL baseline receipt v1\n";
    public const MAX_BYTES=262144;
    private function __construct(public readonly array $reference,public readonly string $bytes) {}
    public function __serialize(): array {throw new LogicException('Use the verified receipt envelope.');}
    public function __unserialize(array $data): void {throw new LogicException('Use the verified receipt envelope.');}

    public static function context(string $site,string $database,CmsPostgresqlRoles $roles): array {
        if(!preg_match('/^[a-f0-9]{32}$/D',$site)) throw new InvalidArgumentException('Invalid deployment identity.');
        cms_pg_identifier($database);
        return ['format'=>1,'purpose'=>'baseline','site_id'=>$site,'database'=>$database,'roles'=>$roles->identity()];
    }
    public static function verify(string $wire,string $publicKey,array $context,CmsPostgresqlSchemaPlan $plan): self {
        if(array_keys($context)!==['format','purpose','site_id','database','roles']||
            !is_string($context['site_id'])||!is_string($context['database'])||!is_array($context['roles'])||
            array_keys($context['roles'])!==['owner','runtime']||!is_string($context['roles']['owner'])||!is_string($context['roles']['runtime'])||
            self::context($context['site_id'],$context['database'],new CmsPostgresqlRoles($context['roles']['owner'],$context['roles']['runtime']))!==$context)
            throw new InvalidArgumentException('Invalid trusted receipt context.');
        $p=CmsSignedEvidence::verify($wire,$publicKey,self::DOMAIN,self::MAX_BYTES);
        if(array_keys($p)!==[...array_keys($context),'reference']||
            array_diff_key($p,['reference'=>true])!==$context)
            throw new DomainException('Schema receipt deployment context mismatch.');
        $r=$p['reference'];$digest=static fn($v)=>is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v);
        if(!is_array($r)||array_keys($r)!==['format','backend','logical_schema','server_major','plan_sha256','schema_sha256','scopes']||
            $r['format']!==1||$r['backend']!=='postgresql'||$r['logical_schema']!==$plan->version||
            !is_int($r['server_major'])||$r['server_major']<16||$r['plan_sha256']!==$plan->sha256||
            !$digest($r['schema_sha256'])||!is_array($r['scopes'])||
            array_keys($r['scopes'])!==['@core',...array_keys($plan->modules)])
            throw new DomainException('Schema receipt composition or version mismatch.');
        foreach($r['scopes'] as $scope=>$entry) {
            if(!is_array($entry)||array_keys($entry)!==['objects','sha256']||!is_int($entry['objects'])||$entry['objects']<0||
                !$digest($entry['sha256'])||($scope==='@core'&&$entry['objects']===0))
                throw new InvalidArgumentException('Invalid schema scope receipt.');
        }
        return new self($r,$wire);
    }
    // A trusted configuration supplies an absolute path, not an uploaded
    // path. Read a pinned regular file, bounded before/after opening.
    public static function load(string $path,string $publicKey,array $context,CmsPostgresqlSchemaPlan $plan): self {
        return self::verify(CmsSignedEvidence::read($path,self::MAX_BYTES,0022),$publicKey,$context,$plan);
    }
    // Persist only already verified evidence, no signing authority. No
    // replacement of an existing receipt; a future migration must publish
    // a distinct authenticated checkpoint. This is a private local store.
    public function persist(string $path): void {
        cms_file_publish_private_json($path,$this->bytes);
    }
    public function verifyInside(PDO $db,CmsPostgresqlSchemaPlan $plan,CmsPostgresqlRoles $roles,array $context,bool $runtime=true): array {
        cms_pg_schema_transaction($db);
        // Recheck the envelope's expected context at the binding boundary.
        // The signed reference is not reusable for a different database/role.
        $e=json_decode($this->bytes,true,32,JSON_THROW_ON_ERROR);
        $p=json_decode(base64_decode($e['payload'],true),true,32,JSON_THROW_ON_ERROR);
        if(array_diff_key($p,['reference'=>true])!==$context||($context['roles']??null)!==$roles->identity()||
            $db->query('SELECT current_database()')->fetchColumn()!==($context['database']??null))
            throw new DomainException('Schema receipt connection context mismatch.');
        $roles->verifyInside($db,$runtime);
        return $plan->verifyInside($db,$this->reference);
    }
}
