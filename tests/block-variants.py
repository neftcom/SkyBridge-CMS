"""Exercise separate placements and two themes against one installed SQLite database."""
from pathlib import Path
import json
import shutil
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as work:
    site = Path(work) / 'site'
    shutil.copytree(root, site, ignore=shutil.ignore_patterns('.git', 'docs', 'tests'))
    subprocess.run(['php', str(site / 'system/cli/init-site.php'), 'Themes', 'owner@example.test',
                    'https://example.test'], input='development-fixture-password-123\n', text=True, check=True)
    theme = site / 'templates/second'
    shutil.copytree(site / 'templates/base-minimal', theme)
    (site / 'templates/themes.json').write_text('{"second":"Alternative","earlier":"Earlier theme","missing":"Incomplete"}')
    (theme / 'blocks/navigation.php').write_text('<?php echo "second-nav ".$form;')
    (theme / 'blocks/text.php').write_text('<?php echo "second-text ".$form;')
    earlier=site/'templates/earlier'
    shutil.copytree(theme,earlier)
    manifest=json.loads((earlier/'template.json').read_text())
    for widget in ('breadcrumbs','header-search','section-directory','page-tabs'):
        key='blocks/'+widget+'.php'
        del manifest['variants'][widget],manifest['files'][key]
        for f in manifest.get('variant_files',{}).pop(widget,{}).values():
            del manifest['files'][f]
            (earlier/f).unlink()
        (earlier/key).unlink()
    (earlier/'template.json').write_text(json.dumps(manifest))
    manifest=json.loads((theme/'template.json').read_text())
    for block,variant,views in [('text','quiet',[]),('core-content','compact',['gallery','gallery-photo'])]:
        if not views: manifest['variants'][block][variant]='component_value_compact'
        for surface in views or [variant]:
            rel=f'blocks/variants/{block}/{surface}.php'
            f=theme/rel
            f.parent.mkdir(parents=True,exist_ok=True)
            f.write_text('<?php echo "bespoke '+surface+'";')
            manifest['files'][rel]=[manifest['files'][f'blocks/{block}.php'][0],[],[],views and [surface]]
            choices=manifest['variant_files'].setdefault(block,{})
            if views: choices.setdefault(variant,{})[surface]=rel
            else: choices[variant]=rel
    (theme/'template.json').write_text(json.dumps(manifest))
    invalid=site/'templates/missing'
    shutil.copytree(theme,invalid)
    (invalid/'blocks/variants/text/quiet.php').unlink()
    subprocess.run(['php', '-d', 'error_reporting=-1', '-r', r"""
define('DR',getcwd());
require DR.'/system/core/navigation-view.php';
require $argv[1];
require_once DR.'/system/core/blocks.php';
class Module {
    static function registry(): array {
        return ['base-minimal'=>['theme'=>['minimal'=>true,'directory'=>'templates/base-minimal']]];
    }
    static function isTemlate($id): bool {return true;}
    static function enabled($id): bool {return false;}
}
require_once DR.'/system/classes/Page.dat';
require_once DR.'/system/core/accounts.php';
function ck($ok,$name) {if (!$ok) throw new LogicException($name);}
$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true,'locale'=>null,'home_uid'=>''];
$_GET=[];$_COOKIE=[];
$db=cms_db();$config=(object)['template'=>'base-minimal','indexPage'=>'index'];
$GLOBALS['Config']=$config;$home=Page::find('index',$config);
$fixture=['forum'=>[str_repeat('b',32),'Forum',1,1],'topics'=>[str_repeat('c',32),'Topics',1,1],
    'archive'=>[str_repeat('d',32),'Archive',1,1],'hidden'=>[str_repeat('e',32),'Hidden marker',1,0],
    'restricted'=>[str_repeat('f',32),'Restricted marker',2,1]];
foreach($fixture as $slug=>[$uid,$name,$access,$published])
    cms_fixture_document_insert($db,'INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,?,?,?,?,1,0,0,?)',
        [$uid,$slug,$name,$name,$access,$published,cms_page_seed()['body_json']]);
cms_query($db,"DELETE FROM core_navigation_links WHERE group_id='gorizont'");
foreach([[21,$home->uid,'Home'],[22,$fixture['forum'][0],'Forum'],[23,$fixture['topics'][0],'Topics'],[24,$fixture['archive'][0],'Archive'],
    [800,$fixture['hidden'][0],'Hidden marker'],[801,$fixture['restricted'][0],'Restricted marker']] as [$id,$uid,$label])
    cms_query($db,"INSERT INTO core_navigation_links(id,group_id,page_uid,label,position) VALUES(?,'gorizont',?,?,?)",[$id,$uid,$label,$id]);
cms_query($db,"INSERT INTO core_navigation_links(id,group_id,url,label,position) VALUES(802,'gorizont','/restricted','Restricted raw link',802)");
$forum=Page::find('forum',$config);
ck(array_keys(sps_external_themes())===['second','earlier'],'only complete declared theme');
$options=['view'=>'list','parents'=>[22=>21,23=>22,24=>800],'sections'=>[$forum->uid=>'nav_dropdown'],
    'widgets'=>['header-search'=>'field']];
cms_nav_save_options(cms_db(),'gorizont',$options);
ck(!str_contains(cms_nav_block($home,$config),'<details'),'site inherits list');
ck(str_contains(cms_nav_block($forum,$config),'<details open>'),'forum dropdown on same theme');
ck(!str_contains(cms_nav_block($forum,$config,'gorizont','nav_tree'),'<details'),'explicit tree');
ck(str_contains(cms_nav_block($forum,$config,'gorizont','breadcrumbs'),'<ol>'),'current trail');
$model=cms_nav_model($forum,$config,'gorizont');
ck($model['levels']===[[21,24],[22],[23]]&&$model['branch']===[[21,22],[23]],'visible path, siblings, immediate children and promoted orphan');
$actor=cms_account_create('nav-reader','reader@example.test','fixture-password-nav',true);
cms_query($db,"INSERT OR IGNORE INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('site','','member','page.restricted')");
$token=str_repeat('a',64);
cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',[hash('sha256',$token),$actor,'https://example.test',time()+300]);
$_COOKIE['__Host-cms_user']=$token;$GLOBALS['User']=(object)['authorized'=>true,'id'=>$actor];
$authorized=cms_nav_model($forum,$config,'gorizont');
ck(isset($authorized['items'][801],$authorized['items'][802])&&!isset($authorized['items'][800]),'real session grants restricted page and raw local URL but not hidden page');
cms_query($db,'UPDATE core_user_sessions SET expires_at=? WHERE token_hash=?',[time()-1,hash('sha256',$token)]);
$expired=cms_nav_model($forum,$config,'gorizont');
ck(!isset($expired['items'][801],$expired['items'][802])&&$expired===$model,'expired session does not reuse authorized menu');
unset($_COOKIE['__Host-cms_user'],$GLOBALS['User']);
$currentLabel=null;
ck(str_contains(cms_nav_block($forum,$config,'gorizont','levels',$currentLabel),'base-nav-levels')&&$currentLabel==='Forum','custom navigation file and current page label');
ck(cms_site_widget_render(sps_site_template_root('base-minimal'),'breadcrumbs','off',$model)==='','hidden breadcrumb placement');
ck(!str_contains(cms_nav_block($forum,$config,'gorizont','children'),'Archive'),'contextual list omits unrelated branches');
$root=sps_site_template_root('base-minimal');
$options['widgets']=['header-search'=>'field','page-tabs'=>'vertical'];
$options['section_widgets']=[$forum->uid=>['header-search'=>'disclosure']];
$context=['scope'=>$forum->uid,'options'=>$options];
ck(cms_site_widget_form($context,$root,'header-search')==='disclosure'&&cms_site_widget_form($context,$root,'header-search','menu')==='menu','local choice and template override');
ck(cms_site_widget_form($context,$root,'page-tabs')==='vertical','independent inheritance');
ck(cms_site_widget_form($context,sps_site_template_root('earlier'),'header-search')===null,'earlier theme keeps existing header');
$settings=cms_nav_group('gorizont');$post=['group_id'=>'gorizont','revision'=>$settings['revision'],'view'=>'levels','directory_policy'=>'show','widgets'=>['header-search'=>'field','section-directory'=>'list']];
$GLOBALS['Config']=$config;
cms_nav_link_action('save_view',$post);
$current=cms_nav_group('gorizont');
ck(cms_nav_options($current['content'])['directory_policy']==='show','settings persist');
try {cms_nav_link_action('save_view',$post);throw new LogicException('Stale save accepted');} catch (DomainException) {}
$post['revision']=$current['revision'];$post['widgets']['page-tabs']='invented';
try {cms_nav_link_action('save_view',$post);throw new LogicException('Unsupported choice accepted');} catch (InvalidArgumentException) {}
ck(cms_nav_group('gorizont')===$current,'invalid save is atomic');
cms_nav_save_options(cms_db(),'gorizont',$options);
$config->template='second';
ck(cms_nav_block($forum,$config)==='second-nav nav_dropdown','theme switch keeps scope');
ck(cms_nav_block($home,$config)==='second-nav list','site keeps different form');
$block=['view'=>'text','id'=>1,'data'=>['title'=>'Title','body'=>'Text']];
function render($root,$block,$override=null) {ob_start();cms_theme_render_block($root,$block,$override);return ob_get_clean();}
$root=sps_site_template_root('second');
ck(render($root,$block,'quiet')==='bespoke quiet','author-defined variant dispatch');
ck(cms_theme_content_path('gallery',$root,'compact')==='blocks/variants/core-content/gallery.php'
    &&cms_theme_content_path('gallery-photo',$root,'compact')==='blocks/variants/core-content/gallery-photo.php'
    &&cms_theme_content_path('forum',$root,'compact')===cms_theme_content_path('forum',$root),'independent collection and detail templates');
ck(cms_theme_editor_id('style.css','second')!==cms_theme_editor_id('style.css','earlier')
    &&cms_theme_editor_source(DR.'/templates','blocks/variants/text/quiet.php','second')!==null,'theme-specific editor');
ck(render($root,$block)==='second-text normal','theme default');
ck(render($root,$block+['display_variant'=>'compact'])==='second-text compact','instance setting');
ck(render($root,$block+['display_variant'=>'compact'],'normal')==='second-text normal','template override');
ck(render($root,$block+['display_variant'=>'not-in-theme'])==='second-text normal','unavailable variant');
$options['sections']=[];cms_nav_save_options(cms_db(),'gorizont',$options);
ck(cms_nav_block($forum,$config)==='second-nav list','same page object sees updated inherited form');
$uid=sps_page_read_metadata('index')['uid'];
$group=cms_nav_save_group(['group_id'=>'side-menu','kind'=>'links','side'=>'left','title'=>'Topics','position'=>1,'revision'=>0]);
$placement=cms_block_save(['page_uid'=>$uid,'module_id'=>'@navigation','position'=>19,'enabled'=>1,'config'=>['group'=>$group,'display_variant'=>'levels','title'=>'Sidebar']]);
$crumbs=cms_block_save(['page_uid'=>$uid,'module_id'=>'@breadcrumbs','position'=>20,'enabled'=>1,'config'=>['group'=>$group,'display_variant'=>'compact']]);
$groupRow=cms_nav_group($group);
cms_query($db,'INSERT INTO core_navigation_links(group_id,page_uid,label,position) VALUES(?,?,?,0)',[$group,$fixture['topics'][0],'Topics side']);
$main=cms_block_save(['page_uid'=>$uid,'module_id'=>'@navigation','position'=>21,'enabled'=>1,'config'=>['group'=>'gorizont','title'=>'Main copy']]);
$navigation=null;
$planned=array_column(cms_block_models($home,$navigation,$config),'data','id');
ck(isset($planned[$placement],$planned[$crumbs],$planned[$main])&&$navigation!==null,'navigation placements and shell share the API plan');
ck($planned[$placement]['items']===$planned[$crumbs]['items']&&array_column($planned[$placement]['items'],'label')===['Topics side'],'independent side group routes to both placed variants');
ck($planned[$main]['items']===$navigation['model']['items']&&$planned[$main]['placement']===$main,'main group projection reused by shell and placement');
cms_block_delete($uid,$main,1);
try {cms_nav_delete_group(['group_id'=>$group,'revision'=>$groupRow['revision']]);throw new LogicException('Removed a navigation source in use');} catch(DomainException) {}
ck(cms_block_contract('@navigation')['view']==='navigation'&&cms_nav_admin_model($forum->uid,$root)['pages']===[],'placed menu and scoped settings need no page listing');
$html=render($root,['id'=>$placement,'view'=>'navigation','display_variant'=>'levels','data'=>$model+['placement'=>$placement]]);
ck(str_contains($html,'id="block-'.$placement.'"')&&str_contains($html,'Topics'),'placed menu uses theme and visible model');
ck(str_contains(render($root,['id'=>$crumbs,'view'=>'breadcrumbs','display_variant'=>'compact','data'=>$model+['placement'=>$crumbs]]),'aria-current="page"'),'placed trail uses current link');
cms_block_delete($uid,$placement,1);cms_block_delete($uid,$crumbs,1);
cms_nav_delete_group(['group_id'=>$group,'revision'=>$groupRow['revision']]);

""",str(root/'tests/document-fixture.php')], cwd=site, check=True)
print('PASS: shared site/forum navigation, trail, two block placements, two themes, override and inheritance.')
