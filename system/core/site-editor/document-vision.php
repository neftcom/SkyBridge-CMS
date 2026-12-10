<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__).'/document-structure.php';
require_once __DIR__.'/document-vision-attempt.php';
require_once dirname(__DIR__).'/ai-usage-receipts.php';
require_once dirname(__DIR__).'/media-records.php';
require_once dirname(__DIR__).'/access.php';
require_once dirname(__DIR__,2).'/storage/pdf-raster.php';

// A single selected scan. Reuse the authoritative file store and current
// owner authorization, not a URL download or a second media repository.
const CMS_DOCUMENT_VISION_BYTES=3145728;
final class CmsDocumentRasterUnavailable extends DomainException {}
function cms_document_vision_address($url): string {
    $address=cms_file_url_relative($url,'/files/','media-public');
    if (cms_media_record_id_from_address($address)===null||!preg_match('/\.(?:png|jpe?g|pdf)$/D',$address))
        throw new InvalidArgumentException('Choose a managed PNG, JPEG or PDF page.');
    return $address;
}
function cms_document_vision_source(PDO $db,int $actor,string $address,bool $read,int $page=1): array {
    cms_document_vision_address(cms_media_url($address));
    $page=cms_pdf_raster_page($page);
    $inspect=static function(PDO $db)use($actor,$address,$read,$page): array {
        if ($actor<1||cms_owner_id($db)!==$actor||!cms_access_current($db,$actor)) throw new DomainException('Document page access denied.');
        $row=cms_media_record_by_address($db,$address);
        if (!$row||!in_array($row['mime'],['image/png','image/jpeg','application/pdf'],true)||
            cms_media_record_extensions()[pathinfo($address,PATHINFO_EXTENSION)]!==$row['mime']||
            (int)$row['bytes']<1||($row['mime']!=='application/pdf'&&(int)$row['bytes']>CMS_DOCUMENT_VISION_BYTES)||
            !preg_match('/^[a-f0-9]{64}$/D',$row['sha256'])) throw new DomainException('Document page unavailable.');
        $source=['address'=>$address,'name'=>$row['name'],'mime'=>$row['mime'],'bytes'=>(int)$row['bytes'],
            'version'=>(int)$row['head_version'],'revision'=>(int)$row['revision'],'sha256'=>$row['sha256'],'page'=>$page];
        if ($row['mime']==='application/pdf') {
            $site=defined('DR')?DR:dirname(__DIR__,3);
            $descriptor=sps_derived_cache_descriptor($row,$address,'pdf-raster');
            $raster=$descriptor===null?null:cms_pdf_raster_cached($site,$descriptor,$page);
            if ($raster===null) throw new CmsDocumentRasterUnavailable('Prepare the selected PDF page locally.');
            $info=$raster['info'];$source['raster']=$info;
            return ['source'=>$source]+($read?['bytes'=>$raster['image'],'width'=>$info['width'],'height'=>$info['height']]:[]);
        }
        if ($page!==1) throw new InvalidArgumentException('An image represents one page.');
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
    };
    return $db->inTransaction()?$inspect($db):cms_transaction($db,$inspect);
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
function cms_document_vision_prepare(PDO $db,int $actor,string $origin,string $address,?array $access,int $now,int $page=1): array {
    if ($access===null||!str_starts_with($origin,'https://')) throw new DomainException('Vision permission or secure origin unavailable.');
    $image=cms_document_vision_source($db,$actor,$address,true,$page);
    // The session retains only a short-lived source receipt and grant stamp.
    return ['token'=>bin2hex(random_bytes(32)),'actor'=>$actor,'origin'=>$origin,'expires'=>$now+900,
        'source'=>$image['source'],'width'=>$image['width'],'height'=>$image['height'],'access'=>$access];
}
function cms_document_vision_ticket_valid($ticket,$token,$consent,int $actor,string $origin,int $now): bool {
    return $consent==='1'&&cms_document_vision_ticket_current($ticket,$token,$actor,$origin,$now);
}
function cms_document_vision_ticket_current($ticket,$token,int $actor,string $origin,int $now): bool {
    return is_array($ticket)&&is_int($ticket['source']['page']??null)&&$ticket['source']['page']>=1&&is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)===1&&
        is_string($ticket['token']??null)&&hash_equals($ticket['token'],$token)&&($ticket['actor']??null)===$actor&&
        ($ticket['origin']??null)===$origin&&str_starts_with($origin,'https://')&&is_int($ticket['expires']??null)&&$ticket['expires']>$now;
}
// The preview selector is a digest of a session-only ticket, not a
// credential or a new access grant. The controller checks admin and origin.
function cms_document_vision_preview(PDO $db,int $actor,string $origin,$ticket,$selector,?array $access,int $now): array {
    if (!is_string($selector)||!is_array($ticket)||!is_string($ticket['token']??null)||
        !hash_equals(hash('sha256',$ticket['token']),$selector)||
        !cms_document_vision_ticket_current($ticket,$ticket['token'],$actor,$origin,$now)||
        $access===null||$access!==($ticket['access']??null)||($ticket['source']['mime']??null)!=='application/pdf')
        throw new DomainException('Document page preview denied.');
    $image=cms_document_vision_source($db,$actor,$ticket['source']['address'],true,$ticket['source']['page']);
    if ($image['source']!==$ticket['source']||$image['width']!==$ticket['width']||$image['height']!==$ticket['height'])
        throw new DomainException('Document page changed.');
    return $image;
}
function cms_document_vision_ai(string $prompt,string $bytes,string $stamp,callable $guard,?callable $observeUsage=null): array {
    require_once dirname(__DIR__,2).'/ai/client.php';
    return cms_ai_vision('site-editor','document-page-vision',$prompt,$bytes,$stamp,$guard,$observeUsage);
}
// The owner controller consumes the ticket before calling this method. No
// transaction spans provider I/O; check source, permission and session on
// both sides of the common call, and on every attempt made by the adapter.
function cms_document_vision_run(PDO $db,int $actor,string $origin,$ticket,$token,$consent,
    callable $resolve,callable $ownerGuard,?callable $recognize=null,?callable $clock=null,?callable $persistInside=null): array {
    $clock??=static fn()=>time();
    $guard=static function()use($db,$actor,$origin,$ticket,$token,$consent,$resolve,$ownerGuard,$clock): void {
        if (!cms_document_vision_ticket_valid($ticket,$token,$consent,$actor,$origin,$clock())||!$ownerGuard()||
            $resolve()!==($ticket['access']??null)||empty($ticket['access']['stamp'])) throw new DomainException('Document page consent changed.');
        if (cms_document_vision_source($db,$actor,$ticket['source']['address'],false,$ticket['source']['page'])['source']!==$ticket['source'])
            throw new DomainException('Document page changed.');
    };
    $guard();$image=cms_document_vision_source($db,$actor,$ticket['source']['address'],true,$ticket['source']['page']);
    if ($image['source']!==$ticket['source']||$image['width']!==$ticket['width']||$image['height']!==$ticket['height'])
        throw new DomainException('Document page changed.');
    $guard();
    $scope=cms_document_vision_attempt_scope('ticket',$ticket['token']);
    $observeUsage=static fn(array $report)=>cms_ai_usage_observe($db,CMS_DOCUMENT_VISION_ATTEMPT,$scope,$ticket['source']['page'],$actor,$report,$clock());
    return cms_document_vision_attempt_run($db,$actor,$scope,$ticket['source']['page'],$guard,static function()use($ticket,$image,$recognize,$guard,$observeUsage): array {
        $reply=($recognize??'cms_document_vision_ai')(cms_document_structure_vision_prompt(),$image['bytes'],$ticket['access']['stamp'],$guard,$observeUsage);
        $guard();
        $document=cms_document_structure_vision_page($ticket['source']['page'],$reply);
        return ['source'=>$ticket['source'],'provider'=>$ticket['access']['provider'],'model'=>$ticket['access']['model'],'document'=>$document];
    },$persistInside);
}
