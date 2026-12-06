<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require DR.'/system/core/theme-contract.php';
require_once DR.'/system/core/content-choices.php';
// The test exercises the actual presentation code without SQL or web sessions.
// Model-provider, ACL and persistence scenarios run in the full generic gate.
// Exercise the real positional dictionaries and text helpers, not global
// function stubs that collide with the runtime's lazy includes.
$_GET['lang']='en';
require_once DR.'/system/core/locale.php';
require_once DR.'/system/core/localized-text.php';
class Module {
    public static bool $sitemap=true;
    public static function registry(): array {
        return ['fixture'=>['block'=>['view'=>'ext-fixture']],'disabled'=>['block'=>['view'=>'ext-disabled']],
            'sitemap'=>['block'=>['view'=>'ext-sitemap','presentation'=>json_decode(file_get_contents(DR.'/modules/sitemap/module.json'),true)['capabilities']['presentation']]]];
    }
    public static function enabled($id): bool {return $id==='fixture'||($id==='sitemap'&&self::$sitemap);}
}
$root=DR.'/templates/base-minimal';$n=0;
function theme_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function theme_render(array $model,string $view='core-content',array $placement=[]): string {
    global $root;ob_start();
    try {cms_theme_render_block($root,['id'=>7,'view'=>$view,'data'=>$model]+$placement);return ob_get_contents();}
    finally {ob_end_clean();}
}
$item=['id'=>'fixture','href'=>'/fixture?pi_7=fixture','title'=>'<Unsafe title>','locale'=>'en','summary'=>'Summary & text',
    'body'=>'<p>Authorized body</p>','type_label'=>'Object','date'=>'2026-11-28','author'=>'Author',
    'image'=>'/files/photo.png','image_original'=>'/files/original.png','event_date'=>'2026-12-03','last_activity'=>'2026-11-29 12:00 UTC','last_author'=>'Latest member','discussion_closed'=>1,'replies'=>3,
    'attributes'=>['number'=>['title'=>'Number','field_type'=>'number','value'=>'42'],'file'=>['title'=>'Document','field_type'=>'file','value'=>'/files/document.pdf','href'=>'/files/document.pdf']]];
$form=['allowed'=>true,'id'=>7,'revision'=>3,'csrf'=>'fixture-token','lang'=>'en'];
$model=['title'=>'Collection','mode'=>'list','detail'=>false,'items'=>[$item],'notice'=>'','feeds'=>[],'back'=>'/fixture',
    'flags'=>['type'=>true,'date'=>true,'author'=>true,'summary'=>true],
    'layout'=>['navigation'=>'pages','card_width'=>'normal','image_position'=>'top','image_field'=>'photo','grid_columns'=>'auto','scroll_height'=>'normal'],
    'columns'=>['number'=>'Number'],'group_attributes'=>false,'submission'=>null,'discussion'=>false,'closed'=>false,
    'login_submit'=>false,'login'=>null,'comments'=>[],'comment_links'=>[],'form'=>$form,'selected'=>'fixture',
    'pages'=>2,'number'=>1,'page_links'=>[1=>'/fixture',2=>'/fixture?bp_7=2'],'previous'=>null,'next'=>'/fixture?bp_7=2'];
if (!in_array('--models-only',$argv,true)) foreach(cms_theme_required_files() as $file) theme_check(is_file(DR.'/'.$file)&&realpath(DR.'/'.$file)===DR.'/'.$file,'required '.$file);
foreach(['list','cards','blog','directory','catalog','feed'] as $key)
    theme_check(cms_theme_content_path($key)==='blocks/common/collection.php','shared collection renderer '.$key);
foreach(['article-detail','catalog-detail','record-detail','event-detail'] as $key)
    theme_check(cms_theme_content_path($key)==='blocks/common/detail.php','shared detail renderer '.$key);
foreach(['agenda','documents'] as $key)
    theme_check(cms_theme_content_path($key)==='blocks/common/rows.php','shared rows renderer '.$key);
