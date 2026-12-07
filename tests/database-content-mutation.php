<?php
// SPDX-License-Identifier: MIT
// Native shared-content fixture companion; no installed-site database.
if(PHP_SAPI!=='cli'||!function_exists('cr_check')) exit(2);
require_once dirname(__DIR__).'/system/core/content-admin.php';

function cr_mutation_reject(callable $fn,string $label): void {
    try {$fn();} catch(DomainException|InvalidArgumentException $e) {cr_check(true,$label);return;}
    throw new LogicException('Expected content mutation rejection: '.$label);
}
function cr_mutation_checks(PDO $db,string $type): void {
    global $n;$start=$n;
    $options=[];for($i=0;$i<201;++$i) $options[sprintf('o%03d',$i)]='Option '.$i;
    $text=static function(array $rows): string {
        $out=[];foreach($rows as $id=>$title) $out[]=$id.' | '.$title;
        return implode("\n",$out);
    };
    $revision=static fn()=>(int)cms_content_type($db,$type)['revision'];
    $save=static fn(array $rows)=>cms_content_field_save($db,[
        'type_key'=>$type,'field_key'=>'quality','type_revision'=>$revision(),
        'title'=>'Quality','field_type'=>'choices','public'=>1,'searchable'=>1,'options_text'=>$text($rows)
    ]);
    $save($options);
    $field=cms_content_field($db,$type,'quality');
    cr_check(count($field['options'])===201&&array_keys($field['options'])===array_keys($options),'large choice catalogue retained and ordered');
    cr_check(cms_content_field($db,$type,'missing')===null&&cms_content_field($db,$type,'day')===cms_content_fields($db,$type)['day'],'point field reader parity');
    $fields=['quality'=>$field];$entry=cr_id(1);
    cms_transaction($db,static function(PDO $db) use($type,$entry,$fields): void {
        $values=cms_content_validate_values($db,$fields,['quality'=>['o200','o000']],false,$entry);
        cms_content_write_values($db,$type,$entry,$fields,$values);
    });
    $model=cms_content_values($db,$type,$entry,true,true,'de');
    cr_check($model['quality']['value']==="Option 200\nOption 0"&&$model['quality']['choice_labels']===['Option 200','Option 0'],'native typed batch value projection');
    $rev=$revision();$bad=$options;unset($bad['o000']);
    cr_mutation_reject(static fn()=>$save($bad),'referenced option deletion refused');
    cr_check($revision()===$rev&&cms_content_field($db,$type,'quality')===$field,'failed choice update leaves definition and revision intact');
    $changed=$options;unset($changed['o100']);$changed['o000']='Changed';$changed['o201']='New';
    $save($changed);
    $field=cms_content_field($db,$type,'quality');
    cr_check(array_keys($field['options'])===array_keys($changed)&&$field['options']['o000']['title']==='Changed','bounded option delta and order');
    cr_check(cms_content_values($db,$type,$entry)['quality']['value']==="o200\no000",'stored choice identities survive definition edits');
    $param='@'.$field['parameter_key'];
    $filtered=cms_content_filter_fields($db,'',[['field'=>$param]],true);
    cr_check(isset($filtered[$param]['options']['o200'],$filtered[$param]['options']['o201'])&&!isset($filtered[$param]['options']['o100']),'mixed-type choice filter uses native typed join');

    cms_content_set_save($db,['set_key'=>'mut-source','kind'=>'catalog','title'=>'Source','revision'=>0]);
    cms_content_set_save($db,['set_key'=>'mut-target','kind'=>'catalog','title'=>'Target','revision'=>0]);
    cms_transaction($db,static function(PDO $db): void {
        cms_content_write_members($db,cr_id(1),['mut-source']);
        cms_content_write_members($db,cr_id(2),['mut-source']);
    });
    $groups=cms_content_group_revisions($db,['mut-target','mut-source','mut-missing','mut-target']);ksort($groups,SORT_STRING);
    cr_check($groups===['mut-source'=>1,'mut-target'=>1],'selected group revision projection');
    $groupChange=static fn(array $selected,string $op='add')=>cms_editor_group_selection($db,[
        'type_key'=>$type,'cset'=>'mut-source','selected'=>$selected,'group_target'=>'mut-target:1','group_action'=>$op
    ]);
    $before=cms_content_members_many($db,[cr_id(1),cr_id(2),cr_id(9)]);
    $counts=static fn()=>[(int)cms_query($db,"SELECT count(*) FROM core_history_snapshots WHERE kind='material' AND subject IN (?,?)",[cr_id(1),cr_id(2)])->fetchColumn(),
        (int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE kind='document.material.finalized' AND subject IN (?,?)",[cr_id(1),cr_id(2)])->fetchColumn()];
    $initial=$counts();
    cr_mutation_reject(static fn()=>$groupChange([cr_id(1)=>1,cr_id(2)=>2]),'stale later member preflight rejected');
    cr_check(cms_content_members_many($db,[cr_id(1),cr_id(2),cr_id(9)])===$before&&$counts()===$initial,'failed batch leaves rows and receipts unchanged');
    $groupChange([cr_id(1)=>1,cr_id(2)=>1]);
    cr_check(cms_content_members_many($db,[cr_id(1),cr_id(2)])===[cr_id(1)=>['mut-source','mut-target'],cr_id(2)=>['mut-source','mut-target']],'bulk membership result');
    cr_check((int)cms_content_entry($db,cr_id(1))['revision']===2&&(int)cms_content_entry($db,cr_id(2))['revision']===2&&$counts()===[$initial[0]+2,$initial[1]+2],'one revision/history/event per changed object');
    $unchanged=$counts();$groupChange([cr_id(1)=>2,cr_id(2)=>2]);
    cr_check($counts()===$unchanged&&(int)cms_content_entry($db,cr_id(1))['revision']===2,'unchanged group batch writes nothing');
    $groupChange([cr_id(1)=>2,cr_id(2)=>2],'remove');
    cr_check(cms_content_members_many($db,[cr_id(1),cr_id(2),cr_id(9)])===$before,'batch removal preserves source memberships');
    // Both direct and pinned placement identities prevent deletion. Use the
    // ordinary page and placement writers, not a bypass of constraints.
    require_once dirname(__DIR__).'/system/core/pages.php';
    require_once dirname(__DIR__).'/system/core/placement-write.php';
    $uid=str_repeat('a',32);
    $id=cms_transaction($db,static function(PDO $db) use($uid,$type): string {
        cms_page_store_inside($db,$uid,0,['slug'=>'native-content-mutation','name'=>'Fixture','title'=>'Fixture','access'=>1,
            'published'=>1,'sitemap'=>1,'modified'=>1,'body_json'=>cms_content_page_empty_body()]);
        $entry=cms_content_insert_object($db,$type,null,['title'=>'Archive','body'=>'','locale'=>'en','state'=>'archived']);
        $config=['type'=>$type,'set'=>'mut-target','view'=>'list','pin'=>cr_id(1)."\n".$entry];
        cms_placement_store_inside($db,$uid,'@content',0,0,['scope_key'=>cms_content_selection_scope($config),'position'=>1,'config'=>$config,'enabled'=>1]);
        return $entry;
    });
    $deleteGroup=static fn()=>cms_content_set_delete($db,['set_key'=>'mut-target','revision'=>1,'confirm_remove'=>'1']);
    $deleteEntry=static fn()=>cms_content_delete($db,['entry_id'=>$id,'revision'=>1,'confirm_remove'=>'1']);
    cr_mutation_reject($deleteGroup,'placement group reference retained');
    cr_mutation_reject($deleteEntry,'placement pin retained');
    $block=cms_query($db,'SELECT id FROM core_page_blocks WHERE page_uid=?',[$uid])->fetchColumn();
    $change=static function(array $config,int $rev) use($db,$uid,$block): void {
        cms_transaction($db,static fn(PDO $db)=>cms_placement_store_inside($db,$uid,'@content',(int)$block,$rev,
            ['scope_key'=>cms_content_selection_scope($config),'config'=>$config]));
    };
    $change(['type'=>$type,'set'=>'mut-target','view'=>'component','entry'=>$id],1);
    cr_mutation_reject($deleteEntry,'direct placement object reference retained');
    $change(['type'=>$type,'set'=>'','view'=>'list'],2);
    $deleteGroup();cr_check(cms_content_group_revisions($db,['mut-target'])===[],'unused group deleted');
    cr_check($deleteEntry()===$type&&cms_content_entry($db,$id)===null,'unreferenced archived material deleted');
    echo 'DATABASE_CONTENT_MUTATION=PASS checks='.($n-$start).PHP_EOL;
}
