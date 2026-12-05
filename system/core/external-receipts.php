<?php
// Common private receipt protocol for trusted external-I/O adapters.
// The adapter reserves its own durable row before I/O, then commits the
// domain result and terminal event together. Failed/expired requests must
// not be automatically retried: the provider may already have acted.
require_once __DIR__.'/operation-events.php';
function cms_external_receipt_subject(string $adapter,string $scope,int|string $item): string {
    $valid=match($adapter) {
        'ai-chat.member','ai-chat.guest'=>cms_core_event_detail_id($scope)&&is_int($item)&&$item>0,
        'contact-inbox.delivery'=>cms_core_event_detail_id($scope)&&cms_core_event_detail_id($item),
        'telegram.assistant'=>cms_core_event_detail_id($scope,64)&&cms_core_event_detail_id($item),
        'content.delivery'=>preg_match('/^c-[a-f0-9]{32}$/D',$scope)===1&&cms_core_event_detail_id($item),
        default=>false
    };
    if (!$valid) throw new InvalidArgumentException('Invalid external operation identity.');
    return hash('sha256',$adapter.'/'.$scope.'/'.$item);
}
function cms_external_receipt_inside(PDO $db,string $adapter,string $scope,int|string $item,?int $actor,string $phase,int $now): void {
    if (($adapter==='ai-chat.member'&&($actor===null||$actor<1))||($adapter!=='ai-chat.member'&&$actor!==null))
        throw new InvalidArgumentException('Invalid external operation actor.');
    $revision=match($phase) {'started'=>1,'completed','failed','expired','cancelled','abandoned'=>2,default=>throw new InvalidArgumentException('Invalid external operation phase.')};
    // No prompt, response, request key, token, or resource label is journaled.
    cms_core_event_append($db,'external.'.$phase,$actor,cms_external_receipt_subject($adapter,$scope,$item),$revision,$now);
}
