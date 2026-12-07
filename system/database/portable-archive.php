<?php
// SPDX-License-Identifier: MIT
// One backend-neutral, streamed ZIP candidate for the complete logical
// database fixture. It is not discoverable as a live-site backup. Restore
// is restricted to the same independently verified pristine fixtures.
require_once __DIR__.'/portable-data.php';
require_once __DIR__.'/portable-sqlite-snapshot.php';
require_once dirname(__DIR__).'/content-backup.php';

final class CmsPortableArchiveFixture {
    public const RECEIPT='cms.portable-database-archive.fixture.v1';
    public function __construct(private readonly CmsPortableDataFixture $data) {
        $data->archiveContract();
    }
    private static function json(array $v): string {
        return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    private function members(): array {
        return array_map(static fn(string $table)=>'portable/'.$table.'.jsonl',
            array_keys($this->data->archiveContract()['tables']));
    }
    public function contractHash(): string {
        return hash('sha256',self::json($this->data->archiveContract()));
    }
    // The byte budget applies to logical uncompressed members, not a site
    // size limit. A separate runner row budget bounds verification memory.
    // Stage and verify everything before the existing private publisher.
    public function createFromSqliteSnapshot(string $source,array $sourceReceipt,string $path,int $bytesBudget,int $rowBudget,int $pageRows=16): array {
        $snapshot=CmsPortableSqliteSnapshot::open($source,$sourceReceipt,$this->data->plan);
        return $this->create($snapshot->db,null,$path,$bytesBudget,$rowBudget,$pageRows,$snapshot);
    }
    public function create(PDO $db,?array $reference,string $path,int $bytesBudget,int $rowBudget,int $pageRows=16,?CmsPortableSqliteSnapshot $snapshot=null): array {
        $dir=cms_file_private_evidence_path($path,'zip');
        if(!class_exists('ZipArchive')||$bytesBudget<0||$rowBudget<1||$pageRows<1||
            file_exists($path)||is_link($path)) throw new DomainException('Private new portable archive required.');
        $free=disk_free_space($dir);
        if($free===false) throw new RuntimeException('Portable staging free space unavailable.');
        $budget=min($bytesBudget,(int)min($free,PHP_INT_MAX));
        $stage=$dir.'/.portable-'.bin2hex(random_bytes(16));
        $mask=umask(0077);$zip=null;$open=false;$created=false;
        try {
            if(!mkdir($stage,0700)) throw new RuntimeException('Portable staging directory unavailable.');
            $created=true;
            if(!mkdir($stage.'/portable',0700)) throw new RuntimeException('Portable member directory unavailable.');
            $manifest=$this->data->exportStreams($db,$reference,static function(string $member) use($stage) {
                if(!preg_match('~^portable/[a-z][a-z0-9_]*\.jsonl$~D',$member))
                    throw new LogicException('Invalid trusted member name.');
                return fopen($stage.'/'.$member,'xb');
            },$budget,$pageRows,$rowBudget,$snapshot);
            $this->data->verifyStreamManifest($manifest);
            $raw=self::json($manifest);
            if(strlen($raw)>8*1024*1024) throw new RuntimeException('Portable archive manifest too large.');
            // Verify the exact staged bytes independently of the writer.
            foreach($manifest['tables'] as $t)
                sps_backup_verify_restored_file($stage.'/'.$t['member'],$t['bytes'],$t['sha256']);
            $tmp=$stage.'/checkpoint.zip';$zip=new ZipArchive();
            if($zip->open($tmp,ZipArchive::CREATE|ZipArchive::EXCL)!==true)
                throw new RuntimeException('Portable ZIP staging failed.');
            $open=true;
            foreach($manifest['files'] as $member=>$_) {
                if(!$zip->addFile($stage.'/'.$member,$member)||
                    !$zip->setExternalAttributesName($member,ZipArchive::OPSYS_UNIX,0100600<<16))
                    throw new RuntimeException('Portable ZIP member failed.');
            }
            if(!$zip->addFromString('manifest.json',$raw)||
                !$zip->setExternalAttributesName('manifest.json',ZipArchive::OPSYS_UNIX,0100600<<16)||
                !$zip->close()) throw new RuntimeException('Portable ZIP completion failed.');
            $open=false;
            if(!chmod($tmp,0600)) throw new RuntimeException('Portable ZIP permissions failed.');
            $expected=cms_file_measure_regular($tmp);
            if($this->verifyFile($tmp,$expected,$rowBudget)!==$manifest)
                throw new RuntimeException('Portable archive readback mismatch.');
            if($snapshot!==null) $snapshot->confirm();
            return ['format'=>self::RECEIPT,'contract_sha256'=>$this->contractHash()]+
                cms_file_publish_private_staged($tmp,$path,$expected,'zip');
        } finally {
            if($open&&$zip!==null) $zip->close();
            try {if($created) sps_backup_remove_tree($stage);}
            finally {umask($mask);}
        }
    }
    // An untrusted manifest cannot choose a composition, add a path or
    // authorize a restore. The caller retains the outer byte receipt
    // independently; checksums alone do not authenticate a backup.
    private function expected(string $path,array $receipt): array {
        cms_file_private_evidence_path($path,'zip');
        if(array_keys($receipt)!==['format','contract_sha256','bytes','sha256']||
            $receipt['format']!==self::RECEIPT||$receipt['contract_sha256']!==$this->contractHash()||
            !is_int($receipt['bytes'])||$receipt['bytes']<1||!is_string($receipt['sha256'])||
            !preg_match('/^[a-f0-9]{64}$/D',$receipt['sha256']))
            throw new DomainException('Wrong portable archive receipt.');
        return ['bytes'=>$receipt['bytes'],'sha256'=>$receipt['sha256']];
    }
    public function verify(string $path,array $receipt,int $rowBudget): array {
        return $this->verifyFile($path,$this->expected($path,$receipt),$rowBudget);
    }
    public function restore(PDO $db,?array $reference,string $path,array $receipt,int $bytesBudget,int $rowBudget,int $pageRows=16): array {
        return $this->data->restoreArchive($db,$reference,$path,$receipt,$bytesBudget,$rowBudget,$pageRows);
    }
    // A trusted internal consumer receives the same read-only ZIP handle
    // and independently verified manifest. It must call the byte/identity
    // confirmation inside its transaction before commit, not afterwards.
    // Every member is also verified again while being consumed.
    public function withVerifiedInput(string $path,array $receipt,int $bytesBudget,int $rowBudget,callable $consume): array {
        if($bytesBudget<0) throw new InvalidArgumentException('Invalid portable restore byte budget.');
        return $this->verifyFile($path,$this->expected($path,$receipt),$rowBudget,$bytesBudget,$consume);
    }
    private function verifyFile(string $path,array $expected,int $rowBudget,int $bytesBudget=PHP_INT_MAX,?callable $consume=null): array {
        if($rowBudget<1||$rowBudget>PHP_INT_MAX-2||!class_exists('ZipArchive'))
            throw new InvalidArgumentException('Portable archive verification budget unavailable.');
        $stat=cms_file_regular_stat($path);
        if(!$stat||($stat['mode']&0077)!==0||$stat['size']!==$expected['bytes']||
            cms_file_measure_regular($path,$expected['bytes'])!==$expected)
            throw new RuntimeException('Portable archive bytes or permissions differ.');
        $confirm=static function() use($path,$stat,$expected): void {
            $after=cms_file_regular_stat($path);
            if(!$after||($after['mode']&0077)!==0||cms_file_stat_identity($after)!==cms_file_stat_identity($stat)||
                cms_file_measure_regular($path,$expected['bytes'])!==$expected)
                throw new RuntimeException('Portable archive changed during verification.');
        };
        $zip=new ZipArchive();$opened=false;
        try {
            if($zip->open($path,ZipArchive::RDONLY)!==true) throw new RuntimeException('Portable ZIP unavailable.');
            $opened=true;$members=$this->members();
            if($zip->numFiles!==count($members)+1) throw new DomainException('Portable ZIP member count differs.');
            $info=$zip->statName('manifest.json');
            if(!$info||!is_int($info['size'])||$info['size']<1||$info['size']>8*1024*1024)
                throw new DomainException('Portable manifest unavailable.');
            // The common archive preflight later verifies the manifest
            // member itself is not encrypted/special or duplicated.
            $raw=$zip->getFromName('manifest.json',8*1024*1024);
            if(!is_string($raw)||strlen($raw)!==$info['size']) throw new RuntimeException('Portable manifest read failed.');
            $manifest=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
            if(!is_array($manifest)||self::json($manifest)!==$raw)
                throw new DomainException('Noncanonical portable manifest.');
            $this->data->verifyStreamManifest($manifest);
            $plan=sps_backup_preflight($manifest,sps_backup_zip_entries($zip),[],$bytesBudget,$members);
            foreach($manifest['tables'] as $table=>$t) {
                $name=$t['member'];
                if($plan['members'][$name]!==$t['bytes']) throw new DomainException('Portable member size differs.');
                $in=$zip->getStream($name);
                if(!$in) throw new RuntimeException('Portable member unavailable.');
                // verifyStreamRows uses the same CmsFileDigest byte
                // primitive as the shared ZIP extraction verifier, plus
                // the typed row/identity and primary-key order contract.
                try {$this->data->verifyStreamRows($table,$in,$t,$rowBudget);}
                finally {fclose($in);}
            }
            $confirm();
            return $consume===null?$manifest:$consume($zip,$manifest,$confirm);
        } finally {if($opened) $zip->close();}
    }
}
