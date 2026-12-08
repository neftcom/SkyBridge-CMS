<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/database/signed-evidence.php';
if(!function_exists('sodium_crypto_sign_seed_keypair'))
    throw new RuntimeException('Strict Ed25519 verifier requires Sodium.');
set_error_handler(static function(int $severity,string $message,string $file,int $line): never {
    throw new ErrorException($message,0,$severity,$file,$line);
});
$n=0;
function se_check(bool $ok,string $label): void {
    global $n;if(!$ok) throw new LogicException($label);++$n;
}
function se_reject(callable $fn): void {
    try {$fn();} catch(InvalidArgumentException|DomainException|JsonException $e) {se_check(true,'rejected');return;}
    throw new LogicException('Invalid evidence accepted.');
}
// RFC 8032 section 7.1, TEST 1: independent known-answer vector.
$pub=hex2bin('d75a980182b10ab7d54bfed3c964073a0ee172f3daa62325af021a68f707511a');
$sig=hex2bin('e5564300c360ac729086e2cc806e828a84877f1eb8e5d974d873e065224901555fb8821590a33bacc61e39701cf9b46bd25bf5f0595bbe24655141438e7a100b');
se_check(sodium_crypto_sign_verify_detached($sig,'',$pub),'RFC 8032 signature');
se_check(!sodium_crypto_sign_verify_detached($sig,'changed',$pub),'changed message');
$seed=hex2bin('9d61b19deffd5a60ba844af492ec2cc44449c5697b326919703bac031cae7f60');
$known=sodium_crypto_sign_seed_keypair($seed);
$secret=sodium_crypto_sign_secretkey($known);
se_check(sodium_crypto_sign_publickey($known)===$pub&&sodium_crypto_sign_detached('',$secret)===$sig,'RFC 8032 deterministic signing');
sodium_memzero($known);sodium_memzero($secret);sodium_memzero($seed);
$keys=sodium_crypto_sign_keypair();$secret=sodium_crypto_sign_secretkey($keys);$public=sodium_crypto_sign_publickey($keys);sodium_memzero($keys);
$other=sodium_crypto_sign_keypair();$wrong=sodium_crypto_sign_publickey($other);sodium_memzero($other);
$sign=static fn(string $bytes): string=>sodium_crypto_sign_detached($bytes,$secret);
$domain="cms-fixture-v1\0";$payload=['fixture'=>'α','count'=>3];$budget=4096;
try {
    $wire=CmsSignedEvidence::seal($payload,$domain,$public,$sign,$budget);
    se_check(CmsSignedEvidence::verify($wire,$public,$domain,$budget)===$payload,'exact envelope round trip');
    se_reject(fn()=>CmsSignedEvidence::verify($wire,$wrong,$domain,$budget));
    se_reject(fn()=>CmsSignedEvidence::verify($wire,substr($public,1),$domain,$budget));
    se_reject(fn()=>CmsSignedEvidence::verify($wire,$public,'other-domain',$budget));
    se_reject(fn()=>CmsSignedEvidence::verify($wire."\n",$public,$domain,$budget));
    se_reject(fn()=>CmsSignedEvidence::verify($wire,$public,$domain,strlen($wire)-1));
    $bad=json_decode($wire,true,32,JSON_THROW_ON_ERROR);
    $bad['signature']=str_repeat('0',128);
    se_reject(fn()=>CmsSignedEvidence::verify(CmsSignedEvidence::json($bad),$public,$domain,$budget));
    $bad=json_decode($wire,true,32,JSON_THROW_ON_ERROR);
    $bad['payload']=base64_encode(CmsSignedEvidence::json(['fixture'=>'tampered','count'=>3]));
    se_reject(fn()=>CmsSignedEvidence::verify(CmsSignedEvidence::json($bad),$public,$domain,$budget));
    $raw="{ \"fixture\": true }";
    $bad=['payload'=>base64_encode($raw),'signature'=>bin2hex($sign($domain.$raw))];
    se_reject(fn()=>CmsSignedEvidence::verify(CmsSignedEvidence::json($bad),$public,$domain,$budget));
    // Identity point is not an admissible signing key. An implementation
    // accepting the matching trivial signature would weaken the contract.
    $identity="\x01".str_repeat("\0",31);
    $forgery=['payload'=>base64_encode(CmsSignedEvidence::json($payload)),'signature'=>bin2hex($identity.str_repeat("\0",32))];
    se_reject(fn()=>CmsSignedEvidence::verify(CmsSignedEvidence::json($forgery),$identity,$domain,$budget));
    se_reject(fn()=>CmsSignedEvidence::verify(CmsSignedEvidence::json($forgery),str_repeat("\0",32),$domain,$budget));
} finally {unset($sign);sodium_memzero($secret);}
restore_error_handler();
echo "SIGNED_EVIDENCE=PASS checks=$n\n";
