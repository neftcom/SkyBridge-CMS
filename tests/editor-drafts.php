<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
$root=sys_get_temp_dir().'/sps-drafts-'.bin2hex(random_bytes(8));define('DR',$root);
require dirname(__DIR__).'/system/editor-drafts.php';
$count=0;
function draft_check($ok,string $message) {global $count;if (!$ok) throw new LogicException($message);++$count;}
function draft_reject(callable $fn) {try {$fn();} catch (RuntimeException|InvalidArgumentException $error) {draft_check(true,'rejected invalid operation');return;}throw new LogicException('Invalid draft accepted');}
function draft_cleanup($dir) {foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f) {if($f->isDir()&&!$f->isLink())draft_cleanup($f->getPathname());else unlink($f->getPathname());}rmdir($dir);}
mkdir($root,0700);mkdir($root.'/data',0700);
try {
    foreach (['page','newstape','jobs','scientific','events'] as $kind) {
        $context=sps_editor_draft_context(['kind'=>$kind,'mode'=>'edit','id'=>'fixture','base'=>str_repeat('a',64)]);
        $field=$kind==='page'?'editor':'content';$data=[$field=>['<p>Черновик</p>']];
        draft_check(sps_editor_draft_read($context)['draft']===null,'Empty draft');
        $saved=sps_editor_draft_put($context,$data,'');$loaded=sps_editor_draft_read($context);
        draft_check($loaded['revision']===$saved['revision'] && $loaded['draft']['data']===$data,'Roundtrip');
        draft_reject(fn()=>sps_editor_draft_put($context,$data,''));
        draft_reject(fn()=>sps_editor_draft_put($context,['csrf'=>['secret']],$saved['revision']));
        $newer=sps_editor_draft_put($context,[$field=>['Changed']],$saved['revision']);
        draft_reject(fn()=>sps_editor_draft_drop($context,$saved['revision']));
        $stale=$context;$stale['base']=str_repeat('b',64);
        draft_reject(fn()=>sps_editor_draft_put($stale,$data,$newer['revision']));
        draft_reject(fn()=>sps_editor_draft_drop($stale,$newer['revision'],true));
        draft_check(sps_editor_draft_read($stale)['draft']['context']['base']===$context['base'],'Stale draft readable');
        sps_editor_draft_drop($context,$newer['revision']);draft_check(sps_editor_draft_read($context)['draft']===null,'Explicit delete');
    }
    $page=sps_editor_draft_from_post('page',['page'=>'sample','page_revision'=>str_repeat('c',64)]);
    draft_check($page['mode']==='edit' && $page['id']==='sample','Page context');
    $tabs=['tab_title[]'=>['A'],'tab_id[]'=>['a'],'tab_html[]'=>['<p>Text</p>'],'tab_blocks[]'=>['[]'],'tab_appearance[]'=>['standard']];
    $saved=sps_editor_draft_put($page,$tabs,'');
    draft_reject(fn()=>sps_editor_draft_put($page,array_replace($tabs,['tab_html[]'=>[]]),$saved['revision']));
    sps_editor_draft_after_publish('page',['page'=>'sample','page_revision'=>str_repeat('c',64),'draft_revision'=>$saved['revision']]);
    draft_check(sps_editor_draft_read($page)['draft']===null,'Successful publication removes only matching draft');
    $new=sps_editor_draft_context(['kind'=>'newstape','mode'=>'new','id'=>'','base'=>'']);
    $owner=str_repeat('e',32);
    $saved=sps_editor_draft_put($new,['news_owner'=>[$owner],'news_attachments[]'=>['/files/news/a.pdf']],'');
    draft_check(sps_editor_draft_read($new)['draft']['data']['news_owner']===[$owner],'Stable owner of new news attachments');
    draft_reject(fn()=>sps_editor_draft_put($new,['candidate_approved'=>['1']],$saved['revision']));
    draft_reject(fn()=>sps_editor_draft_put($new,['news_owner'=>['bad']],$saved['revision']));
    draft_reject(fn()=>sps_editor_draft_context(['kind'=>'page','mode'=>'edit','id'=>'../secret','base'=>str_repeat('a',64)]));
    draft_reject(fn()=>sps_editor_draft_put($new,['related_json'=>['[null]']],$saved['revision']));
    draft_reject(fn()=>sps_editor_draft_put($page,['page_blocks'=>['[1]']],''));
    $dir=sps_private_area('editor-drafts');
    draft_check((fileperms($dir)&0777)===0700,'Private directory');
    foreach(glob($dir.'/*.json') ?: [] as $path) draft_check((fileperms($path)&0077)===0,'Private file');
    // Reuse the ordinary-file lock contract; a bad lock or draft path
    // must fail without blocking or overwriting anything.
    $lock=$dir.'/write.lock';unlink($lock);mkdir($lock);
    draft_reject(fn()=>sps_editor_draft_read($new));
    rmdir($lock);
    $missing=sps_editor_draft_context(['kind'=>'events','mode'=>'new','id'=>'','base'=>'']);
    $bad=$dir.'/'.sps_editor_draft_key($missing).'.json';
    mkdir($bad);
    draft_reject(fn()=>sps_editor_draft_read($missing));
    rmdir($bad);
    draft_check(sps_editor_draft_read($new)['revision']===$saved['revision'],'Other draft preserved after bad lock and path');
    echo "PASS: $count draft storage, conflicts, recovery, field restrictions and cleanup checks.\n";
} finally {draft_cleanup($root);}
