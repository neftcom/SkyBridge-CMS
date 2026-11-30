<?php
if (PHP_SAPI!=='cli') exit;
define('DR',sys_get_temp_dir().'/sps-preview-'.bin2hex(random_bytes(8)));
$source=dirname(__DIR__);
require $source.'/system/core/site-editor/preview-record.php';
$count=0;
function preview_check($ok,string $label) {global $count;if(!$ok)throw new LogicException($label);++$count;}
function preview_reject(callable $run) {try{$run();}catch(RuntimeException|InvalidArgumentException|JsonException $e){preview_check(true,'Rejected invalid preview');return;}throw new LogicException('Invalid preview accepted');}
function preview_clean($dir) {foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f){if($f->isDir()&&!$f->isLink())preview_clean($f->getPathname());else unlink($f->getPathname());}rmdir($dir);}
function preview_context(string $kind): array {return sps_editor_draft_context(['kind'=>$kind,'mode'=>'new','id'=>'','base'=>'']);}
mkdir(DR.'/data',0700,true);
try {
    foreach (['newstape','jobs','scientific','events'] as $kind) preview_reject(fn()=>preview_context($kind));
    preview_reject(fn()=>sps_preview_from_request('{"kind":"unknown"}','{}',0));
    // Page rendering uses existing composition and block renderers. Full
    // checkout needed for their dependencies; tab validation needs real DOM.
    if (class_exists('DOMDocument')) {
        $page=preview_context('page');
        $data=['new_cfg_name'=>['Preview page'],'new_cfg_id_page'=>['preview-only'],'page_view'=>['tabs'],'editor'=>[''],'page_blocks'=>['[]'],
            'tab_title[]'=>['One','Two'],'tab_id[]'=>['one','two'],'tab_html[]'=>['<p>First</p>','<p>Second</p>'],
            'tab_blocks[]'=>['[]','[]'],'tab_appearance[]'=>['standard','standard'],'tab_uid[]'=>['','']];
        $result=sps_preview_from_request(json_encode($page),json_encode($data),1);
        preview_check($result['tabs']===['One','Two']&&$result['selected']===1,'Selected tab');
        preview_check(str_contains($result['html'],'<p>Second</p>')&&!str_contains($result['html'],'<p>First</p>'),'Real tab renderer');
        preview_reject(fn()=>sps_preview_from_request(json_encode($page),json_encode($data),2));
        preview_check(scandir(DR.'/data')===['.','..'],'Page preview does not create data');
    } else echo "SKIP: changed page/tab HTML validation requires PHP DOM.\n";
    echo "PASS: $count read-only editorial preview checks.\n";
} finally {preview_clean(DR);}
