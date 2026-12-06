<?php
// Transport-neutral bridge identities. Never accept a display name as an
// identity, or use a remote identifier as a local account/material ID.
function cms_discussion_bridge_digest(array $value): string {
    return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}
function cms_discussion_bridge_external($value): string {
    if((!is_string($value)&&!is_int($value))||!preg_match('/^[A-Za-z0-9_-][A-Za-z0-9_.-]{0,255}$/D',(string)$value)) throw new InvalidArgumentException('Invalid external identifier.');
    return (string)$value;
}
function cms_discussion_bridge_route(string $chat,string $thread): string {
    return cms_discussion_bridge_digest([cms_discussion_bridge_external($chat),cms_discussion_bridge_external($thread)]);
}
function cms_discussion_bridge_message(string $chat,string $message): string {
    return cms_discussion_bridge_digest([cms_discussion_bridge_external($chat),cms_discussion_bridge_external($message)]);
}
function cms_discussion_bridge_prefix(string $provider,string $connection): string {
    if(!preg_match('/^[a-z][a-z0-9-]*$/D',$provider)||!preg_match('/^[a-f0-9]{64}$/D',$connection)) throw new InvalidArgumentException('Invalid bridge provider identity.');
    return 'discussion-bridge/'.$provider.'/'.$connection.'/';
}
function cms_discussion_bridge_key(string $provider,string $connection,string $kind,string $id): string {
    if(!in_array($kind,['map','root','actor','account','challenge','in','out'],true)||
        !preg_match('~^[a-z0-9_-]+(?:/[a-z0-9_-]+)*$~D',$id)) throw new InvalidArgumentException('Invalid bridge record key.');
    return cms_discussion_bridge_prefix($provider,$connection).$kind.'/'.$id.'.json';
}
function cms_discussion_bridge_body(string $body,string $url): string {
    if(!preg_match('//u',$body)||!preg_match('~^https://[^\s<>]+$~D',$url)) throw new InvalidArgumentException('Invalid public reply projection.');
    // Telegram counts UTF-16 code units; keep the text under the provider
    // envelope even for astral symbols. The full canonical reply is linked.
    if(!preg_match('/^.{0,1600}/us',$body,$m)) throw new InvalidArgumentException('Invalid reply.');
    $text=$m[0].(strlen($m[0])<strlen($body)?'…':'')."\n\n".$url;
    if(strlen($url)>512) throw new DomainException('Public reply address exceeds transport envelope.');
    return $text;
}
