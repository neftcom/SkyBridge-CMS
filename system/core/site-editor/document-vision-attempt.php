<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__).'/external-receipts.php';
require_once dirname(__DIR__).'/access.php';

// A durable per-page attempt, shared by interactive recognition and future
// reviewed jobs. Only an opaque subject reaches the common private journal.
const CMS_DOCUMENT_VISION_ATTEMPT='site-editor.document-vision';
final class CmsDocumentVisionAttemptUncertain extends DomainException {}
function cms_document_vision_attempt_scope(string $kind,string $id): string {
    $length=match($kind) {'ticket'=>64,'job'=>32,default=>0};
    if ($length===0||!cms_core_event_detail_id($id,$length)) throw new InvalidArgumentException('Invalid recognition attempt identity.');
    return hash('sha256','cms.document.vision.attempt.v1/'.$kind.'/'.$id);
}
// Caller supplies the exact source, consent and grant guard, and a closure
// returning only a validated result. Guard must support the current database
// transaction. This is a trusted service, not an external or model-facing API.
function cms_document_vision_attempt_run(PDO $db,int $actor,string $scope,int $page,callable $guard,callable $recognize,?callable $persistInside=null): array {
    if ($db->inTransaction()) throw new LogicException('Recognition requires an idle database.');
    cms_external_receipt_subject(CMS_DOCUMENT_VISION_ATTEMPT,$scope,$page);
    $live=static function()use($db,$actor,$guard): void {
        if ($actor<1||!cms_access_owner($db,$actor)||!cms_access_current($db,$actor)) throw new DomainException('Document recognition denied.');
        $guard();
    };
    $live();
    try {
        cms_transaction($db,static function(PDO $db)use($actor,$scope,$page,$live): void {
            if (!cms_external_reserve_once_inside($db,CMS_DOCUMENT_VISION_ATTEMPT,$scope,$page,$actor,time()))
                throw new CmsDocumentVisionAttemptUncertain('Recognition attempt already reserved or used.');
            // Failure rolls back the unused reservation, without any I/O.
            $live();
        });
    } catch(InvalidArgumentException|DomainException $e) {throw $e;}
    catch(Throwable $e) {throw new CmsDocumentVisionAttemptUncertain('Recognition reservation not confirmed.',0,$e);}
    try {
        return cms_external_run_reserved($db,CMS_DOCUMENT_VISION_ATTEMPT,$scope,$page,$actor,$live,static fn()=>null,
            static fn($unused)=>$recognize(),static function(array $result)use($db,$actor,$scope,$page,$persistInside,$live): array {
                // The optional trusted domain writer participates in this
                // completion transaction. It must not commit or perform I/O.
                $accepted=$persistInside===null?$result:$persistInside($result);
                if ($persistInside!==null) $live();
                // Completion confirms acceptance and any requested retention,
                // never publication or a provider billing outcome.
                cms_external_receipt_inside($db,CMS_DOCUMENT_VISION_ATTEMPT,$scope,$page,$actor,'completed',time());
                return $accepted;
            });
    } catch(Throwable $e) {
        // Claimed attempts stay open for reconciliation if completion failed.
        // Never retry on timeout, rejected output, revoked consent or lost commit.
        throw new CmsDocumentVisionAttemptUncertain('Recognition outcome not confirmed; do not resend automatically.',0,$e);
    }
}