theme_check(cms_theme_content_path('../collection')===null&&cms_theme_content_path('collection')===null,'internal renderer cannot be requested directly');
foreach(cms_theme_collection_contracts() as $mode=>[$label,$detailView]) {
    $html=theme_render(array_replace($model,['mode'=>$mode]));
    theme_check(str_contains($html,'data-content-view="'.$mode.'"'),'mode '.$mode);
    theme_check(str_contains($html,'&lt;Unsafe title&gt;')&&!str_contains($html,'<Unsafe title>'),'escape '.$mode);
    theme_check(!str_contains($html,'Authorized body'),'no full body in collection '.$mode);
    theme_check(str_contains($html,'bp_7=2#block-7'),'pagination '.$mode);
    if ($mode==='table') theme_check(str_contains($html,'<table>')&&str_contains($html,'42')&&!str_contains($html,'photo.png'),'table fields');
    if ($mode==='gallery'||$mode==='cards') theme_check(str_contains($html,'cms-content-cards')&&str_contains($html,'photo.png'),'image grid '.$mode);
    if ($mode==='forum') theme_check(str_contains($html,'cms-forum-index')&&str_contains($html,'class="cms-topic-count"')&&str_contains($html,'</span>3</td>')&&str_contains($html,'Latest member')&&str_contains($html,cms_h(cms_t('content_closed')))&&!str_contains($html,'photo.png'),'forum table, visible activity and locked topic');
    if ($mode==='blog') theme_check(str_contains($html,'cms-blog-preview')&&str_contains($html,cms_h(cms_t('content_read'))),'blog preview');
    if ($mode==='documents') theme_check(str_contains($html,'cms-document-fields')&&str_contains($html,'href="/files/document.pdf"'),'document metadata and file');
    if ($mode==='directory') theme_check(str_contains($html,'cms-directory-entry'),'directory');
    if ($mode==='catalog') theme_check(str_contains($html,'cms-object-card'),'catalog');
    if ($mode==='agenda') theme_check(str_contains($html,'datetime="2026-12-03"')&&str_contains($html,'cms-event-row'),'event date');
    $d=theme_render(array_replace($model,['mode'=>$mode,'detail'=>true,'neighbors'=>['previous'=>'/fixture?pi_7=prev','next'=>'/fixture?pi_7=next']]));
    theme_check(str_contains($d,'data-content-view="'.$detailView.'"')&&str_contains($d,'<p>Authorized body</p>')&&str_contains($d,'&lt;Unsafe title&gt;'),'independent detail '.$mode);
    theme_check(!str_contains($d,'bp_7=2#block-7'),'detail does not show collection pagination '.$mode);
    if ($mode==='gallery') theme_check(str_contains($d,'href="/files/original.png"')&&str_contains($d,'pi_7=prev')&&str_contains($d,'pi_7=next'),'original and authorized gallery links');
}
$board=['title'=>'Support','kind'=>'catalog','parent'=>false,'href'=>'/forum/support','children'=>[],
    'topics'=>1,'posts'=>2,'last'=>['title'=>'Question','href'=>'/forum/thread#reply','author'=>'Author','date'=>'2026-12-01']];
$group=array_replace($board,['title'=>'Questions','kind'=>'category','href'=>'/forum/questions','last'=>null]);
$index=theme_render(array_replace($model,['mode'=>'forum','items'=>[],'subforums'=>[$board,$group]]),'core-content',['heading_visible'=>false]);
theme_check(str_contains($index,cms_h(cms_t('forum_subforums')))&&str_contains($index,cms_h(cms_t('forum_topic_groups')))&&str_contains($index,'href="/forum/thread#reply"'),'independent subforums and groups with a link to the latest post');
theme_check(!str_contains($index,'<h2>')&&!str_contains($index,'<table>')&&!str_contains($index,cms_h(cms_t('forum_no_topics'))),'no repeated heading or empty topic table above populated branches');
$emptyForum=theme_render(array_replace($model,['mode'=>'forum','items'=>[]]));
theme_check(str_contains($emptyForum,cms_h(cms_t('forum_no_topics')))&&!str_contains($emptyForum,'<table>'),'empty leaf offers a forum-specific empty state');
$oneFeed=theme_render(array_replace($model,['feeds'=>['json'=>'/feeds/test.json']]));
theme_check(str_contains($oneFeed,'channels.svg#json')&&str_contains($oneFeed,'aria-label="JSON Feed"')&&!str_contains($oneFeed,'channels.svg#rss'),'only the selected feed has a theme icon');
$browse=['categories'=>['parent'=>'<Category>'],'fields'=>['number'=>'Number'],'input'=>['category'=>'parent','field'=>'number','value'=>'42"&'],
    'invalid'=>false,'reset'=>'/fixture?bp_8=2','keep'=>['bp_8'=>'2'],'path'=>'/fixture'];
