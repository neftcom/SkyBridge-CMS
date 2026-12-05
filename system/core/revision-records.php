<?php
// Internal persistence, not an authorization API. Only the closed catalogue
// supplies table/column names. Domain writers own validation and side effects.
function cms_revision_record_definition(string $kind): array {
    return match($kind) {
        'page'=>['core_pages',['uid'],[],['slug','name','title','keywords','description','access','published','module','layout','sitemap','modified','body_json']],
        'placement'=>['core_page_blocks',['id','page_uid','module_id'],['enabled'],['scope_key','position','config_json','enabled']],
        'material'=>['core_content_entries',['entry_id'],['type_key','thread_id'],['title','body','summary','locale','state','publish_at','updated_at','discussion_closed','position','component_json']],
        default=>throw new InvalidArgumentException('Unknown revision resource.')
    };
}
function cms_revision_record_identity(string $key,$value): bool {
    return match($key) {
        'uid','page_uid'=>is_string($value)&&preg_match('/^[a-f0-9]{32}$/D',$value)===1,
        'entry_id'=>is_string($value)&&preg_match('/^c-[a-f0-9]{32}$/D',$value)===1,
        'thread_id'=>$value===null||cms_revision_record_identity('entry_id',$value),
        'id'=>is_int($value)&&$value>0,
        'enabled'=>in_array($value,[0,1],true),
        'module_id'=>is_string($value)&&$value!==''&&preg_match('//u',$value)===1&&!str_contains($value,"\0"),
        'type_key'=>is_string($value)&&preg_match('/^[a-z][a-z0-9_-]{0,62}$/D',$value)===1,
        default=>false
    };
}
function cms_revision_record_validate_fields(string $kind,array $fields): void {
    [,,,$allowed]=cms_revision_record_definition($kind);
    if (!$fields||array_diff(array_keys($fields),$allowed)) throw new InvalidArgumentException('Invalid resource fields.');
    foreach($fields as $field=>$value) {
        $valid=match($field) {
            'access'=>in_array($value,[0,1,2],true),
            'enabled','published','sitemap','discussion_closed'=>in_array($value,[0,1],true),
            'modified','position','publish_at','updated_at'=>is_int($value)&&$value>=0,
            'body_json','component_json','config_json'=>is_string($value)&&json_validate($value),
            'state'=>in_array($value,['draft','pending','published','archived'],true),
            default=>is_string($value)&&preg_match('//u',$value)===1&&!str_contains($value,"\0")
        };
        if (!$valid) throw new InvalidArgumentException('Invalid resource field: '.$field);
    }
}
// Null fields denotes deletion. Only thread_id admits a NULL identity guard.
// A revision of PHP_INT_MAX must never overflow into a non-integer revision.
function cms_revision_record_plan(string $kind,array $identity,int $revision,?array $fields): array {
    [$table,$required,$optional]=cms_revision_record_definition($kind);
    if ($revision<1||$revision===PHP_INT_MAX||array_diff($required,array_keys($identity))||array_diff(array_keys($identity),[...$required,...$optional]))
        throw new InvalidArgumentException('Invalid resource identity or revision.');
    $where=[];$keys=[];
    foreach([...$required,...$optional] as $key) if (array_key_exists($key,$identity)) {
        $value=$identity[$key];
        if (!cms_revision_record_identity($key,$value)) throw new InvalidArgumentException('Invalid resource identity.');
        if ($value===null) $where[]=$key.' IS NULL';else {$where[]=$key.'=?';$keys[]=$value;}
    }
    $where[]='revision=?';$keys[]=$revision;
    if ($fields===null) return ['sql'=>"DELETE FROM $table WHERE ".implode(' AND ',$where),'args'=>$keys];
    cms_revision_record_validate_fields($kind,$fields);
    $documentField=match($kind){'page'=>'body_json','material'=>'body',default=>null};
    $document=$documentField!==null&&array_key_exists($documentField,$fields)?['subject'=>$identity[$required[0]],'body'=>$fields[$documentField],'create'=>false]:null;
    if ($document!==null&&$kind==='page') $where[]='document_subject=uid';
    if ($documentField!==null) unset($fields[$documentField]);
    $set=array_map(static fn(string $field)=>$field.'=?',array_keys($fields));$args=array_values($fields);
    $set[]='revision=revision+1';
    return ['sql'=>"UPDATE $table SET ".implode(',',$set).' WHERE '.implode(' AND ',$where),'args'=>[...$args,...$keys]]+($document===null?[]:['document'=>$document]);
}
function cms_revision_record_execute_inside(PDO $db,string $kind,array $plan): void {
    if (!$db->inTransaction()) throw new LogicException('Resource write transaction required.');
    cms_revision_record_definition($kind);
    if (cms_query($db,$plan['sql'],$plan['args'])->rowCount()!==1)
        throw new DomainException(match($kind) {'page'=>'Page changed.','placement'=>'Block changed.','material'=>'Content changed.'});
    if (isset($plan['document'])) {
        $d=$plan['document'];cms_document_write_inside($db,$d['subject'],$d['body'],$d['create']);
    }
}
// One writer for root/reply and page source payloads. Parent CAS/insertion
// must already have succeeded in the same transaction. Never create on edit.
function cms_document_write_inside(PDO $db,string $subject,string $body,bool $create): void {
    if (!$db->inTransaction()) throw new LogicException('Document transaction required.');
    if ($create) $q=cms_query($db,'INSERT INTO core_content_documents(subject,body) VALUES(?,?)',[$subject,$body]);
    else $q=cms_query($db,'UPDATE core_content_documents SET body=? WHERE subject=?',[$body,$subject]);
    if ($q->rowCount()!==1) throw new DomainException('Document unavailable.');
}
function cms_revision_record_write_inside(PDO $db,string $kind,array $identity,int $revision,?array $fields): void {
    cms_revision_record_execute_inside($db,$kind,cms_revision_record_plan($kind,$identity,$revision,$fields));
}
function cms_revision_record_reserve_inside(PDO $db,string $kind): void {
    if (!$db->inTransaction()) throw new LogicException('Resource write transaction required.');
    [$table]=cms_revision_record_definition($kind);
    $db->exec("UPDATE $table SET revision=revision WHERE 0");
}
