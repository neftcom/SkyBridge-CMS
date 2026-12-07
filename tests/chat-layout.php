<?php
if (PHP_SAPI!=='cli') exit;
function cms_h($x): string {return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function cms_t($k): string {return $k;}
function cms_mt($module,$key): string {return $key;}
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('Chat layout '.($n+1));++$n;}
function render_chat(array $m): string {
    require_once dirname(__DIR__).'/system/core/theme-contract.php';ob_start();
    try {cms_theme_render_block(dirname(__DIR__).'/templates/base-minimal',['id'=>7,'view'=>'chat','data'=>$m]);return ob_get_contents();} finally {ob_end_clean();}
}
$id=str_repeat('a',32);
$message=['id'=>1,'kind'=>'user','sender_id'=>9,'author'=>'A','body'=>'<unsafe>','locale'=>'en','created_at'=>1,'quote_body'=>null,'job_status'=>null];
$m=['audience'=>'registered','actor'=>9,'title'=>'Chat','notice'=>'','form'=>['allowed'=>true,'id'=>7,'revision'=>1,'csrf'=>'fixture','lang'=>'en'],
    'items'=>[$message,array_replace($message,['id'=>2,'sender_id'=>8,'author'=>'B','body'=>'Other'])],
    'inbox'=>[['chat_id'=>$id,'title'=>'One','kind'=>'direct','state'=>'active','unread'=>1,'href'=>'/fixture?ch_7='.$id]],
    'selected'=>['chat_id'=>$id,'title'=>'One','kind'=>'direct','state'=>'active','role'=>'member'],'people'=>[],
    'send'=>true,'ready'=>false,'kinds'=>['direct','group'],'languages'=>['en'=>'English'],'locale'=>'en','request_key'=>str_repeat('b',32),
    'login'=>'/account.php','refresh'=>'/fixture','pages'=>1,'number'=>1,'previous'=>null,'next'=>null];
