<?php
if (PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/system/core/document-prepare-view.php';
// Isolated renderer fixture, not a database or HTTP integration test.
function cms_h($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function sps_admin_csrf_input(): string {return '<input type="hidden" name="csrf" value="fixture-token">';}
function cms_t($k): string {return $k==='document_prepare_next_page'?'Next page %d':$k;}
$n=0;function dpv_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Document preparation view check '.($n+1));++$n;}
foreach(['0'=>0,'25'=>25,'100'=>100,'01'=>0,'-1'=>0,'1e2'=>0,'<script>'=>0] as $input=>$expected) dpv_check(cms_document_prepare_view_offset((string)$input)===$expected);
foreach([null,[],true,25,(string)PHP_INT_MAX,str_repeat('9',40)] as $input) dpv_check(cms_document_prepare_view_offset($input)===0);
dpv_check(cms_document_prepare_view_ranges([[1,1],[3,7],[9,9]])==='1, 3–7, 9');
foreach(['queued','leased','paused','completed','denied','cancelled'] as $s) dpv_check(cms_document_prepare_view_state($s)==='document_prepare_'.$s);
dpv_check(cms_document_prepare_view_state('<script>')==='unavailable');
foreach(['failed','unsupported','error','unavailable'] as $s) dpv_check(cms_document_prepare_view_issue($s)==='document_prepare_issue');
dpv_check(cms_document_prepare_view_issue('busy')==='document_prepare_busy');
dpv_check(cms_document_prepare_view_issue('changed')==='document_prepare_changed');
$item=['job_id'=>str_repeat('a',32),'revision'=>3,'state'=>'paused','plan'=>['source'=>['address'=>'<script>test.pdf','version'=>2],'ranges'=>[[1,4],[8,8]]],'progress'=>['ready'=>2,'total'=>5,'next_page'=>3,'issue'=>'busy']];
ob_start();cms_document_prepare_view_render(['items'=>[$item],'more'=>true],25);$html=ob_get_clean();
dpv_check(str_contains($html,'&lt;script&gt;test.pdf')&&!str_contains($html,'<script>test.pdf'));
dpv_check(str_contains($html,'1–4, 8')&&str_contains($html,'max="5" value="2"'));
dpv_check(str_contains($html,'document_prepare_paused')&&str_contains($html,'document_prepare_busy')&&str_contains($html,'Next page 3'));
dpv_check(str_contains($html,'offset=0')&&str_contains($html,'offset=50')&&str_contains($html,'view=document_vision'));
dpv_check(str_contains($html,'<form method="post"')&&str_contains($html,'name="csrf" value="fixture-token"')&&!str_contains($html,'<script')&&!str_contains($html,'onclick='));
dpv_check(str_contains($html,'name="job" value="'.str_repeat('a',32).'"')&&str_contains($html,'name="revision" value="3"'));
dpv_check(str_contains($html,'value="resume"')&&str_contains($html,'value="cancel"')&&!str_contains($html,'value="pause"')&&!str_contains($html,'value="retry"'));
foreach(['queued'=>['pause','cancel'],'leased'=>['pause','cancel'],'paused'=>['resume','cancel'],'completed'=>[],'cancelled'=>[],'unknown'=>[]] as $state=>$expected)
    dpv_check(cms_document_prepare_view_actions(array_replace($item,['state'=>$state]))===$expected);
$denied=array_replace($item,['state'=>'denied']);dpv_check(cms_document_prepare_view_actions($denied)===['retry']);
$denied['progress']['issue']='changed';dpv_check(cms_document_prepare_view_actions($denied)===[]);
$denied['progress']['issue']='failed';$denied['progress']['next_page']=null;dpv_check(cms_document_prepare_view_actions($denied)===[]);
ob_start();cms_document_prepare_view_render(['items'=>[array_replace($item,['state'=>'completed'])],'more'=>false],0,'<b>notice</b>','<b>error</b>');$terminal=ob_get_clean();
dpv_check(!str_contains($terminal,'<form')&&str_contains($terminal,'&lt;b&gt;notice&lt;/b&gt;')&&str_contains($terminal,'&lt;b&gt;error&lt;/b&gt;'));
ob_start();cms_document_prepare_view_render(['items'=>[],'more'=>false],0);$empty=ob_get_clean();
dpv_check(str_contains($empty,'<p>empty</p>')&&!str_contains($empty,'<table'));
$admin=file_get_contents(dirname(__DIR__).'/system/core/document-prepare-admin.php');
dpv_check(str_contains($admin,"['GET','HEAD','POST']")&&str_contains($admin,'sps_is_admin($Config)')&&str_contains($admin,'cms_current_origin()!==cms_primary_origin()'));
dpv_check(str_contains($admin,'cms_document_prepare_list(')&&!preg_match('/cms_document_prepare_(?:enqueue|control|run_claim|plan|retry)\s*\(/',$admin));
dpv_check(strpos($admin,'sps_admin_post();')<strpos($admin,'cms_document_prepare_admin_action(')&&str_contains($admin,'true,303'));
dpv_check(str_contains($admin,'Cache-Control: private, no-store'));
$inspect=$item;$inspect['stage']='inspect';$inspect['plan']['selection']='all';unset($inspect['plan']['ranges']);
$inspect['progress']=['issue'=>null,'next_page'=>null];$inspect['child_job_id']=null;$inspect['page_count']=null;
ob_start();cms_document_prepare_view_render(['items'=>[$inspect],'more'=>false],0,'','',str_repeat('b',32));$html=ob_get_clean();
dpv_check(str_contains($html,'name="action" value="submit"')&&str_contains($html,'name="request_key" value="'.str_repeat('b',32).'"'));
dpv_check(str_contains($html,'data-file-field="document-prepare-source"')&&str_contains($html,'name="selection" value="all"'));
dpv_check(str_contains($html,'document_prepare_inspection')&&!str_contains($html,'<progress'));
dpv_check(str_contains($html,'<td>all</td>')&&str_contains($html,'value="resume"'));
$inspect['state']='completed';$inspect['child_job_id']=str_repeat('c',32);$inspect['page_count']=4;
ob_start();cms_document_prepare_view_render(['items'=>[$inspect],'more'=>false],0);$html=ob_get_clean();
dpv_check(str_contains($html,'document_prepare_child')&&str_contains($html,str_repeat('c',32))&&str_contains($html,'4 pages'));
dpv_check(!str_contains($html,'<form')&&!str_contains($html,'<progress'));
$inspect['state']='denied';$inspect['progress']['issue']='invalid-selection';$inspect['child_job_id']=null;$inspect['page_count']=null;
ob_start();cms_document_prepare_view_render(['items'=>[$inspect],'more'=>false],0);$html=ob_get_clean();
dpv_check(str_contains($html,'document_prepare_invalid_selection')&&!str_contains($html,'value="retry"'));
dpv_check(cms_document_prepare_view_issue('invalid-selection')==='document_prepare_invalid_selection');
dpv_check(str_contains($admin,'bin2hex(random_bytes(16))')&&!preg_match('/\\b(?:proc_open|cms_pdf_info_pages)\\s*\\(/',$admin));
echo "PASS: $n document preparation owner control and submission view checks.\n";
