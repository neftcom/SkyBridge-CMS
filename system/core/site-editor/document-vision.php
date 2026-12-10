<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__).'/document-structure.php';
require_once dirname(__DIR__).'/media-records.php';
require_once dirname(__DIR__).'/access.php';

// A single selected scan. Reuse the authoritative file store and current
// owner authorization, not a URL download or a second media repository.
const CMS_DOCUMENT_VISION_BYTES=3145728;
function cms_document_vision_address($url): string {
    $address=cms_file_url_relative($url,'/files/','media-public');
    if (cms_media_record_id_from_address($address)===null||!preg_match('/\.(?:png|jpe?g)$/D',$address))
        throw new InvalidArgumentException('Choose a managed PNG or JPEG page.');
    return $address;
}
function cms_document_vision_source(PDO $db,int $actor,string $address,bool $read): array {
    cms_document_vision_address(cms_media_url($address));
    return cms_transaction($db,static function(PDO $db)use($actor,$address,$read): array {
        if ($actor<1||cms_owner_id($db)!==$actor||!cms_access_current($db,$actor)) throw new DomainException('Document page access denied.');
        $row=cms_media_record_by_address($db,$address);
        if (!$row||!in_array($row['mime'],['image/png','image/jpeg'],true)||
            cms_media_record_extensions()[pathinfo($address,PATHINFO_EXTENSION)]!==$row['mime']||
            (int)$row['bytes']<1||(int)$row['bytes']>CMS_DOCUMENT_VISION_BYTES||
            !preg_match('/^[a-f0-9]{64}$/D',$row['sha256'])) throw new DomainException('Document page unavailable.');
        $source=['address'=>$address,'name'=>$row['name'],'mime'=>$row['mime'],'bytes'=>(int)$row['bytes'],
            'version'=>(int)$row['head_version'],'revision'=>(int)$row['revision'],'sha256'=>$row['sha256']];
        if (!$read) return ['source'=>$source];
        $f=cms_file_record_open($db,$row+['version'=>$source['version']]);
        try {$bytes=stream_get_contents($f['stream'],CMS_DOCUMENT_VISION_BYTES+1);}
        finally {fclose($f['stream']);}
        if (!is_string($bytes)||strlen($bytes)!==$source['bytes']||!hash_equals($source['sha256'],hash('sha256',$bytes)))
            throw new DomainException('Document page receipt mismatch.');
        $info=@getimagesizefromstring($bytes);
        if (!$info||($info['mime']??null)!==$source['mime']||$info[0]<1||$info[1]<1||$info[0]>4096||$info[1]>4096)
            throw new DomainException('Unsupported page image.');
        return ['source'=>$source,'bytes'=>$bytes,'width'=>$info[0],'height'=>$info[1]];
    });
}
// Only the common resolved grant supplies provider/model/stamp. Never retain
// credentials, an endpoint supplied by the browser or a model-selected source.
function cms_document_vision_access(?array $binding): ?array {
    $c=$binding['connection']??[];$stamp=$binding['stamp']??null;
    if (($binding['capability']??null)!=='vision-json'||empty($c['ready'])||empty($c['verified'])||
        !is_string($stamp)||!preg_match('/^[a-f0-9]{64}$/D',$stamp)||!is_string($c['provider']??null)||
        !preg_match('/^[a-z][a-z0-9-]*$/D',$c['provider'])||!is_string($c['model']??null)||
        !preg_match('~^[a-zA-Z0-9][a-zA-Z0-9._:/-]{0,191}$~D',$c['model'])) return null;
    return ['provider'=>$c['provider'],'model'=>$c['model'],'stamp'=>$stamp];
}
function cms_document_vision_current_access(): ?array {
    require_once dirname(__DIR__,2).'/ai/client.php';
    return cms_document_vision_access(cms_ai_binding_for_capability(cms_ai_resolve('site-editor','document-page-vision'),'vision-json'));
}
function cms_document_vision_prepare(PDO $db,int $actor,string $origin,string $address,?array $access,int $now): array {
    if ($access===null||!str_starts_with($origin,'https://')) throw new DomainException('Vision permission or secure origin unavailable.');
    $image=cms_document_vision_source($db,$actor,$address,true);
    // The session retains only a short-lived source receipt and grant stamp.
    return ['token'=>bin2hex(random_bytes(32)),'actor'=>$actor,'origin'=>$origin,'expires'=>$now+900,
        'source'=>$image['source'],'width'=>$image['width'],'height'=>$image['height'],'access'=>$access];
}
function cms_document_vision_ticket_valid($ticket,$token,$consent,int $actor,string $origin,int $now): bool {
    return is_array($ticket)&&$consent==='1'&&is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)===1&&
        is_string($ticket['token']??null)&&hash_equals($ticket['token'],$token)&&($ticket['actor']??null)===$actor&&
        ($ticket['origin']??null)===$origin&&str_starts_with($origin,'https://')&&is_int($ticket['expires']??null)&&$ticket['expires']>$now;
}
function cms_document_vision_ai(string $prompt,string $bytes,string $stamp,callable $guard): array {
    require_once dirname(__DIR__,2).'/ai/client.php';
    return cms_ai_vision('site-editor','document-page-vision',$prompt,$bytes,$stamp,$guard);
}
// The owner controller consumes the ticket before calling this method. No
// transaction spans provider I/O; check source, permission and session on
// both sides of the common call, and on every attempt made by the adapter.
function cms_document_vision_run(PDO $db,int $actor,string $origin,$ticket,$token,$consent,
    callable $resolve,callable $ownerGuard,?callable $recognize=null,?callable $clock=null): array {
    $clock??=static fn()=>time();
    $guard=static function()use($db,$actor,$origin,$ticket,$token,$consent,$resolve,$ownerGuard,$clock): void {
        if (!cms_document_vision_ticket_valid($ticket,$token,$consent,$actor,$origin,$clock())||!$ownerGuard()||
            $resolve()!==($ticket['access']??null)||empty($ticket['access']['stamp'])) throw new DomainException('Document page consent changed.');
        if (cms_document_vision_source($db,$actor,$ticket['source']['address'],false)['source']!==$ticket['source'])
            throw new DomainException('Document page changed.');
    };
    $guard();$image=cms_document_vision_source($db,$actor,$ticket['source']['address'],true);
    if ($image['source']!==$ticket['source']||$image['width']!==$ticket['width']||$image['height']!==$ticket['height'])
        throw new DomainException('Document page changed.');
    $guard();
    $reply=($recognize??'cms_document_vision_ai')(cms_document_structure_vision_prompt(),$image['bytes'],$ticket['access']['stamp'],$guard);
    $guard();
    $document=cms_document_structure_vision_page(1,$reply);
    return ['source'=>$ticket['source'],'provider'=>$ticket['access']['provider'],'model'=>$ticket['access']['model'],'document'=>$document];
}
