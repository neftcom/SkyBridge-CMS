<?php
// Continuation of the real library fixture; shared transaction and identities.
if(PHP_SAPI!=='cli'||!function_exists('ck')||!isset($browse,$tx,$db)) exit(2);
$tx(fn(PDO $db)=>mod_text_library__align($db,$leaf,$trLeaf,1,1,'partial'));
$r=$browse($sel);ck(count($r['readings'])===2&&$r['readings'][1]['relation']==='partial'&&$r['readings'][1]['text']==='Перевод рукописи','parallel explicit translation');
ck(count($browse(['q'=>'рукописи'])['hits'])===1,'Cyrillic indexed text search');
ck(count($browse(['q'=>'КОПИ'])['hits'])===1,'case-folded substring');
ck(count($browse(['q'=>'ру'])['hits'])===1,'short term');
ck(count($browse(['q'=>'рукописи translation'])['hits'])===1,'bibliographic and body terms');
ck(count($browse(['q'=>'PRIVATE'])['hits'])===0,'rights evidence not indexed');
ck(cms_query($db,'SELECT count(*) FROM mod_text_library__search_ready')->fetchColumn()==2,'index ready at release');
ck((int)cms_query($db,'SELECT count(*) FROM mod_text_library__search_postings WHERE gram=?',[cms_search_index_revision()])->fetchColumn()>0,'normalization revision marked');
$tx(fn(PDO $db)=>cms_query($db,'DELETE FROM mod_text_library__search_postings WHERE gram=? AND section_id IN (SELECT id FROM mod_text_library__sections WHERE edition_id=?)',[cms_search_index_revision(),$tr]));
try {$browse(['q'=>'рукописи']);throw new LogicException('Stale Unicode index accepted');}
catch(RuntimeException $e) {ck(str_contains($e->getMessage(),'requires owner rebuild'),'stale index refused before candidate matching');}
reject(fn()=>$tx(fn(PDO $db)=>mod_text_library__index_verify_edition($db,$tr,3)));
$tx(fn(PDO $db)=>mod_text_library__index_edition($db,$tr,3));
$tx(fn(PDO $db)=>mod_text_library__index_verify_edition($db,$tr,3));
reject(fn()=>$tx(fn(PDO $db)=>mod_text_library__index_verify_edition($db,$tr,2)));
ck(count($browse(['q'=>'рукописи'])['hits'])===1,'rebuild idempotent');
// A valid marker must not conceal a missing or injected ordinary posting.
$gram=cms_query($db,'SELECT gram FROM mod_text_library__search_postings WHERE section_id=? AND gram<>? ORDER BY gram LIMIT 1',[$trLeaf,cms_search_index_revision()])->fetchColumn();
ck(is_string($gram)&&str_starts_with($gram,'g:'),'ordinary search posting exists');
$tx(fn(PDO $db)=>cms_query($db,'DELETE FROM mod_text_library__search_postings WHERE section_id=? AND gram=?',[$trLeaf,$gram]));
reject(fn()=>$tx(fn(PDO $db)=>mod_text_library__index_verify_edition($db,$tr,3)));
$tx(fn(PDO $db)=>mod_text_library__index_edition($db,$tr,3));
$tx(fn(PDO $db)=>mod_text_library__index_verify_edition($db,$tr,3));
$tx(fn(PDO $db)=>cms_query($db,'INSERT INTO mod_text_library__search_postings(gram,section_id) VALUES(?,?)',['g:!fixture!',$trLeaf]));
reject(fn()=>$tx(fn(PDO $db)=>mod_text_library__index_verify_edition($db,$tr,3)));
$tx(fn(PDO $db)=>mod_text_library__index_edition($db,$tr,3));
$tx(fn(PDO $db)=>mod_text_library__index_verify_edition($db,$tr,3));
ck(count($browse(['q'=>'рукописи'])['hits'])===1,'exact verified postings restored');
$api=require DR.'/modules/text-library/api.php';$input=$sel+['collection'=>'','number'=>1,'size'=>20,'comparison'=>1,'q'=>''];$projected=$tx(fn(PDO $db)=>$api['browse']($db,[$input],null))[0];
require_once DR.'/system/core/api.php';
ck(cms_core_api_type($projected,$m['provides_operations']['browse']['result']),'typed API result');
$renderedIdentity=$projected;
foreach(['work','edition','section'] as $key) $renderedIdentity[$key]=$projected[$key][0]??null;
ck(mod_text_library__public_identity($renderedIdentity)===$identity,'wire-to-view identity parity');
foreach([['work'=>$work],['work'=>$work,'edition'=>$ed],$sel] as $input) {
    $row=$browse($input);
    $item=mod_text_library__public_identity($row);
    ck($item!==null&&in_array($item['kind'],['text-library.work','text-library.edition','text-library.section'],true),'resolved resource identity');
    $matches=array_values(array_filter($discovery(),static fn($candidate)=>$candidate['kind']===$item['kind']&&$candidate['params']===$item['params']));
    ck(count($matches)===1&&$matches[0]['title']===$item['title'],'exact reader/catalogue metadata parity');
}
// Two late manuscript witnesses may contain only scans, not a transcription.
$witness=$tx(fn(PDO $db)=>mod_text_library__save_edition($db,array_replace($fields,['title'=>'Later copy','kind'=>'witness','date_note'=>'17th century, uncertain'])));
$manifest=[['key'=>'leaf','parent'=>'volume','position'=>1,'reference'=>'f.1r','label'=>'Leaf 1 recto','entry_id'=>$a,'entry_revision'=>1],['key'=>'volume','position'=>1,'reference'=>'I','label'=>'Volume I']];
$ids=$tx(fn(PDO $db)=>mod_text_library__import_sections($db,$witness,1,json_encode($manifest,JSON_THROW_ON_ERROR)));
ck((int)mod_text_library__row($db,'section',$ids['leaf'])['parent_id']===$ids['volume'],'out-of-order parent keys imported');
reject(fn()=>$tx(fn(PDO $db)=>mod_text_library__import_sections($db,$witness,3,json_encode($manifest,JSON_THROW_ON_ERROR))));
ck((int)mod_text_library__row($db,'edition',$witness)['revision']===3,'duplicate import rolls back');
$draft=$tx(fn(PDO $db)=>mod_text_library__save_edition($db,array_replace($fields,['title'=>'Draft text import'])));
$import=[['key'=>'text','position'=>1,'reference'=>'T1','label'=>'Imported section','material'=>['type_key'=>'fixture','type_revision'=>1,'title'=>'Imported text','locale'=>'en','paragraphs'=>['Plain text paragraph.']]]];
$importIds=$tx(fn(PDO $db)=>mod_text_library__import_sections($db,$draft,1,json_encode($import,JSON_THROW_ON_ERROR)));
$imported=mod_text_library__row($db,'section',$importIds['text']);$entry=cms_content_entry($db,$imported['entry_id']);
ck($entry['state']==='draft'&&str_contains($entry['body'],'Plain text paragraph.'),'canonical draft created');
ck(cms_content_import_for_entry($db,$entry['entry_id'])['source_key']==='text-library','shared import receipt');
reject(fn()=>$tx(fn(PDO $db)=>mod_text_library__publish($db,$draft,2,'1')));
reject(fn()=>$tx(fn(PDO $db)=>mod_text_library__import_sections($db,$draft,2,json_encode($import,JSON_THROW_ON_ERROR))));
ck((int)mod_text_library__row($db,'edition',$draft)['revision']===2,'duplicate draft import rollback');
$bad=[['key'=>'root','position'=>2,'reference'=>'II','label'=>'Would be inserted'],['key'=>'cycle-a','parent'=>'cycle-b','position'=>1,'reference'=>'C1','label'=>'Cycle A'],['key'=>'cycle-b','parent'=>'cycle-a','position'=>1,'reference'=>'C2','label'=>'Cycle B']];
reject(fn()=>$tx(fn(PDO $db)=>mod_text_library__import_sections($db,$witness,3,json_encode($bad,JSON_THROW_ON_ERROR))));
ck((int)cms_query($db,'SELECT count(*) FROM mod_text_library__sections WHERE edition_id=?',[$witness])->fetchColumn()===2,'cyclic manifest rolls back valid siblings');
$tx(fn(PDO $db)=>mod_text_library__publish($db,$witness,3,'1'));
$tx(fn(PDO $db)=>mod_text_library__align($db,$leaf,$ids['leaf'],1,1,'uncertain'));
$tx(function(PDO $db)use($work,$ed,$tr,$leaf,$trLeaf,$sel){
    ck(mod_text_library__ai_grants($db,$work)===[],'AI source rights default deny');
    mod_text_library__ai_grant($db,$ed,36,'allow','1','none');
    mod_text_library__ai_grant($db,$tr,3,'allow','1','none');
    reject(fn()=>mod_text_library__ai_grant($db,$tr,3,'allow','1','none'));
    $m=mod_text_library__browse($db,$sel);
    $target=mod_text_library__ai_target($m);$grants=mod_text_library__ai_grants($db,$work);
    $options=mod_text_library__ai_options($m['readings'],$grants);
    ck(array_keys($options)===[$trLeaf],'scan-only source not sent and witness lacks grant');
    $context=mod_text_library__ai_context($target,1,$options,[$trLeaf],1,$m['readings']);
    ck(count($context['materials'])===1&&!str_contains(json_encode($context['materials']),'PRIVATE'),'only selected public text projected');
    $v=mod_text_library__ai_validate(['supported'=>true,'answer'=>'Translation','sources'=>[['id'=>$trLeaf,'evidence'=>'Перевод рукописи']]],$context);
    ck($v['sources'][0]['edition']===$tr&&$v['sources'][0]['quote_start']===0,'verified exact revision citation');
    reject(fn()=>mod_text_library__ai_validate(['supported'=>true,'answer'=>'Invented','sources'=>[['id'=>$trLeaf,'evidence'=>'NOT PRESENT']]],$context));
    reject(fn()=>mod_text_library__ai_context($target,1,$options,[$leaf],1,$m['readings']));
    mod_text_library__ai_grant($db,$tr,3,'deny','1',$grants[$tr]['generation']);
    ck(mod_text_library__ai_options($m['readings'],mod_text_library__ai_grants($db,$work))===[],'revoked AI permission excludes source');
});
$r=$browse($sel);ck(count($r['readings'])===3&&$r['readings'][2]['edition']['kind']==='witness'&&$r['readings'][2]['text']===''&&count($r['readings'][2]['files'])===2,'parallel independent scan-only witness');
ck($r['readings'][2]['citation']!==$r['readings'][0]['citation'],'distinct citations for manuscript witnesses');
$beforeWithdrawal=$generation();
$tx(fn(PDO $db)=>mod_text_library__withdraw($db,$witness,4,'1'));
ck($generation()===$beforeWithdrawal+1,'committed withdrawal notifies core');
ck(!array_filter($discovery(),static fn($r)=>($r['params']['tle']??0)===$witness),'withdrawn edition and sections removed from discovery');
$head=cms_media_record_by_address($db,$f1);
ck(cms_media_expected_head($head,['file_version'=>(string)$head['head_version'],'file_sha256'=>$head['sha256']]),'exact media head');
ck(!cms_media_expected_head($head,['file_version'=>'1']),'incomplete media precondition');
fixture_media_replace($db,$f1,$png.'fixture');
ck(!cms_media_expected_head(cms_media_record_by_address($db,$f1),['file_version'=>(string)$head['head_version'],'file_sha256'=>$head['sha256']]),'changed file head blocked');
$tx(function(PDO $db)use($f1,$head,$png,$leaf){
    $old=cms_media_record_version($db,$f1,(int)$head['head_version'],$head['sha256']);
    ck($old!==null&&(int)$old['head_version']>1,'owner resolves retained exact version');
    $open=cms_file_record_open($db,$old);try{ck(stream_get_contents($open['stream'])===$png,'historical payload verified');}finally{fclose($open['stream']);}
    ck(cms_media_record_version($db,$f1,1,str_repeat('0',64))===null,'wrong historical hash rejected');
    ck(cms_media_record_version($db,$f1,999,$head['sha256'])===null,'missing historical version rejected');
    $pins=mod_text_library__owner_files($db,mod_text_library__row($db,'section',$leaf));
    ck(count($pins)===2&&$pins[0]['url']!==null&&count(array_filter($pins,static fn($p)=>$p['historical']))===1,'owner preview links pin the exact version');
});
$r=$browse($sel);ck(count($r['readings'][0]['files'])===1&&$r['readings'][0]['unavailable_files']===1,'replacement does not silently alter source');
$tx(fn(PDO $db)=>mod_text_library__withdraw($db,$tr,3,'1'));
ck(count($browse($sel)['readings'])===1,'withdrawn translation hidden');
ck(count($browse(['q'=>'рукописи'])['hits'])===0,'withdrawn search posting hidden');
$tx(fn(PDO $db)=>cms_query($db,'UPDATE core_content_entries SET revision=revision+1 WHERE entry_id=?',[$a]));
ck($browse($sel)['mode']==='missing','changed material revision hidden');
$tx(function(PDO $db)use($ed,$leaf): void {
    $sections=cms_query($db,'SELECT * FROM mod_text_library__sections WHERE edition_id=? ORDER BY id',[$ed])->fetchAll();
    $cache=[];$batch=mod_text_library__visibility_batch($db,$sections,$cache,true);
    ck(!isset($batch['paths'][$leaf])&&count($batch['paths'])===count($sections)-1,'fresh batch rejects changed material while keeping structural ancestors');
});
ck($tx(fn(PDO $db)=>mod_text_library__note_target($db,'history',$work,$ed,$leaf))===null,'revoked note target unavailable');
ck(!in_array($leaf,array_column(array_column($browse(['q'=>'Folio'])['hits'],'section'),'id'),true),'stale source excluded from search');
ck($db->query('PRAGMA foreign_key_check')->fetch()===false,'FK integrity');
echo "PASS: $n library domain and source integrity checks.\n";
