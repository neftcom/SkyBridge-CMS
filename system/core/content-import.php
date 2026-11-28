<?php
require_once __DIR__.'/content.php';

// Internal adapter contract. No public controller, network fetch, publication
// authority or permission delegation. Callers must authorize the source action.
function cms_content_import_hash($value): string {
    if (!is_string($value)||!preg_match('/^[a-f0-9]{64}$/D',$value))
        throw new InvalidArgumentException('Invalid import identity or evidence.');
    return $value;
}
function cms_content_import_body($paragraphs): string {
    if (!is_array($paragraphs)||!array_is_list($paragraphs))
        throw new InvalidArgumentException('Invalid import paragraphs.');
    $body=[];
    foreach($paragraphs as $paragraph) {
        $text=cms_plain_text($paragraph,4000000,true);
        if ($text!=='') $body[]='<p>'.htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>';
    }
    return implode("\n",$body);
}
function cms_content_import_lookup(PDO $db,string $source,string $identity): ?array {
    return cms_query($db,'SELECT r.*,e.type_key,e.state,e.revision FROM core_content_import_receipts r
        LEFT JOIN core_content_entries e ON e.entry_id=r.entry_id WHERE r.source_key=? AND r.source_identity=?',
        [cms_content_key($source),cms_content_import_hash($identity)])->fetch()?:null;
}
function cms_content_import_for_entry(PDO $db,string $id): ?array {
    return cms_query($db,'SELECT source_key,source_identity,evidence_sha256,source_url,created_at
        FROM core_content_import_receipts WHERE entry_id=?',[cms_content_id($id)])->fetch()?:null;
}
// First write claims the source identity before inspecting or writing content.
// The receipt, record, field relations, media index and history commit together.
// A changed source never overwrites an editor's content; review is explicit.
function cms_content_import_draft(PDO $db,string $source,string $identity,string $evidence,array $input,?int $author=null): array {
    $source=cms_content_key($source);$identity=cms_content_import_hash($identity);$evidence=cms_content_import_hash($evidence);
    if (array_diff(array_keys($input),['type_key','type_revision','title','summary','paragraphs','locale','values','sets','source_url']))
        throw new InvalidArgumentException('Unknown import field.');
    $key=cms_content_key($input['type_key']??null);$schema=cms_content_revision($input['type_revision']??null,1);
    $url=cms_material_value('url',$input['source_url']??'');
    $values=$input['values']??[];$sets=$input['sets']??[];
    if (!is_array($values)||!is_array($sets)||!array_is_list($sets))
        throw new InvalidArgumentException('Invalid import field mapping.');
    $title=cms_plain_text($input['title']??null,4096);$summary=cms_plain_text($input['summary']??'',16384,true);
    $body=cms_content_import_body($input['paragraphs']??[]);$locale=cms_language($input['locale']??null);
    if ($db->inTransaction()) throw new LogicException('Import requires its own transaction boundary.');
    return cms_transaction($db,static function(PDO $db) use($source,$identity,$evidence,$key,$schema,$url,$title,$summary,$body,$locale,$values,$sets,$author) {
        $claimed=cms_query($db,'INSERT INTO core_content_import_receipts(source_key,source_identity,evidence_sha256,source_url,created_at)
            VALUES(?,?,?,?,?) ON CONFLICT(source_key,source_identity) DO NOTHING',[$source,$identity,$evidence,$url,time()])->rowCount()===1;
        if (!$claimed) {
            $r=cms_content_import_lookup($db,$source,$identity);
            if (!$r||$r['entry_id']===null) throw new DomainException('Imported content was removed; review the original receipt.');
            if ($r['type_key']!==$key) throw new DomainException('Source already belongs to another content type.');
            return ['entry_id'=>$r['entry_id'],'type_key'=>$r['type_key'],'created'=>false,'source_changed'=>!hash_equals($r['evidence_sha256'],$evidence)];
        }
        $type=cms_content_type($db,$key);
        if (!$type||!(int)$type['enabled']||(int)$type['revision']!==$schema)
            throw new DomainException('Content type unavailable or changed. Reopen import.');
        $fields=array_filter(cms_content_fields($db,$key),static fn($f)=>!(int)$f['archived']);
        if (array_diff_key($values,$fields)) throw new InvalidArgumentException('Unknown or archived import field.');
        $id=cms_content_save($db,[
            'type_key'=>$key,'type_revision'=>$schema,'entry_id'=>'','revision'=>0,
            'title'=>$title,'summary'=>$summary,'body'=>$body,'locale'=>$locale,'state'=>'draft',
            'publish_at'=>0,'values'=>$values+array_fill_keys(array_keys($fields),''),'sets'=>$sets
        ],$author);
        if (cms_query($db,'UPDATE core_content_import_receipts SET entry_id=? WHERE source_key=? AND source_identity=? AND entry_id IS NULL',
            [$id,$source,$identity])->rowCount()!==1) throw new LogicException('Import receipt not finalized.');
        return ['entry_id'=>$id,'type_key'=>$key,'created'=>true,'source_changed'=>false];
    });
}
