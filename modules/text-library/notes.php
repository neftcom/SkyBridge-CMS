<?php
require_once __DIR__.'/research.php';

// Notes never enter public browse, search, shared source text or AI context.
// All web callers establish the account/placement ACL through the core.
function mod_text_library__note_target(PDO $db,string $collection,int $work,int $edition,int $section): ?array {
    mod_text_library__transaction($db);
    if($work<1||$edition<1||$section<1) return null;
    $w=mod_text_library__row($db,'work',$work);$e=mod_text_library__row($db,'edition',$edition);$s=mod_text_library__row($db,'section',$section);$cache=[];
    if(!$w||!$e||!$s||($collection!==''&&$collection!==$w['collection'])||(int)$e['work_id']!==$work||(int)$s['edition_id']!==$edition||$e['state']!=='published'||
        !mod_text_library__work_model($db,$w)||mod_text_library__visible_path($db,$s,$cache)===null) return null;
    return ['work'=>$work,'edition'=>$edition,'section'=>$section,'section_revision'=>(int)$s['revision'],'edition_revision'=>(int)$e['revision'],'entry_revision'=>(int)($s['entry_revision']??0)];
}
function mod_text_library__note_key(int $actor,array $target): array {
    if($actor<1) throw new DomainException('Account required.');
    return [$actor,$target['section'],$target['section_revision'],$target['edition_revision'],$target['entry_revision']];
}
function mod_text_library__note(PDO $db,int $actor,array $target): ?array {
    mod_text_library__transaction($db);
    return cms_query($db,'SELECT body,revision,updated_at FROM mod_text_library__notes WHERE account_id=? AND section_id=? AND section_revision=? AND edition_revision=? AND entry_revision=?',mod_text_library__note_key($actor,$target))->fetch()?:null;
}
function mod_text_library__note_write(PDO $db,int $actor,array $target,int $revision,string $action,$body=null): void {
    mod_text_library__transaction($db);$key=mod_text_library__note_key($actor,$target);
    $where='account_id=? AND section_id=? AND section_revision=? AND edition_revision=? AND entry_revision=?';
    if($action==='library_note_delete') {
        if($revision<1||cms_query($db,'DELETE FROM mod_text_library__notes WHERE '.$where.' AND revision=?',[...$key,$revision])->rowCount()!==1) throw new DomainException('Note changed.');
        return;
    }
    if($action!=='library_note_save') throw new InvalidArgumentException('Unknown note action.');
    $body=cms_plain_text($body,16384);$now=time();
    if($revision===0) {
        if(cms_query($db,'INSERT INTO mod_text_library__notes(account_id,section_id,section_revision,edition_revision,entry_revision,body,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?) ON CONFLICT(account_id,section_id,section_revision,edition_revision,entry_revision) DO NOTHING',[...$key,$body,$now,$now])->rowCount()!==1) throw new DomainException('Note changed.');
    } elseif($revision<1||cms_query($db,'UPDATE mod_text_library__notes SET body=?,revision=revision+1,updated_at=max(updated_at,?) WHERE '.$where.' AND revision=?',[$body,$now,...$key,$revision])->rowCount()!==1) throw new DomainException('Note changed.');
}
function mod_text_library__notes_render(PDO $db,array $blocks,object $page,?int $actor): array {
    $out=[];
    foreach($blocks as $block) {
        $model=null;
        if($actor!==null) {
            $id=(int)$block['id'];$fixed=mod_text_library__collection($block['config']['collection']??'');
            $form=cms_block_form($block,$actor);
            if($form['allowed']) {
                try {$model=['research'=>mod_text_library__research_model($db,$block,$form,$actor)];}
                catch(Throwable $e) {error_log('CMS: private research model unavailable: '.get_class($e));}
            }
            if($form['allowed']&&($_GET['tlq_'.$id]??'')==='') {
                $target=mod_text_library__note_target($db,$fixed!==''?$fixed:mod_text_library__collection($_GET['tlc_'.$id]??''),mod_text_library__integer($_GET['tlw_'.$id]??0),mod_text_library__integer($_GET['tle_'.$id]??0),mod_text_library__integer($_GET['tls_'.$id]??0));
                if($target!==null) {
                    $model=['form'=>$form,'target'=>$target,'note'=>mod_text_library__note($db,$actor,$target)]+($model??[]);
                    try {$model['ai_stamp']=cms_ai_permission_stamp('text-library','library-reading');} catch(Throwable $e) {$model['ai_stamp']=null;}
                    $model['ai_grants']=mod_text_library__ai_grants($db,$target['work']);
                    $request=mod_text_library__integer($_GET['tlai_'.$id]??0);
                    if($request) {
                        $row=mod_text_library__ai_row($db,$actor,$id,$target['section'],$request);
                        if($row) $model['ai_row']=$row+['phase'=>cms_external_attempt_phase($db,'text-library.reading',mod_text_library__ai_scope($actor,$id),$row['request_key'])];
                    }
                }
            }
        }
        $out[]=['model'=>$model,'failed'=>0];
    }
    return $out;
}
function mod_text_library__note_action(array $block,object $user,string $action,array $post): array {
    if(in_array($action,['library_research_start','library_research_step','library_research_abandon','library_research_delete'],true)) return mod_text_library__research_action($block,$user,$action,$post);
    if($action==='library_ai_ask') return mod_text_library__ai_action($block,$user,$post);
    require_once DR.'/system/core/block-actor.php';
    require_once DR.'/system/content-backup.php';
    require_once DR.'/system/core/site-section-routes.php';
    if(!in_array($action,['library_note_save','library_note_delete'],true)) throw new DomainException('Unknown library action.');
    $lock=sps_backup_lock(false);
    try {
        $db=cms_module_db('text-library');
        return cms_transaction($db,static function(PDO $db)use($block,$user,$action,$post): array {
            if(!cms_block_actor_current($db,$block,$user)||!cms_content_page_scope_allowed($db,$block['page_uid'],$user->id,cms_site_section_host_key())) throw new DomainException('Placement changed.');
            $work=mod_text_library__integer($post['work']??null,1);$edition=mod_text_library__integer($post['edition']??null,1);$section=mod_text_library__integer($post['section']??null,1);
            $target=mod_text_library__note_target($db,mod_text_library__collection($block['config']['collection']??''),$work,$edition,$section);
            if(!$target) throw new DomainException('Source unavailable.');
            foreach(['section_revision','edition_revision','entry_revision'] as $key) if($target[$key]!==mod_text_library__integer($post[$key]??null)) throw new DomainException('Source changed.');
            mod_text_library__note_write($db,$user->id,$target,mod_text_library__integer($post['note_revision']??null),$action,$post['body']??null);
            $id=(int)$block['id'];
            return ['result'=>'saved','params'=>['tlw_'.$id=>$work,'tle_'.$id=>$edition,'tls_'.$id=>$section]];
        });
    } finally {fclose($lock);}
}