$html=theme_render(array_replace($model,['mode'=>'catalog','browse'=>$browse]));
theme_check(str_contains($html,'name="mc_7"')&&str_contains($html,'name="mf_7"')&&str_contains($html,'name="mv_7"'),'one public filter form');
theme_check(str_contains($html,'&lt;Category&gt;')&&str_contains($html,'42&quot;&amp;')&&str_contains($html,'value="parent" selected'),'escaped selection');
theme_check(str_contains($html,'name="bp_8" value="2"')&&str_contains($html,'/fixture?bp_8=2#block-7'),'other block retained on submit and reset');
$choiceBrowse=array_replace($browse,['fields'=>['status'=>'Status'],'input'=>['category'=>'parent','field'=>'status','value'=>'ready'],
    'choices'=>['status'=>['ready'=>['label'=>'<Ready>','href'=>'/fixture?mf_7=status&mv_7=ready#block-7']]]]);
$html=theme_render(array_replace($model,['mode'=>'catalog','browse'=>$choiceBrowse]));
theme_check(str_contains($html,'&lt;Ready&gt;')&&str_contains($html,'/fixture?mf_7=status&amp;mv_7=ready#block-7')&&str_contains($html,'aria-current="true"'),'localized choice link uses stable key and escaped label');
$html=theme_render(array_replace($model,['mode'=>'list','browse'=>array_replace($browse,['invalid'=>true]),'items'=>[]]));
theme_check(str_contains($html,'role="alert"')&&str_contains($html,cms_h(cms_t('material_filter_invalid'))),'invalid filter is visible');
$news=array_replace($model,['mode'=>'feed','items'=>[$item,$item]]);
theme_check(substr_count(theme_render($news),'cms-news-lead')===1&&!str_contains(theme_render(array_replace($news,['number'=>2])),'cms-news-lead'),'one lead story on the first page only');
$photo=array_replace($item,['image_original'=>'','summary_locale'=>'de']);
theme_check(str_contains(theme_render(array_replace($model,['mode'=>'gallery','detail'=>true,'items'=>[$photo]])),'href="/files/photo.png"'),'photo falls back to the displayed file');
theme_check(str_contains(theme_render(array_replace($model,['mode'=>'gallery','items'=>[$photo]])),'<p lang="de">Summary &amp; text'),'translated photo caption keeps its language');
$linked=array_replace($item,['last_reply_href'=>'/forum?ft_7=2#block-7-comment-11','comments_href'=>'/blog?pi_7=fixture#block-7-comments','comment_count'=>4]);
theme_check(str_contains(theme_render(array_replace($model,['mode'=>'forum','items'=>[$linked]])), 'href="/forum?ft_7=2#block-7-comment-11"'),'topic activity links to the visible reply');
$blog=array_replace($model,['mode'=>'blog','items'=>[$linked]]);
theme_check(str_contains(theme_render($blog),cms_h(cms_t('content_comments')).' (4)')&&!str_contains(theme_render(array_replace($blog,['layout'=>array_replace($blog['layout'],['display_discussion'=>'0'])])),'cms-blog-comments'),'blog discussion link follows the display setting');
$withoutDate=$item;unset($withoutDate['event_date']);
$undated=theme_render(array_replace($model,['mode'=>'agenda','items'=>[$withoutDate],'flags'=>['type'=>false,'date'=>false,'author'=>false,'summary'=>true]]));
theme_check(str_contains($undated,cms_h(cms_t('content_undated')))&&!str_contains($undated,'2026-11-28'),'publication date is not event date');
$html=theme_render(array_replace($model,['mode'=>'feed','feeds'=>['rss'=>'/feeds/block-7/rss.xml','json'=>'/feeds/block-7/feed.json']]));
theme_check(str_contains($html,'application/rss+xml')&&str_contains($html,'application/feed+json'),'feed links');
require_once DR.'/system/core/content-input.php';
$reply=['system'=>cms_content_input_fields(CMS_CONTENT_REPLY_PROFILE),'fields'=>['note'=>['title'=>'Note','field_type'=>'text','required'=>true]],'revision'=>9,'pending'=>true];
$detail=array_replace($model,['mode'=>'forum','detail'=>true,'discussion'=>true,'reply'=>$reply,'comments'=>[['attributes'=>['note'=>['title'=>'Note','field_type'=>'text','value'=>'<Reply value>']],'id'=>1,'locale'=>'en','author'=>'Member','date'=>'2026-11-28','parent_id'=>null,'body'=>'<script>bad</script>']],
    'comment_links'=>['next'=>'/fixture?ft_7=2#block-7-comments']]);
