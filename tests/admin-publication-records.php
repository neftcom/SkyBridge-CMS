<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/publication.php';
require_once $source.'/system/editor-drafts.php';
require_once $source.'/modules/publication/admin-records.php';
function editor_reject(callable $run): void {
    try {$run();} catch (InvalidArgumentException|RuntimeException $e) {return;}
    throw new LogicException('Unexpected acceptance');
}
$lines=['first^First','second^Second','third^Third'];
check(sps_admin_publication_find('jobs',$lines,['id'=>'second'])['position']===1,'stable ID');
check(sps_admin_publication_find('jobs',array_reverse($lines),['id'=>'first'])['position']===2,'stable after reorder');
check(sps_admin_publication_find('jobs',$lines,['str'=>'2'])['id']==='third','old row bookmark');
check(sps_admin_publication_find('events',['first','second'],['nom_file'=>'second'])['position']===1,'old event bookmark');
foreach ([['id'=>'../bad'],['id'=>[]],['str'=>-1],['str'=>'foo'],['str'=>'99'],['id'=>'gone']] as $query)
    editor_reject(fn()=>sps_admin_publication_find('jobs',$lines,$query));
editor_reject(fn()=>sps_admin_publication_find('jobs',['first^a','first^b'],['id'=>'first']));
check(sps_admin_publication_text('A & B','Title',true)==='A &amp; B','HTML escaping');
editor_reject(fn()=>sps_admin_publication_text("a\nb",'Title'));
editor_reject(fn()=>sps_admin_publication_text('a^b','Title'));
editor_reject(fn()=>sps_admin_publication_text([],'Title'));
editor_reject(fn()=>sps_admin_publication_link('javascript:alert(1)','Link'));
foreach (sps_admin_publication_types() as $kind=>$type) {
    $dir=sps_module_data($kind);
    $lock=sps_storage_lock($dir.'/write.lock',true);
    try {
        $id='shared-editor-fixture-'.$kind;
        $post=[$type['id']=>$id,$type['title']=>'Title & detail','content'=>'<p>New body</p>'];
        if ($type['date']!==null) $post[$type['date']]='01.12.2026';
        if ($kind==='jobs') $post['job_topic']='mines';
        if ($kind==='scientific') $post['link_prev']=sps_science_cover_asset('patent');
        if ($kind==='newstape') $post+=['news_owner'=>str_repeat('b',32),'news_media_form'=>'1','news_attachments'=>['/files/news/fixture.pdf']];
        check(sps_admin_publication_save($kind,false,$post)===$id,'create '.$kind);
        $original=sps_admin_publication_read($kind,sps_admin_publication_find($kind,sps_admin_publication_lines($kind),['id'=>$id]));
        check($original['title']==='Title &amp; detail'&&$original['article']['source_html']==='<p>New body</p>','read '.$kind);
        $edit=$post;
        $edit[$kind==='events'?'nom_file':'id_old']=$id;
        $edit['publication_revision']=sps_editor_publication_revision($kind,$id);
        $edit[$type['id']]=$id.'-renamed';$edit[$type['title']]='Changed title';$edit['content']='<p>Changed body</p>';
        check(sps_admin_publication_save($kind,true,$edit)===$id.'-renamed','edit '.$kind);
        $current=sps_admin_publication_read($kind,sps_admin_publication_find($kind,sps_admin_publication_lines($kind),['id'=>$id.'-renamed']));
        check($current['article']['source_html']==='<p>Changed body</p>','body '.$kind);
        if ($kind==='newstape') check(sps_news_ref($original['row'])===sps_news_ref($current['row'])&&sps_news_attachments_from_row($current['row'])===['/files/news/fixture.pdf'],'news ownership');
        if ($kind==='jobs') check(sps_job_topic($current['row'])==='mines','job topic');
        if ($kind==='scientific') check($current['row'][5]===sps_science_cover_asset('patent'),'science cover');
        if ($kind==='events') check($current['event']['data_event']==='01.12.2026','event date');
        editor_reject(fn()=>sps_admin_publication_save($kind,true,$edit));
        $history=sps_history_current($kind,$id.'-renamed');
        check(is_dir($history['history'])&&str_contains($history['edit'],'&id='.$id.'-renamed'),'history '.$kind);
    } finally {fclose($lock);}
}
echo "PASS: shared publication validation, stable identifiers, all four domain writers, rename, history and attachment ownership.\n";
