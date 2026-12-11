<?php
require_once __DIR__.'/content.php';

// Trusted adapter API: caller authorizes; no fetch or publishing.
function cms_content_import_hash($value): string {
    if (!is_string($value)||!preg_match('/^[a-f0-9]{64}$/D',$value))
        throw new InvalidArgumentException('Invalid import identity or evidence.');
    return $value;
}
function cms_content_import_body($paragraphs): string {
    if (!is_array($paragraphs)||!array_is_list($paragraphs))
        throw new InvalidArgumentException('Invalid import paragraphs.');
    $body='';
    foreach($paragraphs as $paragraph) {
        $text=cms_plain_text($paragraph,4000000,true);
        if ($text==='') continue;
        $body.=($body===''?'':"\n").'<p>'.htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>';
        if (strlen($body)>4000000) throw new InvalidArgumentException('Editorial body too large.');
    }
    return $body;
}
// Typed document blocks are rendered here, never accepted as model HTML.
// The ordinary material writer still applies its full editorial validator.
function cms_content_import_structured_body($document): string {
    require_once __DIR__.'/document-structure.php';
    $doc=cms_document_structure($document);$out=[];$bytes=0;$hasText=false;
    $text=static function(string $value) use(&$hasText): string {
        if ($value!=='') $hasText=true;
        return nl2br(htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),false);
    };
    foreach($doc['pages'] as $page) foreach($page['blocks'] as $block) {
        $html='';
        if ($block['type']==='table') {
            $html='<table><tbody>';
            foreach($block['rows'] as $row) {
                $html.='<tr>';foreach($row as $cell) $html.='<td>'.$text($cell).'</td>';$html.='</tr>';
            }
            $html.='</tbody></table>';
        } else {
            $value=$text($block['text']);if ($value==='') continue;
            $html=match($block['type']) {
                'heading'=>'<h2>'.$value.'</h2>',
                'figure-caption'=>'<p><em>'.$value.'</em></p>',
                default=>'<p>'.$value.'</p>'
            };
        }
        $bytes+=strlen($html)+($out?1:0);
        if ($bytes>4000000) throw new InvalidArgumentException('Editorial body too large.');
        $out[]=$html;
    }
    return $hasText?implode("\n",$out):'';
}
function cms_content_import_receipts(PDO $db,string $source,?array $identities=null): array {
    $source=cms_content_key($source);$out=[];
    $batches=$identities===null?[null]:array_chunk(array_values(array_unique(array_map('cms_content_import_hash',$identities))),400);
    foreach($batches as $batch) {
        $sql='SELECT r.*,e.type_key,e.state,e.revision,e.publish_at FROM core_content_import_receipts r LEFT JOIN core_content_entries e ON e.entry_id=r.entry_id WHERE r.source_key=?';
        if($batch!==null) $sql.=' AND r.source_identity IN ('.implode(',',array_fill(0,count($batch),'?')).')';
        foreach(cms_query($db,$sql,[$source,...($batch??[])]) as $r) $out[$r['source_identity']]=$r;
    }
    return $out;
}
function cms_content_import_lookup(PDO $db,string $source,string $identity): ?array {
    return cms_query($db,'SELECT r.*,e.type_key,e.state,e.revision FROM core_content_import_receipts r
        LEFT JOIN core_content_entries e ON e.entry_id=r.entry_id WHERE r.source_key=? AND r.source_identity=?',
        [cms_content_key($source),cms_content_import_hash($identity)])->fetch()?:null;
}
function cms_content_import_alias_hash(string $alias): string {
    return hash('sha256',$alias);
}
function cms_content_import_alias_map(PDO $db,string $source,?array $hashes=null): array {
    $source=cms_content_key($source);$out=[];
    $batches=$hashes===null?[null]:array_chunk(array_values(array_unique(array_map('cms_content_import_hash',$hashes))),400);
    foreach($batches as $batch) {
        $sql='SELECT alias_hash,source_identity FROM core_content_import_aliases WHERE source_key=?';
        if($batch!==null) $sql.=' AND alias_hash IN ('.implode(',',array_fill(0,count($batch),'?')).')';
        foreach(cms_query($db,$sql,[$source,...($batch??[])]) as $r) $out[$r['alias_hash']]=$r['source_identity'];
    }
    return $out;
}
function cms_content_import_for_entry(PDO $db,string $id): ?array {
    return cms_query($db,'SELECT source_key,source_identity,evidence_sha256,source_url,created_at
        FROM core_content_import_receipts WHERE entry_id=?',[cms_content_id($id)])->fetch()?:null;
}
// Claim first; commit receipt and record together. Never overwrite.
function cms_content_import_draft(PDO $db,string $source,string $identity,string $evidence,array $input,?int $author=null): array {
    $source=cms_content_key($source);$identity=cms_content_import_hash($identity);$evidence=cms_content_import_hash($evidence);
    if (array_diff(array_keys($input),['type_key','type_revision','title','summary','paragraphs','document','locale','values','sets','source_url','aliases']))
        throw new InvalidArgumentException('Unknown import field.');
    $key=cms_content_key($input['type_key']??null);$schema=cms_content_revision($input['type_revision']??null,1);
    $url=cms_material_value('url',$input['source_url']??'');
    $values=$input['values']??[];$sets=$input['sets']??[];
    if (!is_array($values)||!is_array($sets)||!array_is_list($sets))
        throw new InvalidArgumentException('Invalid import field mapping.');
    $aliases=$input['aliases']??[];
    if (!is_array($aliases)||!array_is_list($aliases)) throw new InvalidArgumentException('Invalid import aliases.');
    $aliases=array_values(array_unique(array_map('cms_content_import_hash',$aliases)));
    $title=cms_plain_text($input['title']??null,4096);$summary=cms_plain_text($input['summary']??'',16384,true);
    if (array_key_exists('document',$input)&&array_key_exists('paragraphs',$input))
        throw new InvalidArgumentException('Choose one import body representation.');
    $body=array_key_exists('document',$input)?cms_content_import_structured_body($input['document']):cms_content_import_body($input['paragraphs']??[]);
    if (array_key_exists('document',$input)&&$body==='') throw new DomainException('No recognized text to import.');
    $locale=cms_content_language_code($input['locale']??null);
    // A trusted importer may join an existing writer transaction to bind
    // source authorization and the new canonical document to one snapshot.
    $write=static function(PDO $db) use($source,$identity,$evidence,$key,$schema,$url,$title,$summary,$body,$locale,$values,$sets,$author,$aliases): array {
        $claimed=cms_query($db,'INSERT INTO core_content_import_receipts(source_key,source_identity,evidence_sha256,source_url,created_at)
            VALUES(?,?,?,?,?) ON CONFLICT(source_key,source_identity) DO NOTHING',[$source,$identity,$evidence,$url,time()])->rowCount()===1;
        if (!$claimed) {
            $r=cms_content_import_lookup($db,$source,$identity);
            if (!$r||$r['entry_id']===null) throw new DomainException('Imported content was removed; review the original receipt.');
            if ($r['type_key']!==$key) throw new DomainException('Source already belongs to another content type.');
            return ['entry_id'=>$r['entry_id'],'type_key'=>$r['type_key'],'created'=>false,'source_changed'=>!hash_equals($r['evidence_sha256'],$evidence)];
        }
        foreach($aliases as $alias) {
            if (cms_query($db,'INSERT INTO core_content_import_aliases(source_key,alias_hash,source_identity) VALUES(?,?,?)
                ON CONFLICT(source_key,alias_hash) DO NOTHING',[$source,$alias,$identity])->rowCount()!==1)
                throw new DomainException('Source alias already belongs to another import receipt.');
        }
        $type=cms_content_type($db,$key);
        if (!$type||!(int)$type['enabled']||(int)$type['revision']!==$schema)
            throw new DomainException('Content type unavailable or changed. Reopen import.');
        $id=cms_content_create($db,$type,compact('title','summary','body','locale','values','sets'),$author);
        if (cms_query($db,'UPDATE core_content_import_receipts SET entry_id=? WHERE source_key=? AND source_identity=? AND entry_id IS NULL',
            [$id,$source,$identity])->rowCount()!==1) throw new LogicException('Import receipt not finalized.');
        return ['entry_id'=>$id,'type_key'=>$key,'created'=>true,'source_changed'=>false];
    };
    return $db->inTransaction()?$write($db):cms_transaction($db,$write);
}