$html=theme_render($detail);
theme_check(str_contains($html,'data-content-view="forum-topic"')&&str_contains($html,'cms-thread-post')&&str_contains($html,'<p>Authorized body</p>'),'detail HTML');
theme_check(str_contains($html,'&lt;script&gt;bad&lt;/script&gt;')&&!str_contains($html,'<script>bad</script>'),'comment escaped');
$quoted=$detail;
$quoted['comments'][0]=array_replace($quoted['comments'][0],['parent_id'=>7,'quote_body'=>'<script>quoted</script>','quote_locale'=>'de','quote_author'=>'<b>Parent</b>']);
$qh=theme_render($quoted);
theme_check(str_contains($qh,'&lt;script&gt;quoted&lt;/script&gt;')&&!str_contains($qh,'<script>quoted</script>')&&str_contains($qh,'&lt;b&gt;Parent&lt;/b&gt;'),'forum quote escaped');
theme_check(str_contains($html,'name="act" value="content_comment"')&&str_contains($html,'name="csrf" value="fixture-token"'),'reply form');
theme_check(str_contains($html,'name="values[note]"')&&str_contains($html,'name="type_revision" value="9"')&&str_contains($html,'&lt;Reply value&gt;'),'reply uses common input and output controls');
theme_check(!str_contains($html,'bp_7=2#block-7'),'no collection pagination in detail');
$html=theme_render(array_replace($detail,['closed'=>true]));
theme_check(str_contains($html,cms_h(cms_t('content_closed')))&&!str_contains($html,'value="content_comment"'),'closed discussion');
$html=theme_render(array_replace($detail,['form'=>['allowed'=>false],'login'=>'/account.php']));
theme_check(str_contains($html,'/account.php')&&!str_contains($html,'value="content_comment"'),'guest discussion');
require_once DR.'/system/core/content-input.php';
$sub=['system'=>cms_content_input_fields(),'fields'=>['note'=>['title'=>'Note','field_type'=>'textarea','required'=>true],
    'flag'=>['title'=>'Flag','field_type'=>'boolean','required'=>false],
    'date'=>['title'=>'Date','field_type'=>'date','required'=>false],
    'choice'=>['title'=>'Choice','field_type'=>'choices','required'=>false,'options'=>['one'=>['title'=>'One','title_i18n'=>'{}']]]],
    'revision'=>9,'pending'=>true];
