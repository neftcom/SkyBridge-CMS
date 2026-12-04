<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/workspace-account.php';
$n=0;
function wh_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function wh_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LengthException $e){wh_check(true,'rejected');return;}throw new LogicException('Invalid workspace transport accepted.');}
function wh_stream(string $bytes) {
    $stream=fopen('php://temp','w+b');fwrite($stream,$bytes);rewind($stream);return $stream;
}
function wh_utf8(string $bytes): void {
    $stream=wh_stream($bytes);
    try {cms_file_utf8_stream($stream);wh_check(stream_get_contents($stream)===$bytes,'UTF-8 check rewinds and preserves bytes');}
    finally {fclose($stream);}
}
$id=str_repeat('a',32);$node=str_repeat('b',32);
$upload=['scope'=>'workspace','complete'=>'1','csrf'=>'fixture','mode'=>'create','workspace_id'=>$id,'revision'=>'2','parent_id'=>''];
wh_check(cms_workspace_http_upload_input($upload)['mime']==='application/octet-stream','binary default');
wh_check(cms_workspace_http_upload_input($upload+['text'=>'1','name'=>'script.php'])['mime']==='text/plain','explicit text is data');
foreach([$upload+['actor'=>'1'],$upload+['path'=>'/tmp/file'],$upload+['mime'=>'text/html'],$upload+['name'=>'../outside'],
    array_replace($upload,['revision'=>'0']),array_replace($upload,['revision'=>['2']]),array_replace($upload,['complete'=>'0']),
    array_replace($upload,['parent_id'=>'../outside']),array_replace($upload,['mode'=>'replace'])] as $bad) wh_reject(fn()=>cms_workspace_http_upload_input($bad));
wh_check(cms_workspace_http_upload_input(array_replace($upload,['workspace_id'=>'','revision'=>'1']))['workspace_id']==='','first file at unified root');
wh_reject(fn()=>cms_workspace_http_upload_input(array_replace($upload,['workspace_id'=>'','parent_id'=>$node])));
$replace=array_replace($upload,['mode'=>'replace','node_id'=>$node,'node_revision'=>'3']);
wh_check(cms_workspace_http_upload_input($replace)['node_revision']===3,'replace CAS');
wh_reject(fn()=>cms_workspace_http_upload_input($replace+['name'=>'rename.php']));
foreach(['view'=>CMS_WS_READ,'download'=>CMS_WS_DOWNLOAD] as $mode=>$bit) {
    $q=['workspace'=>$id,'node'=>$node,'mode'=>$mode];
    wh_check(cms_workspace_http_delivery_input($q)['permission']===$bit,'separate delivery permission');
    foreach([$q+['version'=>'1'],$q+['path'=>'/tmp/file'],$q+['actor'=>'1'],array_replace($q,['node'=>'../outside'])] as $bad)
        wh_reject(fn()=>cms_workspace_http_delivery_input($bad));
}
$headers=cms_workspace_http_headers(['name'=>'<script>.php','bytes'=>10],'download');
wh_check($headers['Content-Type']==='application/octet-stream'&&str_starts_with($headers['Content-Disposition'],'attachment;')&&
    str_contains($headers['Content-Disposition'],'%3Cscript%3E.php')&&$headers['X-Content-Type-Options']==='nosniff','safe attachment headers');
wh_check(cms_workspace_http_headers(['name'=>'main.html','bytes'=>1],'view')['Content-Type']==='text/plain; charset=UTF-8','HTML source never active');
wh_reject(fn()=>cms_workspace_http_headers(['name'=>"bad\r\nInjected: header",'bytes'=>1],'download'));
foreach(['','abc',"line\r\nnext","Привет","😀",str_repeat('x',CMS_WORKSPACE_CHUNK-1)."é",
    str_repeat('x',CMS_WORKSPACE_CHUNK-2)."😀",str_repeat('x',CMS_WORKSPACE_CHUNK-3)."😀\r\n"] as $bytes) wh_utf8($bytes);
