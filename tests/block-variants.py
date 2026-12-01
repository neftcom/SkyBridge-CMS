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
    for widget in ('header-search','section-directory','page-tabs'):
        key='blocks/'+widget+'.php'
        del manifest['variants'][widget],manifest['files'][key]
        (earlier/key).unlink()
    (earlier/'template.json').write_text(json.dumps(manifest))
    subprocess.run(['php', '-d', 'error_reporting=-1', '-r', r"""
define('DR',getcwd());
require DR.'/system/core/navigation-view.php';
require_once DR.'/system/core/db.php';
class Module {
    static function registry(): array {
        return ['base-minimal'=>['theme'=>['minimal'=>true,'directory'=>'templates/base-minimal']]];
    }
    static function isTemlate($id): bool {return true;}
}
class Page {
    public $id='forum';
    function __construct(public string $uid) {}
    static function exists($id): bool {return true;}
    function menuModel($config): array {
        return [['id'=>21,'href'=>'/','label'=>'Home','current'=>false],['id'=>22,'href'=>'/forum','label'=>'Forum','current'=>true],['id'=>23,'href'=>'/topics','label'=>'Topics','current'=>false],['id'=>24,'href'=>'/archive','label'=>'Archive','current'=>false]];
    }
}
function ck($ok,$name) {if (!$ok) throw new LogicException($name);}
$home=new Page(str_repeat('a',32));$forum=new Page(str_repeat('b',32));$config=(object)['template'=>'base-minimal'];
ck(array_keys(sps_external_themes())===['second','earlier'],'only complete declared theme');
$options=['view'=>'list','parents'=>[22=>21,23=>22,24=>800],'sections'=>[$forum->uid=>'nav_dropdown']];
cms_nav_save_options(cms_db(),'gorizont',$options);
ck(!str_contains(cms_nav_block($home,$config),'<details'),'site inherits list');
ck(str_contains(cms_nav_block($forum,$config),'<details open>'),'forum dropdown on same theme');
ck(!str_contains(cms_nav_block($forum,$config,'gorizont','nav_tree'),'<details'),'explicit tree');
ck(str_contains(cms_nav_block($forum,$config,'gorizont','breadcrumbs'),'<ol>'),'current trail');
$model=cms_nav_model($forum,$config,'gorizont');
ck($model['levels']===[[21,24],[22],[23]]&&$model['branch']===[[21,22],[23]],'visible path, siblings, immediate children and promoted orphan');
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
ck(render($root,$block)==='second-text normal','theme default');
ck(render($root,$block+['display_variant'=>'compact'])==='second-text compact','instance setting');
ck(render($root,$block+['display_variant'=>'compact'],'normal')==='second-text normal','template override');
ck(render($root,$block+['display_variant'=>'not-in-theme'])==='second-text normal','unavailable variant');
$options['sections']=[];cms_nav_save_options(cms_db(),'gorizont',$options);
ck(cms_nav_block(new Page($forum->uid),$config)==='second-nav list','return to inherited form');
"""], cwd=site, check=True)
print('PASS: shared site/forum navigation, trail, two block placements, two themes, override and inheritance.')