$html=theme_render(array_replace($model,['submission'=>$sub]));
theme_check(str_contains($html,'value="content_submit"')&&str_contains($html,'name="type_revision" value="9"'),'submission revision');
theme_check(str_contains($html,'name="values[note]"')&&str_contains($html,'name="values[flag]"')&&str_contains($html,'name="values[date]"')&&str_contains($html,'name="values[choice][]"'),'typed input partials');
theme_check(str_contains($html,cms_h(cms_t('content_pending'))),'moderation notice');
$sub['system']=cms_content_input_fields(CMS_CONTENT_REPLY_PROFILE);
$html=theme_render(array_replace($model,['submission'=>$sub]));
theme_check(str_contains($html,'name="body"')&&!str_contains($html,'name="title"')&&!str_contains($html,'name="summary"'),'configured author system parameters only');
$sub['system']=cms_content_input_fields(cms_content_input_profile(['title'=>1,'summary'=>2,'body'=>0]));
$html=theme_render(array_replace($model,['submission'=>$sub]));
theme_check(preg_match('/<input name="title"[^>]*>/', $html,$titleControl)===1&&!str_contains($titleControl[0],' required'),'optional title has no required attribute');
theme_check(preg_match('/<textarea name="summary"[^>]* required[^>]*>/', $html)===1&&!str_contains($html,'name="body"'),'required summary and hidden body');
$html=theme_render(array_replace($model,['items'=>[],'login_submit'=>true,'login'=>'/account.php','form'=>['allowed'=>false]]));
theme_check(str_contains($html,cms_h(cms_t('empty')))&&str_contains($html,'/account.php')&&!str_contains($html,'content_submit'),'empty guest collection');
$component=['title'=>'Component','component'=>['direction'=>'row','align'=>'start','gap'=>'normal','nodes'=>[
    ['role'=>'button','variant'=>'solid','size'=>'normal','color'=>'','contrast'=>'','href'=>'/target','action'=>'new_tab','icon'=>'none','text'=>'Go <now>'],
    ['role'=>'image','size'=>'normal','href'=>'/files/photo.png','label'=>'Photo'],
    ['role'=>'heading','text'=>'Heading'],['role'=>'rich','text'=>'<p>Approved</p>'],
    ['role'=>'text','text'=>'Plain','boolean'=>false]]]];
$html=theme_render($component);
$grouped=$component;
$grouped['component']['nodes']=[
    ['role'=>'group','depth'=>0,'direction'=>'grid','align'=>'start','gap'=>'normal'],
    ['role'=>'group','depth'=>1,'direction'=>'row','align'=>'center','gap'=>'compact'],
    ['role'=>'heading','depth'=>2,'text'=>'Nested'],
    ['role'=>'text','depth'=>0,'text'=>'Root sibling','boolean'=>false]];
$groupHtml=theme_render($grouped);
theme_check(substr_count($groupHtml,'cms-component-group')===2&&preg_match('~Nested</h3>\s*</div></div>~',$groupHtml)===1,'nested groups render and close before sibling');
theme_check(substr_count($groupHtml,'<div')===substr_count($groupHtml,'</div>'),'balanced nested wrappers');
theme_check(str_contains($html,'rel="noopener noreferrer"')&&str_contains($html,'Go &lt;now&gt;')&&str_contains($html,'<p>Approved</p>'),'component nodes');
theme_check(str_contains(theme_render(['title'=>'Text','body'=>'<plain>'],'text'),'&lt;plain&gt;'),'text block');
theme_check(str_contains(theme_render(['title'=>'Sitemap','items'=>[['url'=>'/other','title'=>'Other']]],'ext-sitemap'),'href="/other"'),'module bundled sitemap block');
theme_check(cms_theme_block_file($root,'ext-sitemap')===DR.'/templates/base-minimal/modules/sitemap/block.php','owned theme namespace');
theme_check(array_keys(cms_theme_block_forms($root,'ext-sitemap'))===['list','nav_dropdown','columns'],'previous display choices retained');
theme_check(str_contains(theme_render(['title'=>'Sitemap','items'=>[['url'=>'/other','title'=>'Other']]],'ext-sitemap',['display_variant'=>'columns']),'cms-sitemap-columns'),'bundled columns variant');
Module::$sitemap=false;
theme_check(cms_theme_block_file($root,'ext-sitemap')===null,'disabled module template not executable');
Module::$sitemap=true;
theme_check(str_contains(theme_render(['title'=>'Chat','notice'=>'','form'=>['allowed'=>false],'login'=>'/account.php'],'chat'),cms_h(cms_t('signin_required'))),'guest chat');
foreach(['../page','/etc/passwd','component','unknown','ext-missing',null,[]] as $bad)
    theme_check(cms_theme_block_file($root,$bad)===null,'unsafe or missing view');