foreach(["\xff","\xc2","\xe0\x80\x80","\xed\xa0\x80","\xf4\x90\x80\x80",str_repeat('x',CMS_WORKSPACE_CHUNK-1)."\xc2x",
    str_repeat('x',CMS_WORKSPACE_CHUNK-1)."\xf0\x9f"] as $bytes) wh_reject(fn()=>wh_utf8($bytes));
$base=['act'=>'workspace_action','csrf'=>'fixture','complete'=>'1','workspace_id'=>$id,'revision'=>'2','return_parent'=>''];
$audience=$base+['operation'=>'workspace.policy.audience','scope_id'=>$node,'public_bits'=>['1'],'registered_bits'=>['2']];
wh_check(cms_workspace_account_form($audience)['input']===['workspace_id'=>$id,'revision'=>2,'scope_id'=>$node,'public_mask'=>1,'registered_mask'=>2],'typed independent audience masks');
wh_reject(fn()=>cms_workspace_account_form(array_replace($audience,['public_bits'=>['4']])));
wh_reject(fn()=>cms_workspace_account_form($audience+['public_mask'=>'3']));
wh_reject(fn()=>cms_workspace_account_form(array_diff_key($audience,['complete'=>true])));
$grant=$base+['operation'=>'workspace.policy.grant','scope_id'=>$node,'grant'=>['principal'=>'project_role'],'target_role'=>$id.':reader','bits'=>['1','2']];
$parsed=cms_workspace_account_form($grant)['input'];
wh_check($parsed['grant']['project_group_id']===$id&&$parsed['grant']['role_id']==='reader'&&$parsed['grant']['mask']===3&&!$parsed['remove'],'role selector resolves typed target');
wh_reject(fn()=>cms_workspace_account_form(array_replace($grant,['target_role'=>'../:reader'])));
wh_reject(fn()=>cms_workspace_account_form(array_replace($grant,['bits'=>['128']])));
$revoke=$base+['operation'=>'workspace.policy.grant','scope_id'=>$node,'grant'=>['principal'=>'account','account_id'=>'5'],'remove'=>'1'];
wh_check(cms_workspace_account_form($revoke)['input']['remove'],'explicit grant revocation');
$del=$base+['operation'=>'workspace.node.delete','node_id'=>$node,'node_revision'=>'3'];
wh_reject(fn()=>cms_workspace_account_form($del));wh_check(cms_workspace_account_form($del+['confirm'=>'1'])['input']['node_revision']===3,'explicit deletion confirmation');
$move=$base+['operation'=>'workspace.node.move','node_id'=>$node,'node_revision'=>'3','parent_id'=>'','name'=>'file.txt'];
wh_check(cms_workspace_account_form($move)['input']['parent_id']===''&&!cms_workspace_account_form($move)['input']['confirm'],'root destination valid');
$edit=$base+['operation'=>'workspace.file.save_text','node_id'=>$node,'node_revision'=>'3','text'=>"\nhello\r\nworld"];
wh_check(cms_workspace_account_form($edit)['input']['text']==="\nhello\nworld",'explicit text editor line ending contract');
wh_reject(fn()=>cms_workspace_account_form($edit+['actor'=>'1']));
$copy=$base+['operation'=>'workspace.node.copy','node_id'=>$node,'node_revision'=>'3','copy_target'=>$id.':2:'.$node,'name'=>'copy.txt'];
$parsed=cms_workspace_account_form($copy)['input'];
wh_check($parsed['destination_workspace_id']===$id&&$parsed['destination_revision']===2&&$parsed['parent_id']===$node&&!$parsed['confirm'],'typed copy destination');
wh_check(cms_workspace_account_form(array_replace($copy,['copy_target'=>':1:']))['input']['destination_workspace_id']==='','first copy creates own root');
foreach([$copy+['destination_workspace_id'=>$id],array_replace($copy,['copy_target'=>'../:1:']),array_replace($copy,['copy_target'=>':1:'.$node]),array_replace($copy,['copy_target'=>$id.':0:'.$node])] as $bad) wh_reject(fn()=>cms_workspace_account_form($bad));
echo "PASS: $n workspace transport, UTF-8, delivery and form checks.\n";
