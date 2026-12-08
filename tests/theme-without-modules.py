#!/usr/bin/env python3
"""Exercise the actual core renderer with no optional PHP modules installed."""
from pathlib import Path
import json, shutil, subprocess, tempfile
root=Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as work:
    site=Path(work)/'site'
    for name in ('system','templates','data'):
        shutil.copytree(root/name,site/name)
    shutil.copy2(root/'error.php',site/'error.php')
    (site/'modules').mkdir()
    code=r'''
define('DR',getcwd());
require_once DR.'/system/site-templates.php';
function ck($ok,$msg){if (!$ok) throw new LogicException($msg);}
ck(!class_exists('Module',false),'no module class needed');
ck(array_keys(sps_site_template_catalog())===['base-minimal','veda'],'theme discovery independent of module files');
ck(sps_site_template_root('base-minimal')===DR.'/templates/base-minimal','Independent theme available');
ck(sps_site_template_root('unknown')===DR.'/templates/base-minimal','safe registered fallback');
require_once DR.'/system/core/account-avatar.php';
foreach(array_keys(sps_site_template_catalog()) as $theme) {
    $Config=(object)['template'=>$theme];
    ck(cms_account_avatar_neutral()===file_get_contents(sps_site_template_root($theme).'/'.CMS_THEME_NEUTRAL_AVATAR),'neutral avatar without optional module');
}
unset($Config);
require_once DR.'/system/classes/Module.dat';
require_once DR.'/system/classes/Page.dat';
ck(!isset(cms_module_discovery()['packages']['base-minimal']),'theme not discovered as package');
ck(!Module::exists('base-minimal'),'no theme module registered');
foreach(glob(DR.'/modules/*',GLOB_ONLYDIR) as $p) throw new LogicException('Optional package present');
$Config=(object)['template'=>'base-minimal','header'=>'Core &amp; theme','indexPage'=>'index'];
$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true,'locale'=>null];
$page=Page::find('index',$Config);$MODULE_URI='/';$layout=sps_site_layout_handler($Config->template,$page->template);
require_once DR.'/system/core/page-view.php';
$vm=cms_page_view($page,$Config,$MODULE_URI);
ck(is_array($vm)&&$vm['heading']!==''&&!function_exists('base_minimal_head'),'view model prepared before theme PHP executes');
ob_start();require DR.'/system/core/page-dispatch.php';$html=ob_get_clean();
ck(str_contains($html,'Core &amp; theme')&&str_contains($html,'<main id="main"')&&str_contains($html,'https://example.test/'),'core page dispatcher renders seed page');
ck(!str_contains($html,'modules/base-minimal')&&!str_contains($html,'ext-sitemap'),'no missing module fallback or dispatch');
'''
    subprocess.run(['php','-d','error_reporting=-1','-r',code],cwd=site,check=True)
    # Each subprocess is a new request: invalid/unregistered/symlink files must not
    # become executable merely because a directory is present.
    probe=r'''
define('DR',getcwd());require DR.'/system/site-templates.php';
$d=sps_site_template_discovery();echo json_encode([array_keys($d['themes']),count($d['errors'])],JSON_THROW_ON_ERROR);
'''
    def catalog():
        return json.loads(subprocess.check_output(['php','-r',probe],cwd=site))
    themes=site/'templates/themes.json'
    # Exercise independent synthetic theme registration and invalid-catalog scenarios.
    # Exercise physical absence of the optional theme in the same disposable tree.
    shutil.rmtree(site/'templates/veda')
    themes.write_text(json.dumps({'base-minimal':'Minimal'}));original=themes.read_bytes()
    assert catalog()==[['base-minimal'],0],'neutral-only deployment remains discoverable'
    shutil.copytree(site/'templates/base-minimal',site/'templates/second')
    assert catalog()==[['base-minimal'],0],'undeclared theme hidden'
    themes.write_text(json.dumps({'base-minimal':'Minimal','second':'Second','../system':'Bad','admin':'Bad'}))
    assert catalog()==[['base-minimal','second'],2],'declared complete theme only'
    asset=site/'templates/second/components/icons/avatar-neutral.svg'
    original_avatar=asset.read_bytes()
    asset.write_bytes(original_avatar.replace(b'#f0f1f2',b'#ddddee'))
    avatar_probe=r"""
define('DR',getcwd());require DR.'/system/core/account-avatar.php';
$Config=(object)['template'=>'second'];echo cms_account_avatar_neutral();
"""
    assert subprocess.check_output(['php','-r',avatar_probe],cwd=site)==asset.read_bytes()!=original_avatar,'active theme chooses its own artwork'
    asset.unlink()
    assert catalog()==[['base-minimal'],3],'missing neutral avatar invalidates theme'
    asset.symlink_to(site/'templates/base-minimal/components/icons/avatar-neutral.svg')
    assert catalog()==[['base-minimal'],3],'symlink neutral avatar rejected'
    asset.unlink();asset.write_text('not an SVG')
    assert catalog()==[['base-minimal'],3],'invalid neutral avatar rejected'
    asset.write_bytes(original_avatar)
    assert catalog()==[['base-minimal','second'],2],'valid asset restored'
    (site/'templates/second/site/page.php').unlink()
    assert catalog()==[['base-minimal'],3],'incomplete theme hidden'
    (site/'templates/second/site/page.php').symlink_to(site/'templates/base-minimal/site/page.php')
    assert catalog()==[['base-minimal'],3],'symlink theme file rejected'
    themes.write_text('{bad')
    assert catalog()==[[],1],'malformed catalogue fails closed'
    themes.write_bytes(original)
    (site/'templates/base-minimal/site/page.php').unlink()
    assert catalog()==[[],1],'missing required base file fails closed'
print('PASS: core seed page renders with all optional modules physically absent; theme catalogue and neutral avatar scenarios.')
