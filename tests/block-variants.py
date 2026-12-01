"""Exercise separate placements and two themes against one installed SQLite database."""
from pathlib import Path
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
    (site / 'templates/themes.json').write_text('{"second":"Alternative","missing":"Incomplete"}')
    (theme / 'blocks/navigation.php').write_text('<?php echo "second-nav ".$form;')
    (theme / 'blocks/text.php').write_text('<?php echo "second-text ".$form;')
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
        return [['id'=>21,'href'=>'/','label'=>'Home','current'=>false],['id'=>22,'href'=>'/forum','label'=>'Forum','current'=>true]];
    }
}
function ck($ok,$name) {if (!$ok) throw new LogicException($name);}
$home=new Page(str_repeat('a',32));$forum=new Page(str_repeat('b',32));$config=(object)['template'=>'base-minimal'];
ck(array_keys(sps_external_themes())===['second'],'only complete declared theme');
$options=['view'=>'list','parents'=>[22=>21],'sections'=>[$forum->uid=>'nav_dropdown']];
cms_nav_save_options(cms_db(),'gorizont',$options);
ck(!str_contains(cms_nav_block($home,$config),'<details'),'site inherits list');
ck(str_contains(cms_nav_block($forum,$config),'<details open>'),'forum dropdown on same theme');
ck(!str_contains(cms_nav_block($forum,$config,'gorizont','nav_tree'),'<details'),'explicit tree');
ck(str_contains(cms_nav_block($forum,$config,'gorizont','breadcrumbs'),'<ol>'),'current trail');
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