theme_check(str_contains(theme_render(['title'=>'Bad'],'../page'),cms_h(cms_t('unavailable'))),'unknown view fallback');
theme_check(str_contains(theme_render(array_replace($model,['mode'=>'../../page'])),cms_h(cms_t('unavailable'))),'unknown mode fallback');
$formModel=['mode'=>'form','title'=>'<Write only>','notice'=>'','login'=>null,'form_input'=>[
    'fields'=>['email'=>['type'=>'email','label'=>'Email','required'=>true],
        'tags'=>['type'=>'choices','label'=>'Tags','required'=>false,'options'=>['a'=>'<A>']]],
    'id'=>7,'revision'=>3,'schema'=>9,'csrf'=>'fixture-token','lang'=>'en','checks'=>'email=a@example.test',
    'channels'=>['mail'=>'Email']]];
$html=theme_render($formModel);
theme_check(str_contains($html,'data-content-view="form"')&&str_contains($html,'value="form_submit"')&&str_contains($html,'name="values[tags][]"'),'universal form with typed fields');
theme_check(str_contains($html,'&lt;Write only&gt;')&&str_contains($html,'&lt;A&gt;')&&str_contains($html,'name="delivery_consent"'),'form escapes labels and requires delivery consent');
theme_check(!str_contains(theme_render(array_replace($formModel,['form_input'=>null])),'value="form_submit"'),'unavailable form has no POST action');
$tmp=sys_get_temp_dir().'/cms-theme-'.bin2hex(random_bytes(6));mkdir($tmp,0700);mkdir($tmp.'/modules/fixture',0700,true);
try {
    symlink($root.'/blocks/text.php',$tmp.'/modules/fixture/block.php');
    theme_check(cms_theme_block_file($tmp,'ext-fixture')===null,'symlink rejected');
    unlink($tmp.'/modules/fixture/block.php');file_put_contents($tmp.'/modules/fixture/block.php','<?php echo "extension";');
    theme_check(cms_theme_block_file($tmp,'ext-fixture')===$tmp.'/modules/fixture/block.php','canonical registered extension view');
    foreach(['unregistered','disabled'] as $name) {
        $path=$tmp.'/modules/fixture/'.$name.'.php';file_put_contents($path,'<?php echo 1;');
        try {theme_check(cms_theme_block_file($tmp,'ext-'.$name)===null,'unregistered or disabled extension is not executable');} finally {unlink($path);}
    }
} finally {if (file_exists($tmp.'/modules/fixture/block.php')||is_link($tmp.'/modules/fixture/block.php')) unlink($tmp.'/modules/fixture/block.php');rmdir($tmp.'/modules/fixture');rmdir($tmp.'/modules');rmdir($tmp);}
$detailFixture=$detail;
$golden=[];
foreach(['blog','directory','catalog','feed','list','cards','table','documents','agenda','forum','gallery'] as $mode)
    foreach([false,true] as $detail) foreach([false,true] as $image) foreach([false,true] as $summary) {
        $fixture=$item;
        if (!$image) $fixture['image']=$fixture['image_original']='';
        if (!$summary) $fixture['summary']='';
        $flags=$model['flags'];$flags['summary']=$summary;
        $golden[]=hash('sha256',theme_render(array_replace($model,['mode'=>$mode,'detail'=>$detail,'items'=>[$fixture,$fixture],'flags'=>$flags])));
    }
