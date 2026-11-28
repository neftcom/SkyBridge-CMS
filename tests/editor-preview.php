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
    foreach (['newstape'=>'name_news','jobs'=>'name_jobs','scientific'=>'name_development','events'=>'name_event'] as $kind=>$name) {
        $context=preview_context($kind);
        $data=[$name=>['Новая запись'],'content'=>['']];
        $view=sps_preview_from_request(json_encode($context),json_encode($data),0);
        preview_check($view['kind']===$kind&&$view['title']==='Новая запись'&&$view['tabs']===[],'Common publication model');
        preview_check($view['html']===''&&$view['selected']===0,'Empty body preview');
        preview_reject(fn()=>sps_preview_from_request(json_encode($context),json_encode($data),1));
        preview_reject(fn()=>sps_preview_post($context,$data+['csrf'=>['secret']]));
    }
    $announcement=sps_preview_model(preview_context('events'),['name_event'=>'Семинар: устойчивость бортов карьера','content'=>''],null);
    preview_check($announcement['cover']==='/templates/sps-expert/assets/images/quarry.webp','Event automatic cover equals public catalog');
    $science=preview_context('scientific');
    $oldCover=sps_preview_model($science,['name_development'=>'Расчет крепи ствола','content'=>'','link_prev'=>'/templates/sps-expert/assets/images/scientific/junction.svg'],null);
    preview_check($oldCover['cover']==='/templates/sps-expert/assets/images/scientific/tunnel-natural-v4.webp','Scientific legacy cover normalized in preview');
    $custom=sps_preview_model($science,['name_development'=>'Расчет крепи ствола','content'=>'','link_prev'=>'/files/custom/photo.jpg'],null);
    preview_check($custom['cover']==='/files/custom/photo.jpg','Scientific custom photo preserved');
    $context=preview_context('newstape');
    $html='<p>First.</p><p>Second.</p>';
    $previous=sps_article_empty($html);
    $plan=json_encode(['hash'=>sps_article_hash($html),'ops'=>[['type'=>'heading','block'=>0,'label'=>'Heading']]]);
    $fields=sps_preview_post($context,['name_news'=>['Edited title'],'content'=>[$html],'article_layout'=>[$plan],
        'article_summary'=>['Summary'],'link_prev'=>['/files/news/a.png'],'news_attachments[]'=>['/files/news/a.pdf','/files/news/b.pdf']]);
    $model=sps_preview_model($context,$fields,$previous);
    preview_check($model['html']==='<h3>Heading</h3>'.$html,'Uses actual article formatting');
    preview_check($model['summary']==='Summary'&&$model['cover']==='/files/news/a.png','Summary and cover');
    preview_check($model['files']===['/files/news/a.pdf','/files/news/b.pdf'],'Multiple attachment references');
    preview_check($previous['layout']===[]&&$previous['source_html']===$html,'Does not modify prior record');
    preview_reject(fn()=>sps_preview_model($context,array_replace($fields,['article_layout'=>'{"hash":"wrong","ops":[]}']),$previous));
    preview_reject(fn()=>sps_preview_from_request(json_encode($context),'{}','not-a-number'));
    preview_reject(fn()=>sps_preview_from_request('{"kind":"unknown"}','{}',0));
    preview_reject(fn()=>sps_preview_model(preview_context('events'),['content'=>'<script>alert(1)</script>'],null));
    $event=sps_preview_model(preview_context('events'),['name_event'=>'Event','data_event'=>'01.02.2027','link_img'=>'/files/events/a.png','content'=>$html],$previous);
    preview_check($event['subtitle']==='01.02.2027'&&$event['cover']==='/files/events/a.png'&&$event['html']===$html,'Event metadata and body');
    preview_check(scandir(DR.'/data')===['.','..'],'No publication, draft, history or other data writes');

    // Page rendering uses existing composition and block renderers. Full
    // checkout needed for their dependencies; tab validation needs real DOM.
    if (class_exists('DOMDocument')) {
        $page=preview_context('page');
        $data=['new_cfg_name'=>['Preview page'],'new_cfg_id_page'=>['preview-only'],'page_view'=>['tabs'],'editor'=>[''],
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
