<?php
// Common private receipt protocol for trusted external-I/O adapters.
// The adapter reserves its own durable row before I/O, then commits the
// domain result and terminal event together. Failed/expired requests must
// not be automatically retried: the provider may already have acted.
require_once __DIR__.'/operation-events.php';
function cms_external_receipt_subject(string $adapter,string $scope,int $item): string {
    if (!in_array($adapter,['ai-chat.member','ai-chat.guest'],true)||!cms_core_event_detail_id($scope)||$item<1)
        throw new InvalidArgumentException('Invalid external operation identity.');
    return hash('sha256',$adapter.'/'.$scope.'/'.$item);
}
function cms_external_receipt_inside(PDO $db,string $adapter,string $scope,int $item,?int $actor,string $phase,int $now): void {
    $revision=match($phase) {'started'=>1,'completed','failed','expired'=>2,default=>throw new InvalidArgumentException('Invalid external operation phase.')};
    // No prompt, response, request key, token, or resource label is journaled.
    cms_core_event_append($db,'external.'.$phase,$actor,cms_external_receipt_subject($adapter,$scope,$item),$revision,$now);
}