$s=render_chat($m);
ck(str_contains($s,'cms-chat-three')&&str_contains($s,'class="cms-chat-list"')&&str_contains($s,'class="cms-chat-history"')&&str_contains($s,'class="cms-chat-composer"'));
ck(str_contains($s,'cms-chat-mine')&&str_contains($s,'cms-chat-other'));
ck(str_contains($s,'&lt;unsafe&gt;')&&!str_contains($s,'<unsafe>'));
ck(str_contains($s,'name="act" value="chat_send"')&&str_contains($s,'name="act" value="chat_search"')&&str_contains($s,'value="chat_leave"'));
$guest=array_replace($m,['audience'=>'guest','actor'=>0,'items'=>[array_replace($message,['kind'=>'guest'])],'selected'=>['title'=>'AI','kind'=>'ai','state'=>'active'],'ready'=>true,'inbox'=>[]]);
$s=render_chat($guest);
ck(str_contains($s,'cms-chat-two')&&!str_contains($s,'class="cms-chat-list"')&&str_contains($s,'class="cms-chat-history"')&&str_contains($s,'class="cms-chat-composer"'));
ck(str_contains($s,'name="act" value="guest_chat_send"')&&!str_contains($s,'name="chat_id"')&&!str_contains($s,'chat_open')&&!str_contains($s,'chat_invite'));
ck(str_contains($s,'name="consent" type="checkbox" value="1" required'));
ck(!str_contains($s,'value="calculation.evidence"')&&!str_contains($s,'name="ai_calculation_ref"'));
ck(!str_contains($s,'value="evidence.read"')&&!str_contains($s,'name="ai_evidence_ref"'));
ck(str_contains($s,'value="guest_chat_clear"')&&str_contains($s,'name="confirm" value="1" required'));
$s=render_chat(array_replace($guest,['selected'=>['title'=>'Duty','kind'=>'support','state'=>'active']]));
ck(str_contains($s,'guest_chat_send')&&!str_contains($s,'name="consent"'));
$s=render_chat(array_replace($m,['selected'=>['chat_id'=>$id,'title'=>'Visitor','kind'=>'support','state'=>'active'],'items'=>[array_replace($message,['kind'=>'guest'])]]));
ck(str_contains($s,'cms-chat-three')&&str_contains($s,'support_send')&&str_contains($s,'support_read')&&!str_contains($s,'chat_invite'));
$s=render_chat(array_replace($guest,['form'=>['allowed'=>false],'login'=>'/account.php']));
ck(!str_contains($s,'guest_chat_send')&&str_contains($s,'signin_required'));
$card=['version'=>1,'kind'=>'details','source'=>'content.placement.read','origin'=>'https://example.test','partial'=>true,'items'=>[['title'=>'<service>','url'=>'https://example.test/service','summary'=>'<script>bad</script>','fields'=>[['label'=>'Price','value'=>'<100>']]]]];
$private=array_replace($m,['origin'=>'https://example.test','selected'=>array_replace($m['selected'],['kind'=>'ai']),'ready'=>true,'items'=>[array_replace($message,['kind'=>'assistant','blocks'=>[$card]])]]);
$s=render_chat($private);
ck(str_contains($s,'value="calculation.evidence"')&&str_contains($s,'name="ai_calculation_ref"'));
ck(!str_contains($s,'value="calculation.evidence" checked'));
ck(str_contains($s,'value="evidence.read"')&&str_contains($s,'name="ai_evidence_ref"')&&!str_contains($s,'value="evidence.read" checked'));
ck(str_contains($s,'cms-chat-card')&&str_contains($s,'reference_details')&&str_contains($s,'https://example.test/service')&&str_contains($s,'reference_partial'));
ck(str_contains($s,'&lt;service&gt;')&&str_contains($s,'&lt;script&gt;bad&lt;/script&gt;')&&!str_contains($s,'<script>bad</script>')&&str_contains($s,'&lt;100&gt;'));
ck(!str_contains(render_chat(array_replace($private,['origin'=>'https://other.test'])),'class="cms-chat-card"'));
ck(!str_contains(render_chat(array_replace($private,['selected'=>$m['selected']])),'class="cms-chat-card"'));
ck(str_contains($s,'data-chat-uncertain=')&&str_contains($s,'aria-live="polite"'));

define('DR',dirname(__DIR__));
$preview=['receipt'=>['operation'=>'calculation.spatial_points','operation_version'=>1,
    'input'=>['calculation'=>['job_id'=>$id],'columns'=>['x','y'],'rows'=>[0,1]],'result_sha256'=>str_repeat('c',64)],
    'dataset'=>['format'=>1,'columns'=>[['id'=>'x','label'=>'X','kind'=>'number'],['id'=>'y','label'=>'Y','kind'=>'number']],
        'rows'=>[['1.5','2.5'],['3.5','4.5']]],
    'execute_at'=>1,'position'=>0,'total'=>2,'units'=>'fixture units','precision'=>'fixture precision'];
$withSpatial=array_replace($private,['spatial_evidence'=>[$preview]]);
$spatialHtml=render_chat($withSpatial);
ck(str_contains($spatialHtml,'name="ai_spatial_ref"')&&str_contains($spatialHtml,'name="ai_spatial_rows"')&&
    str_contains($spatialHtml,'calculation.spatial_points')&&str_contains($spatialHtml,'1.5')&&
    str_contains($spatialHtml,'fixture precision')&&str_contains($spatialHtml,'<table>'));
ck(!str_contains(render_chat(array_replace($guest,['spatial_evidence'=>[$preview]])),'name="ai_spatial_ref"'));
ck(!str_contains(render_chat(array_replace($m,['spatial_evidence'=>[$preview]])),'name="ai_spatial_ref"'));

if (($argv[1]??'')==='--browser-fixture') {echo render_chat($private);exit;}
echo "PASS: $n messenger layout, cards, accessible actions and output isolation checks.\n";
