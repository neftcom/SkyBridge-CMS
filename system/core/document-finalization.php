<?php
// One internal transactional boundary for an already authorized document CAS.
// Domain callers capture the appropriate revision: pages retain the former
// authored state, materials retain the resulting state. No history is a
// permission, and historical bytes are never used as a live ACL projection.
require_once __DIR__.'/history-store.php';
require_once __DIR__.'/operation-events.php';
require_once __DIR__.'/revision-records.php';

// One closed private receipt boundary for every document-related CAS.
function cms_document_revision_event_inside(PDO $db,string $kind,string $subject,int $revision,string $action='finalized'): void {
    if (!in_array($kind,['page','material','placement','translation'],true)||
        !in_array($action,['finalized','removed'],true)||($kind==='material'&&$action==='removed'))
        throw new InvalidArgumentException('Invalid document event.');
    cms_core_event_append($db,'document.'.$kind.'.'.$action,null,$subject,$revision,time());
}

function cms_document_media_replace_inside(PDO $db,string $kind,string $subject,array $refs): void {
    if (!$db->inTransaction()) throw new LogicException('Document transaction required.');
    [$module,$scope,$retain]=match($kind) {
        'page'=>['@page',$subject,false],
        'material'=>['@content','catalog',true],
        default=>throw new InvalidArgumentException('Invalid document kind.')
    };
    cms_history_scope($kind,$subject);
    require_once __DIR__.'/media-references.php';
    cms_media_owner_replace_inside($db,$module,$scope,$subject,$refs,$retain);
}

function cms_document_finalize_inside(PDO $db,string $kind,string $subject,int $revision,?array $refs,?array $history,?bool $wasPublic=null): void {
    if (!$db->inTransaction()) throw new LogicException('Document finalization transaction required.');
    if ($revision<1||!in_array($kind,['page','material'],true)||($kind==='page'&&$wasPublic!==null)||
        ($kind==='material'&&($history===null||($history['version']??null)!==$revision)))
        throw new InvalidArgumentException('Invalid document finalization.');
    cms_history_scope($kind,$subject);
    if ($history!==null) {
        if (count($history)!==3||!isset($history['version'],$history['raw'],$history['saved'])||
            !is_string($history['raw'])||!is_int($history['saved'])||$history['saved']<0)
            throw new InvalidArgumentException('Invalid document snapshot plan.');
        // The shared history store validates identity and inserts once. A
        // media error rolls back both the CAS and this immutable snapshot.
        cms_history_append_inside($db,$kind,$subject,$history['version'],$history['raw'],$history['saved']);
    }
    if ($refs!==null) cms_document_media_replace_inside($db,$kind,$subject,$refs);
    // System attribution, not an inferred author or administrator. Private
    // events carry only the typed document identity and revision.
    cms_document_revision_event_inside($db,$kind,$subject,$revision);
    if ($wasPublic!==null) cms_core_event_public_material_changed($db,$subject,$wasPublic);
}