$pagerHtml=theme_render($model);
theme_check(str_contains($pagerHtml,'aria-current="page">1</strong>')&&str_contains($pagerHtml,'href="/fixture?bp_7=2#block-7">2</a>'),'direct page links retain the block anchor');
theme_check(count($golden)===88&&hash('sha256',implode('', $golden))==='d59461a4bfe22a2365d1cfd35df55de02f1ebeec2be55d945053e2c6c4d81ecd','88 English-localized collection and detail snapshots');
$compact=theme_render(array_replace($model,['browse'=>$browse]),'core-content',['display_variant'=>'compact','pagination_variant'=>'compact']);
theme_check(str_contains($compact,'cms-density-compact')&&str_contains($compact,'class="cms-filter-panel" open'),'compact collection exposes active filters');
theme_check(str_contains($compact,'aria-current="page">1 / 2')&&!str_contains($compact,'>2</a>')&&str_contains($compact,'?bp_7=2#block-7'),'compact pager keeps next link and anchor');
$chatModel=['title'=>'Chat','notice'=>'','audience'=>'registered','form'=>['allowed'=>true,'id'=>7,'revision'=>1,'csrf'=>'csrf','lang'=>'en'],'selected'=>null,'inbox'=>[],'kinds'=>[]];
$chatHtml=theme_render($chatModel,'chat',['display_variant'=>'compact']);
theme_check(str_contains($chatHtml,'cms-chat-compact')&&str_contains($chatHtml,'class="cms-chat-inbox" open')&&str_contains($chatHtml,'value="chat_open"'),'compact chat keeps picker and allowed forms');
theme_check(!str_contains(theme_render(array_replace($chatModel,['form'=>['allowed'=>false]]),'chat',['display_variant'=>'compact']),'value="chat_open"'),'compact chat respects denial');
theme_check(str_contains(theme_render(['title'=>'','body'=>'Body'],'text',['display_variant'=>'compact']),'<details><summary>'),'untitled text has an accessible toggle');
theme_check(str_contains(theme_render(['title'=>'A','body'=>'<body>'],'text',['display_variant'=>'aside']),'&lt;body&gt;'),'callout escapes plain text');
$schema=['number'=>['title'=>'Number','public'=>1,'archived'=>0,'parameter_key'=>'p-'.str_repeat('a',32)],
    'private'=>['title'=>'Private','public'=>0,'archived'=>0], 'retired'=>['title'=>'Retired','public'=>1,'archived'=>1]];
$cfg=['view'=>'blog','show_fields'=>1,'preview_fields'=>'number','show_author'=>'0','show_summary'=>'0','display_filters'=>'0','display_neighbors'=>'1'];
$slots=cms_theme_slots('blocks/common/collection.php','blog',$cfg,$schema);
theme_check(isset($slots['title'],$slots['field:number'])&&!isset($slots['body'],$slots['author'],$slots['summary'],$slots['image'],$slots['field:private'],$slots['field:retired']),'only selected public slots in collection');
theme_check(isset(cms_theme_slots('blocks/common/collection.php','blog',array_replace($cfg,['preview_fields'=>'photo','image_field'=>'photo']),['photo'=>['title'=>'Photo','public'=>1,'field_type'=>'image']])['image']),'selected public image only');
theme_check(cms_theme_slots('blocks/forum/forum.php','blog',$cfg,$schema)===[],'file context enforced');
theme_check(cms_theme_slots('blocks/common/detail.php','article-detail',$cfg,$schema)['body']===cms_t('body'),'detail body available');
$slots=cms_theme_feature_slots('blocks/core-content.php','blog',$cfg,['comments'=>1,'allow_create'=>1]);
theme_check(isset($slots['pagination'])&&!isset($slots['filters'],$slots['submission'],$slots['feed_links'],$slots['neighbors']),'only configured collection operations');
$slots=cms_theme_feature_slots('blocks/core-content.php','article-detail',$cfg,['comments'=>0]);
theme_check(array_keys($slots)===['neighbors'],'neighbor navigation independent of structure; discussion policy preserved');
theme_check(isset(cms_theme_feature_slots('blocks/core-content.php','article-detail',array_replace($cfg,['display_filters'=>'1']),['comments'=>0])['filters']),'detail filter diagnostic shares runtime scope');
theme_check(!cms_theme_general_snippets('blocks/chat.php',static fn($id)=>false)&&isset(cms_theme_general_snippets('blocks/chat.php',static fn($id)=>$id==='ai-chat')['send']),'module snippets follow enabled block');
theme_check(cms_theme_field(array_replace($model,['mode'=>'list','layout'=>['image_position'=>'none']]),'list',$item,'image')==='','disabled image not emitted');
theme_check(cms_theme_feature_slots('blocks/common/detail.php','article-detail',$cfg,['comments'=>1])===[],'placement functions not offered inside item partial');
$disabled=array_replace($model,['mode'=>'blog','browse'=>$browse,'feeds'=>['rss'=>'/feeds/block-7/rss.xml'],'submission'=>$sub,
    'layout'=>array_replace($model['layout'],['display_filters'=>'0','display_feed_links'=>'0','display_submission'=>'0'])]);
