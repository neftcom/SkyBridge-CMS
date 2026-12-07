<?php
// SPDX-License-Identifier: MIT
// Shared canonical detached-signature envelope. The domain, expected
// context and public key come from trusted callers, never from the wire.
require_once dirname(__DIR__).'/storage/file-stream.php';

final class CmsSignedEvidence {
    public static function json(array $data): string {
        return json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    public static function verify(string $wire,string $publicKey,string $domain,int $maxBytes): array {
        if(!function_exists('sodium_crypto_sign_verify_detached'))
            throw new RuntimeException('Evidence signature verification unavailable.');
        if($domain===''||$maxBytes<1||strlen($publicKey)!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES||
            $wire===''||strlen($wire)>$maxBytes)
            throw new InvalidArgumentException('Invalid signed evidence envelope.');
        $e=json_decode($wire,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($e)||array_keys($e)!==['payload','signature']||
            !is_string($e['payload'])||!is_string($e['signature'])||
            !preg_match('/^[a-f0-9]{128}$/D',$e['signature'])||self::json($e)!==$wire)
            throw new InvalidArgumentException('Noncanonical signed evidence envelope.');
        $payload=base64_decode($e['payload'],true);
        if($payload===false||base64_encode($payload)!==$e['payload']||
            !sodium_crypto_sign_verify_detached(hex2bin($e['signature']),$domain.$payload,$publicKey))
            throw new DomainException('Untrusted evidence signature.');
        $p=json_decode($payload,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($p)||self::json($p)!==$payload)
            throw new DomainException('Noncanonical signed evidence payload.');
        return $p;
    }
    // A trusted CLI operator supplies the signing operation. The application
    // never stores the private key in site settings, archives or the database.
    public static function seal(array $payload,string $domain,string $publicKey,callable $signer,int $maxBytes): string {
        if(PHP_SAPI!=='cli') throw new DomainException('Evidence signing requires a trusted CLI operator.');
        if(!function_exists('sodium_crypto_sign_verify_detached')||strlen($publicKey)!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES||
            $domain===''||$maxBytes<1)
            throw new InvalidArgumentException('Invalid evidence signing configuration.');
        $raw=self::json($payload);
        if(strlen($raw)>$maxBytes) throw new LengthException('Evidence payload exceeds runner budget.');
        $signature=$signer($domain.$raw);
        if(!is_string($signature)||strlen($signature)!==SODIUM_CRYPTO_SIGN_BYTES)
            throw new RuntimeException('External signing operation failed.');
        $wire=self::json(['payload'=>base64_encode($raw),'signature'=>bin2hex($signature)]);
        if(self::verify($wire,$publicKey,$domain,$maxBytes)!==$payload)
            throw new RuntimeException('Signed evidence readback mismatch.');
        return $wire;
    }
    public static function read(string $path,int $maxBytes,int $forbiddenPermissions=0077): string {
        if($maxBytes<1||$maxBytes>=PHP_INT_MAX) throw new InvalidArgumentException('Invalid evidence size budget.');
        $in=cms_file_open_regular($path);
        if($in===null) throw new RuntimeException('Trusted evidence unavailable.');
        try {
            $before=fstat($in);
            if(!$before||($before['mode']&$forbiddenPermissions)!==0||$before['size']<1||$before['size']>$maxBytes)
                throw new RuntimeException('Unsafe evidence file.');
            $raw=stream_get_contents($in,$maxBytes+1);
            $after=fstat($in);$live=cms_file_regular_stat($path);
            if(!is_string($raw)||strlen($raw)!==$before['size']||!$after||!$live||
                cms_file_stat_identity($before)!==cms_file_stat_identity($after)||
                cms_file_stat_identity($after)!==cms_file_stat_identity($live)||
                ($live['mode']&$forbiddenPermissions)!==0)
                throw new RuntimeException('Evidence file changed during reading.');
            return $raw;
        } finally {fclose($in);}
    }
}
