<?php
// Isolated view-model fixtures. No SQL, authentication or write handlers run.
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
function cms_h($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function cms_t(string $v): string {return $v;}
function cms_content_type_title(array $v): string {return $v['title'];}
function sps_admin_csrf_input(): string {return '<input type="hidden" name="csrf" value="'.str_repeat('a',64).'">';}
function cms_content_order_modes(): array {return ['new'=>'newest','old'=>'oldest'];}
function cms_admin_block_field_groups(array $v): array {return [];}
function cms_structure_url(string $v): string {return 'core.php?view=site_builder';}
function cms_admin_icon_control(string $kind,string $label): string {return ' aria-label="'.cms_h($label).'"';}
function cms_admin_icon(string $kind): string {return '<span>'.cms_h($kind).'</span>';}
function render_fixture(string $path,array $vm): string {
    $h='cms_h';$tr='cms_t';$base='core.php?view=section_access';
    ob_start();require DR.'/'.$path;return ob_get_clean();
}
$common=['notice'=>'','error'=>false,'ready'=>true,'csrf'=>str_repeat('a',64)];
$languages=['ru'=>'Русский','en'=>'English','de'=>'Deutsch','fr'=>'Français','it'=>'Italiano','be'=>'Беларуская'];
$pages=['one'=>['label'=>'<Home>','public'=>true],'two'=>['label'=>'Other','public'=>false]];
$row=['id'=>'abc','token'=>'tok"&','title'=>'A <script>','preset'=>'catalog','active'=>1,'address'=>'/community/section','locale'=>'be','view'=>'cards','filter_text'=>'a=1','order'=>'old','sort_field'=>'name','pin'=>'','image_position'=>'left','image_field'=>'*','date_field'=>'date','preview_groups'=>'a','detail_groups'=>'b','preview_fields'=>'title','detail_fields'=>'body','show_summary'=>'auto','show_type'=>'1','show_date'=>'0','show_author'=>'auto','show_fields'=>0,'size'=>20,'feed_format'=>'both','feed_title'=>'A & B','feed_description'=>'Summary','feed_size'=>5,'feed_text'=>'full','feed_attachments'=>1,'feed_order'=>'old','feed_sources'=>'','visibility'=>'assigned','default_role'=>'member','comment_size'=>10,'comments'=>1,'moderated'=>0,'allow_create'=>1,'submit_moderated'=>0];
$builder=['primary'=>'https://example.test','rows'=>[$row,array_replace($row,['id'=>'new','token'=>'','active'=>0,'locale'=>'en','view'=>'list','show_fields'=>1,'feed_attachments'=>0,'default_role'=>'blocked'])],'presets'=>['catalog'=>'Catalog'],'languages'=>$languages,'views'=>['cards'=>'Cards','list'=>'List'],'layout_enums'=>['image_position'=>['top','image_position',['top'=>'top','left'=>'left','none'=>'none']]]];
$a=['local'=>false,'placement'=>0,'placements'=>[7=>'Forum · #7',8=>'Forum · #8'],'key'=>'catalog','types'=>['catalog'=>['title'=>'Catalog'],'news'=>['title'=>'News']],'policy'=>['revision'=>17,'visibility'=>'assigned','default_role'=>'member'],'options'=>['custom'=>'Custom & role','blocked'=>'Blocked','member'=>'Member','reader'=>'Reader'],'roles'=>[['role_key'=>'reader','title'=>'Reader','label'=>'Reader','grants'=>['view']],['role_key'=>'member','title'=>'Member','label'=>'Member','grants'=>['view','submit']],['role_key'=>'blocked','title'=>'Blocked','label'=>'Blocked','grants'=>[]],['role_key'=>'custom','title'=>'Custom','label'=>'Custom','grants'=>['manage']]],'labels'=>['view'=>'View','comment'=>'Comment','submit'=>'Submit','manage'=>'Manage'],'assignments'=>[['login'=>'user"&','role_key'=>'custom']],'groups'=>[['group_id'=>'group-one','title'=>'Group one'],['group_id'=>'group-two','title'=>'Group two']],'groupAssignments'=>['group-one'=>'reader']];
$account=['id'=>1,'login'=>'user"&','email'=>'user@example.test','email_checked'=>1,'blocked'=>false,'revision'=>3,'roles'=>['member'],'groups'=>['members']];
$block=['id'=>7,'label'=>'Block','editable'=>true,'module_id'=>'@selection','revision'=>9,'fields'=>[],'position'=>2,'enabled'=>true];
$navGroups=[['group_id'=>'gorizont','title'=>'Main','side'=>'left','kind'=>'links','revision'=>2,'position'=>0,'links'=>[['id'=>1,'label'=>'<Home>','page_uid'=>'one','url'=>''],['id'=>2,'label'=>'External','page_uid'=>null,'url'=>'https://example.org']]],['group_id'=>'side','title'=>'Side','side'=>'right','kind'=>'html','revision'=>1,'position'=>1,'content'=>'<p>Text</p>'],['group_id'=>'links','title'=>'Links','side'=>'left','kind'=>'links','revision'=>1,'position'=>1,'links'=>[]]];
$fixtures=[];
foreach([false,true] as $single) $fixtures['builder-'.(int)$single]='<form method="post">'.render_fixture('templates/admin/components/site-builder.php',$common+['builder'=>$builder,'builder_single'=>$single]).'</form>';

$blockedBuilder=array_replace($builder,['rows'=>[array_replace($row,['feed_inherit'=>['rss']])],'policy'=>['json'=>'deny','rss'=>'1']]);
$fixtures['builder-policy']='<form method="post">'.render_fixture('templates/admin/components/site-builder.php',$common+['builder'=>$blockedBuilder,'builder_single'=>true]).'</form>';
$fixtures['access']=render_fixture('templates/admin/components/content-access.php',$common+['scoped_access'=>$a]);
$fixtures['access-empty']=render_fixture('templates/admin/components/content-access.php',$common+['scoped_access'=>array_replace($a,['key'=>''])]);
$local=array_replace($a,['key'=>'','local'=>true,'placement'=>7,'policy'=>$a['policy']+['mode'=>'local']]);
$fixtures['access-placement']=render_fixture('templates/admin/components/content-access.php',$common+['scoped_access'=>$local]);
$local['policy']['mode']='inherit';
$fixtures['access-inherited']=render_fixture('templates/admin/components/content-access.php',$common+['scoped_access'=>$local]);
$navigation=$common+['groups'=>$navGroups,'pages'=>['one'=>'Home','two'=>'Other'],'views'=>['list'=>'list','nav_tree'=>'nav_tree','nav_dropdown'=>'nav_dropdown']];
$fixtures['navigation']=render_fixture('templates/admin/navigation.php',$navigation);
$fixtures['section-navigation']=render_fixture('templates/admin/navigation.php',$navigation+['scope'=>str_repeat('a',32),'section'=>['name'=>'Forum','preset'=>'forum']]);
$fixtures['core-accounts']=render_fixture('templates/admin/core.php',$common+['view'=>'accounts','account_tab'=>'manage','editing'=>$account,'access'=>['role_options'=>['member'=>'Member','other'=>'Other'],'group_options'=>['members'=>'Members']]]);
$fixtures['core-account-create']=render_fixture('templates/admin/core.php',$common+['view'=>'accounts','account_tab'=>'manage','editing'=>null]);
$fixtures['core-hosts']=render_fixture('templates/admin/core.php',$common+['view'=>'hosts','origin'=>'https://example.test','hosts'=>[['origin'=>'https://de.example.test','locale'=>'de','home_uid'=>'one','revision'=>3]],'languages'=>$languages,'pages'=>$pages]);
$fixtures['core-translations']=render_fixture('templates/admin/core.php',$common+['view'=>'translations','page_uid'=>'one','pages'=>$pages,'languages'=>$languages,'language'=>'de','translation'=>['title'=>'<title>','description'=>'Desc','body'=>'Body','revision'=>4]]);
// Backup operations moved to their dedicated controller; the old core.php
// view is no longer a form. Exercise the new site-wide widget settings owner.
$fixtures['core-widgets']=render_fixture('templates/admin/core.php',$common+['view'=>'widgets','widgets'=>[
    'token'=>str_repeat('b',64),'policy'=>['fixture-widget'=>'deny'],
    'specs'=>['fixture-widget'=>['label'=>'admin_widgets','site_modes'=>['auto','1','0','deny']],
        'fixture-automatic'=>['label'=>'content_view','site_modes'=>[]]]]]);
foreach([false,true] as $selected) $fixtures['core-blocks-'.(int)$selected]=render_fixture('templates/admin/core.php',$common+['view'=>'blocks','page_uid'=>'one','pages'=>$pages,'selected_block'=>$selected?7:null,'presets'=>[],'block_forms'=>$selected?[$block]:[$block,array_replace($block,['id'=>0,'revision'=>0,'enabled'=>false])]]);
if (($argv[1]??'')==='render') {echo json_encode($fixtures,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);exit;}
require_once DR.'/templates/base-minimal/components/field-control.php';
$n=0;function ck($v,string $why): void {global $n;if (!$v) throw new LogicException($why);++$n;}
ck(cms_field_hidden(['csrf'=>'"<&','revision'=>0,'complete'=>1,'empty'=>null])==='<input type="hidden" name="csrf" value="&quot;&lt;&amp;"><input type="hidden" name="revision" value="0"><input type="hidden" name="complete" value="1"><input type="hidden" name="empty" value="">','hidden fields retain order and escaping');
foreach([['x'=>[]],['x'=>new stdClass], [0=>'x']] as $bad) {try {cms_field_hidden($bad);throw new RuntimeException('Invalid hidden field accepted');} catch(LogicException $e) {ck(true,'invalid metadata rejected');}}
foreach(['0','1','auto',''] as $value) {
    $html=cms_field_select('sections[one][flag]',['0'=>'No','1'=>'Yes','auto'=>'<Auto>'],$value,'Default');
    ck(str_contains($html,'name="sections[one][flag]"')&&!str_contains($html,'<Auto>')&&str_contains($html,'&lt;Auto&gt;'),'select controls escaped');
    ck(substr_count($html,' selected')===($value===''?0:1),'exact selection');
}
foreach($fixtures as $name=>$html) ck($html!==''&&!str_contains($html,'<script>')&&str_contains($html,'<form'),'actual template fixture '.$name);
ck(str_contains($fixtures['core-widgets'],'value="save_widgets"')&&str_contains($fixtures['core-widgets'],'name="policy[fixture-widget]"')&&!str_contains($fixtures['core-widgets'],'name="policy[fixture-automatic]"'),'explicit widget policy and no automatic override');
ck(str_contains($fixtures['core-blocks-0'],'name="module_id" value="@selection"')&&str_contains($fixtures['core-blocks-0'],'value="delete_block"')&&!str_contains($fixtures['core-blocks-1'],'value="delete_block"'),'current placement identity and selected editor scope');
ck(str_contains($fixtures['access'],'name="complete" value="1"')&&str_contains($fixtures['access'],'value="assign_group"'),'access identity and completeness');
ck(str_contains($fixtures['access-placement'],'name="placement_id" value="7"')&&str_contains($fixtures['access-placement'],'name="policy_mode"')&&str_contains($fixtures['access-placement'],'value="assign_group"'),'local editor uses placement identity');
ck(!str_contains($fixtures['access-inherited'],'value="assign_group"')&&str_contains($fixtures['access-inherited'],'value="inherit" selected'),'inherited policy retains its revision and hides local assignments');
ck(str_contains($fixtures['builder-0'],'data-builder-active')&&str_contains($fixtures['builder-1'],'type="hidden" data-builder-active'),'JS and single-section submission contracts retained');
ck(str_contains($fixtures['builder-0'],'name="sections[abc][address]"')&&str_contains($fixtures['builder-0'],'value="/community/section"'),'canonical address contract in builder');
ck(str_contains($fixtures['builder-1'],'name="sections[abc][feed_modes][rss]"')&&str_contains($fixtures['builder-1'],'name="sections[abc][feed_modes][json]"')&&!str_contains($fixtures['builder-1'],'name="sections[abc][feed_format]"'),'native builder submits independent formats');
ck(str_contains($fixtures['builder-policy'],'name="sections[abc][feed_modes][rss]"')&&!str_contains($fixtures['builder-policy'],'name="sections[abc][feed_modes][json]"')&&str_contains($fixtures['builder-policy'],'value="auto" selected'),'denied format is not submitted and inherited choice is shown');
echo "PASS: $n shared management-control and actual template fixture checks.\n";
