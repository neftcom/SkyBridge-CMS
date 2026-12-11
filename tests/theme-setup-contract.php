<?php
// Synthetic theme and module declarations, in an isolated source fixture.
if(PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/system/install-site.php';
function ck($ok,string $label): void {if(!$ok) throw new LogicException($label);}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){return;}throw new LogicException('Expected setup refusal.');}
$theme='fixture-theme';$consumer='geometry-consumer-fixture';$origin='https://setup.example.test';
$recipe=cms_theme_setup($theme);$base=cms_theme_setup('base-minimal');
ck(array_keys(cms_theme_setup_catalogue())===['base-minimal',$theme],'Two registered recipes');
ck(sps_site_template_root('unknown')===realpath(dirname(__DIR__).'/templates/base-minimal'),'Safe visual fallback');
$plan=sps_install_choice(['mode'=>'theme','theme'=>$theme]);
ck($plan['theme']===$theme&&$plan['selection']['blocks']===['geometry']&&in_array('text-library',$plan['selection']['activate'],true),'Explicit composition');
ck(in_array($consumer,$plan['selection']['modules'],true)&&!in_array($consumer,$plan['selection']['activate'],true),'Inactive dependency consumer remains inactive');
ck(in_array('feeds',$plan['selection']['activate'],true)&&in_array('sitemap',$plan['selection']['activate'],true),'Fixture explicitly activates the public feed and sitemap consumers exercised by native installation');
$manual=sps_install_choice(['mode'=>'manual']);
ck($manual['selection']===['blocks'=>[],'modules'=>[],'activate'=>[]],'No implicit activation');
$chosen=sps_install_choice(['mode'=>'manual','blocks'=>['geometry'],'modules'=>[$consumer]]);
ck($chosen['selection']['activate']===[$consumer],'Explicit manual selection');
reject(fn()=>sps_install_choice(['mode'=>'manual','modules'=>[$consumer]]));
reject(fn()=>sps_install_choice(['mode'=>'manual','blocks'=>['geometry','geometry']]));
reject(fn()=>sps_install_choice(['mode'=>'theme','theme'=>'../fixture-theme']));
reject(fn()=>sps_install_choice(['mode'=>'manual','modules'=>['file_manager']]));
reject(fn()=>sps_install_choice(['mode'=>'manual','public_features'=>['module.veda.view_3d']]));
reject(fn()=>sps_install_choice(['mode'=>'manual','public_features'=>['files.private']]));
$withPage=sps_install_choice(['mode'=>'manual','modules'=>['text-library'],'module_pages'=>[
    ['module'=>'text-library','slug'=>'books','title'=>'Books','config'=>['size'=>30,'collection'=>'']]]]);
$pages=sps_install_module_plan($origin,'en',$withPage['setup'],$withPage['selection']);
ck(count($pages)===1&&$pages[0]['slug']==='books'&&$pages[0]['config']['size']===30,'Manual output parameters');
reject(fn()=>sps_install_choice(['mode'=>'manual','module_pages'=>[['module'=>'text-library','slug'=>'books','title'=>'Books','config'=>[]]]]));
$builder=cms_site_builder_model(null,$origin);
foreach(['ru','en','de','fr','it','be'] as $lang) {
    $library=sps_install_module_plan($origin,$lang,$recipe,$plan['selection']);
    ck(count($library)===1&&$library[0]['module']==='text-library'&&$library[0]['slug']==='library','Library placement');
    ck(str_contains($library[0]['config']['collection_labels'],'books|'),'Localized collection');
    $full=sps_install_profile_model($builder,$lang,true,$recipe);
    $quick=sps_install_profile_plan($builder,['profiles_complete'=>'1','profiles'=>array_keys($recipe['profiles'])],$lang,$recipe);
    foreach($recipe['profiles'] as $id=>$p) {
        $key='new-'.$id;$row=$full['rows'][$key];
        ck($row===$quick['sections'][$key]&&$row['address']===$p['address']&&$row['title']===$p['titles'][$lang]&&$row['active']===1,'Localized section');
    }
    ck(!array_filter(sps_install_profile_model($builder,$lang,true,$base)['rows'],static fn($r)=>$r['active']),'Manual sections initially off');
}
echo "NEUTRAL_SETUP_CONTRACT=PASS\n";