$html=theme_render($disabled);
theme_check(!str_contains($html,'name="mc_7"')&&!str_contains($html,'application/rss+xml')&&!str_contains($html,'value="content_submit"'),'disabled functions never render even with populated model');
$html=theme_render(array_replace($detailFixture,['layout'=>array_replace($detailFixture['layout'],['display_discussion'=>'0'])]));
theme_check(!str_contains($html,'value="content_comment"')&&!str_contains($html,'&lt;Reply value&gt;'),'discussion disabled at render boundary');
$html=theme_render(array_replace($model,['mode'=>'forum','layout'=>array_replace($model['layout'],['display_discussion'=>'0'])]));
theme_check(!str_contains($html,'cms-topic-count')&&!str_contains($html,'cms-topic-state'),'forum columns stay consistent');
$html=theme_render(array_replace($detailFixture,['mode'=>'blog','layout'=>array_replace($detailFixture['layout'],['display_neighbors'=>'1']),'neighbors'=>['next'=>'/next-fixture']]));
theme_check(str_contains($html,'/next-fixture'),'shared neighbor function works on blog detail');
theme_check(cms_theme_field(array_replace($model,['mode'=>'list','flags'=>['author'=>false]]),'list',$item,'author')===''&&cms_theme_field(array_replace($model,['mode'=>'list']),'list',$item,'body')==='','disabled or wrong-context fields not returned');
theme_check(cms_theme_field(array_replace($model,['mode'=>'list','show_fields'=>1]),'list',$item,'field:private')==='','absent value cannot be manufactured');
theme_check(cms_theme_field(array_replace($model,['mode'=>'list','show_fields'=>1]),'list',$item,'title')==='&lt;Unsafe title&gt;','one escaped scalar output');
theme_check(cms_theme_general_snippets('site/page.php')!==[]&&cms_theme_general_snippets('blocks/forum/forum.php')===[],'non-material help only in applicable files');
$literal= <<<'PHP'
<?= cms_theme_field($m, $view, $item, 'title') ?>
<?php // cms_theme_field($m, $view, $item, 'not-a-call'); ?>
<?= cms_theme_field($m, $view, $item, 'secret') ?>
<?= cms_theme_feature($m, $view, $block, 'discussion') ?>
PHP;
theme_check(cms_theme_context_notices($literal,['title'=>'Title'],[])===['cms_theme_field: secret','cms_theme_feature: discussion'],'literal context advice ignores comments');
foreach(['../site/page.php','site/../common/chrome.php','blocks/content/detail.php','template.json',null,[]] as $bad)
    theme_check(cms_theme_source_file($root,$bad)===null,'only current reviewed source paths');
foreach(cms_theme_contract() as $name=>$spec) theme_check((str_ends_with($name,'.php')?cms_theme_source_file($root,$name):cms_theme_editor_source(dirname($root),$name))!==null,'contract source exists '.$name);
foreach(cms_content_output_functions() as $spec) theme_check(isset(cms_theme_contract()[$spec[3]]),'function fragment is declared');
echo "PASS: $n actual template contract and model-rendering checks.\n";
