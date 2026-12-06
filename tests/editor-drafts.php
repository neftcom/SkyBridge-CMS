<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once __DIR__.'/diagnostic-log-fixture.php';
$assertDiagnostics=fixture_diagnostic_log(['SPS: published record retained an unremoved editor draft']);
$root=sys_get_temp_dir().'/sps-drafts-'.bin2hex(random_bytes(8));define('DR',$root);
require dirname(__DIR__).'/system/editor-drafts.php';
$count=0;
function draft_check($ok,string $message) {global $count;if (!$ok) throw new LogicException($message);++$count;}
function draft_reject(callable $fn) {try {$fn();} catch (RuntimeException|InvalidArgumentException $error) {draft_check(true,'rejected invalid operation');return;}throw new LogicException('Invalid draft accepted');}
function draft_cleanup($dir) {foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f) {if($f->isDir()&&!$f->isLink())draft_cleanup($f->getPathname());else unlink($f->getPathname());}rmdir($dir);}
mkdir($root,0700);mkdir($root.'/data',0700);
try {
    foreach ([['page','fixture'],['template','base-minimal/site/page.php'],['template','base-minimal/components/file-upload.php']] as [$kind,$id]) {
        $context=sps_editor_draft_context(['kind'=>$kind,'mode'=>'edit','id'=>$id,'base'=>str_repeat('a',64)]);
        $field=$kind==='page'?'editor':'source';$data=[$field=>['<p>Черновик</p>']];
        draft_check(sps_editor_draft_read($context)['draft']===null,'Empty draft');
        $saved=sps_editor_draft_put($context,$data,'');$loaded=sps_editor_draft_read($context);
        draft_check($loaded['revision']===$saved['revision'] && $loaded['draft']['data']===$data,'Roundtrip');
        draft_reject(fn()=>sps_editor_draft_put($context,$data,''));
        draft_reject(fn()=>sps_editor_draft_put($context,['csrf'=>['secret']],$saved['revision']));
        $newer=sps_editor_draft_put($context,[$field=>['Changed']],$saved['revision']);
        draft_reject(fn()=>sps_editor_draft_drop($context,$saved['revision']));
        if ($kind==='template') {
            $history=sps_editor_template_history($context);
            draft_check(isset($history[$saved['revision']])&&$history[$saved['revision']]['base']===$context['base'],'Previous revision retained');
            draft_check(sps_editor_template_history_read($context,$saved['revision'])['data']===$data,'Archived source roundtrip');
            draft_reject(fn()=>sps_editor_template_history_read($context,str_repeat('0',64)));
        }
        $stale=$context;$stale['base']=str_repeat('b',64);
        draft_reject(fn()=>sps_editor_draft_put($stale,$data,$newer['revision']));
        draft_reject(fn()=>sps_editor_draft_drop($stale,$newer['revision'],true));
        draft_check(sps_editor_draft_read($stale)['draft']['context']['base']===$context['base'],'Stale draft readable');
        sps_editor_draft_drop($context,$newer['revision']);draft_check(sps_editor_draft_read($context)['draft']===null,'Explicit delete');
        if ($kind==='template') {
            draft_check(sps_editor_template_history_read($context,$newer['revision'])['data']===[$field=>['Changed']],'Deletion archives saved source');
            $restored=sps_editor_draft_put($context,sps_editor_template_history_read($context,$saved['revision'])['data'],'');
            draft_check(sps_editor_draft_read($context)['draft']['data']===$data,'Restore creates a new draft');
            sps_editor_draft_drop($context,$restored['revision']);
            draft_check(count(sps_editor_template_history($context))===3,'All saved versions retained');
        }
    }
    foreach(['../secret.php','base-minimal/../site/page.php','base-minimal/blocks/content/detail.php','base-minimal/template.json'] as $bad) draft_reject(fn()=>sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>$bad,'base'=>str_repeat('a',64)]));
    $context=sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>'base-minimal/site/page.php','base'=>str_repeat('a',64)]);
    draft_reject(fn()=>sps_editor_draft_data($context,[]));
    draft_reject(fn()=>sps_editor_draft_data($context,['source'=>['a','b']]));
    // The target SQLite gate exercises batch conflict and history atomically.
    $other=sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>'base-minimal/site/search.php','base'=>str_repeat('b',64)]);
    $first=sps_editor_draft_put($context,['source'=>['Before one']],'');$second=sps_editor_draft_put($other,['source'=>['Before two']],'');
    draft_reject(fn()=>sps_editor_draft_lock(true,static fn($dir)=>sps_editor_draft_write_locked($dir,[[$context,['source'=>['New one']],$first['revision']],[$other,['source'=>['New two']],'']])));
    draft_check(sps_editor_draft_read($context)['revision']===$first['revision']&&sps_editor_draft_read($other)['revision']===$second['revision'],'Rejected batch preserves all drafts');
    $batch=sps_editor_draft_lock(true,static fn($dir)=>sps_editor_draft_write_locked($dir,[[$context,['source'=>['New one']],$first['revision']],[$other,['source'=>['New two']],$second['revision']]]));
    draft_check(count($batch)===2&&sps_editor_draft_read($other)['draft']['data']===['source'=>['New two']],'Batch commits both drafts');
    draft_check(sps_editor_template_history_read($context,$first['revision'])['data']===['source'=>['Before one']]&&sps_editor_template_history_read($other,$second['revision'])['data']===['source'=>['Before two']],'Both prior versions retained');
    $materialPost=['type_key'=>'forum','entry_id'=>'c-'.str_repeat('a',32),'revision'=>'1','type_revision'=>'2','page'=>['revision'=>'0']];
    $material=sps_editor_draft_from_post('material',$materialPost);
    $materialData=['title'=>['First'],'values[tags][]'=>['','one','two'],'sets[]'=>['main']];
    $m=sps_editor_draft_put($material,$materialData,'');
    draft_check(sps_editor_draft_put($material,$materialData,$m['revision'])===$m,'Identical draft keeps revision and timestamp');
    draft_reject(fn()=>sps_editor_draft_lock(true,static fn($dir)=>sps_editor_draft_write_locked($dir,[[$material,$materialData,$m['revision']],[$material,$materialData,$m['revision']]])));
    $m2=sps_editor_draft_put($material,array_replace($materialData,['title'=>['Second']]),$m['revision']);
    sps_editor_draft_after_publish('material',$materialPost+['draft_revision'=>$m['revision']]);
    draft_check(sps_editor_draft_read($material)['revision']===$m2['revision'],'Publication does not remove a newer draft');
    sps_editor_draft_after_publish('material',$materialPost+['draft_revision'=>$m2['revision']]);
    draft_check(sps_editor_draft_read($material)['draft']===null,'Only matching material draft removed');
    $page=sps_editor_draft_from_post('page',['page'=>'sample','page_revision'=>str_repeat('c',64)]);
    draft_check($page['mode']==='edit' && $page['id']==='sample','Page context');
    $tabs=['tab_title[]'=>['A'],'tab_id[]'=>['a'],'tab_html[]'=>['<p>Text</p>'],'tab_blocks[]'=>['[]'],'tab_appearance[]'=>['standard'],'tab_uid[]'=>['']];
    $saved=sps_editor_draft_put($page,$tabs,'');
    draft_reject(fn()=>sps_editor_draft_put($page,array_replace($tabs,['tab_html[]'=>[]]),$saved['revision']));
    sps_editor_draft_after_publish('page',['page'=>'sample','page_revision'=>str_repeat('c',64),'draft_revision'=>$saved['revision']]);
    draft_check(sps_editor_draft_read($page)['draft']===null,'Successful publication removes only matching draft');
    foreach(['newstape','jobs','scientific','events'] as $kind) draft_reject(fn()=>sps_editor_draft_context(['kind'=>$kind,'mode'=>'new','id'=>'','base'=>'']));
    $new=sps_editor_draft_context(['kind'=>'page','mode'=>'new','id'=>'','base'=>'']);
    $saved=sps_editor_draft_put($new,['editor'=>['Draft']],'');
    draft_reject(fn()=>sps_editor_draft_put($new,['related_json'=>['[null]']],$saved['revision']));
    draft_reject(fn()=>sps_editor_draft_context(['kind'=>'page','mode'=>'edit','id'=>'../secret','base'=>str_repeat('a',64)]));
    $dir=sps_private_area('editor-drafts');
    draft_check((fileperms($dir)&0777)===0700,'Private directory');
    foreach(glob($dir.'/*.json') ?: [] as $path) draft_check((fileperms($path)&0077)===0,'Private file');
    // Reuse the ordinary-file lock contract; a bad lock or draft path
    // must fail without blocking or overwriting anything.
    $lock=$dir.'/write.lock';unlink($lock);mkdir($lock);
    draft_reject(fn()=>sps_editor_draft_read($new));
    rmdir($lock);
    $missing=sps_editor_draft_context(['kind'=>'page','mode'=>'edit','id'=>'missing','base'=>str_repeat('d',64)]);
    $bad=$dir.'/'.sps_editor_draft_key($missing).'.json';
    mkdir($bad);
    draft_reject(fn()=>sps_editor_draft_read($missing));
    rmdir($bad);
    draft_check(sps_editor_draft_read($new)['revision']===$saved['revision'],'Other draft preserved after bad lock and path');
    $assertDiagnostics();
    echo "PASS: $count draft storage, conflicts, recovery, field restrictions and cleanup checks.\n";
} finally {draft_cleanup($root);}
