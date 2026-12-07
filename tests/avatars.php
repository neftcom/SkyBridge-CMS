<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require DR.'/modules/avatars/model.php';
$n=0;
function av(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
foreach(['male','female'] as $gender) foreach(['','invalid',null,[],'2000-02-29'] as $date)
    av(cms_avatars_key('gender',$gender,$date)===$gender,'gender does not require birthday');
foreach(['','unknown',null,[]] as $gender) foreach(['','2000-02-29'] as $date)
    av(cms_avatars_image('gender',$gender,$date)===null,'missing gender uses core neutral');
foreach(['decade'=>'1980','generation'=>'gen-x','zodiac'=>'aries','planet'=>'planet_venus'] as $mode=>$key) {
    foreach(['','male','female',null,[]] as $gender)
        av(cms_avatars_key($mode,$gender,'1980-03-21')===$key,'birth mode does not require gender');
    foreach(['','1980','2001-02-29','0000-01-01','2999-01-01','1980-3-21','<svg>',null,[]] as $date)
        av(cms_avatars_image($mode,'male',$date)===null,'missing/invalid birthday uses core neutral');
}
foreach([1900,1910,1920,1930,1940,1950,1960,1970,1980,1990,2000,2010,2020] as $year)
    foreach([$year,$year+1] as $birth)
        if ($birth<=(int)gmdate('Y')-1) av(cms_avatars_key('decade','',''.$birth.'-01-01')===(string)$year,'decade boundary');
av(cms_avatars_key('decade','','1899-12-31')==='decade-1890'&&cms_avatars_svg('decade-1890')!==null,'earlier decades not restricted');
foreach([1927=>'earlier',1928=>'silent',1945=>'silent',1946=>'boomers',1964=>'boomers',1965=>'gen-x',1980=>'gen-x',1981=>'millennials',1996=>'millennials',1997=>'gen-z',2012=>'gen-z',2013=>'alpha'] as $year=>$key)
    av(cms_avatars_key('generation','',"$year-01-01")===$key,'generation boundary');
foreach(['01-19'=>'capricorn','01-20'=>'aquarius','02-18'=>'aquarius','02-19'=>'pisces','02-29'=>'pisces','03-20'=>'pisces','03-21'=>'aries','04-19'=>'aries','04-20'=>'taurus','05-20'=>'taurus','05-21'=>'gemini','06-20'=>'gemini','06-21'=>'cancer','07-22'=>'cancer','07-23'=>'leo','08-22'=>'leo','08-23'=>'virgo','09-22'=>'virgo','09-23'=>'libra','10-22'=>'libra','10-23'=>'scorpio','11-21'=>'scorpio','11-22'=>'sagittarius','12-21'=>'sagittarius','12-22'=>'capricorn','12-31'=>'capricorn'] as $date=>$sign)
    av(cms_avatars_key('zodiac','','2000-'.$date)===$sign,'zodiac boundary');
$images=[];
foreach(cms_avatars_collections() as $mode=>$items) foreach($items as $key=>$label) {
    $svg=cms_avatars_svg((string)$key);
    av(is_string($svg)&&str_starts_with($svg,'<svg ')&&str_contains($svg,'viewBox="0 0 32 32"')&&!preg_match('/<(?:script|image|foreignObject)|\bhref=|\bon[a-z]+=/i',$svg),'static safe small SVG');
    av(!isset($images[$svg]),'distinct collection image');$images[$svg]=true;
}
foreach(['neutral','unknown',null,[]] as $mode) av(cms_avatars_image($mode,'male','1980-03-21')===null,'neutral and unknown modes defer to core');
av(cms_avatars_svg('../profile')===null&&cms_avatars_svg('decade-1891')===null,'invalid glyph key');
av(cms_avatars_settings_decode(null)===['mode'=>'neutral','revision'=>0],'safe unset mode');
foreach(cms_avatars_modes() as $mode) av(cms_avatars_settings_decode(json_encode(['mode'=>$mode,'revision'=>1]))['mode']===$mode,'valid persisted mode');
foreach(['{}','{"mode":"invalid","revision":1}','{"mode":"gender","revision":0}','{"mode":[],"revision":1}','{"mode":"gender","revision":"1"}'] as $raw) {
    try {cms_avatars_settings_decode($raw);throw new LogicException('invalid settings accepted');} catch(RuntimeException $e) {av(true,'invalid saved state rejected');}
}
$p=cms_module_package('avatars');$d=cms_module_extension_definition($p);
av($p['storage']==='records'&&$d['optional']&&$d['purpose']==='component'&&$d['writes']===['index'],'optional settings module');
av(!array_diff(['model.php','catalog.php','planets.php','settings.php'],cms_module_required_members($p)),'all executable members declared');
av($p['settings']===['version'=>1,'fields'=>['mode'=>['type'=>'enum','default'=>'neutral','values'=>cms_avatars_modes()]]],'one declared avatar mode catalogue');
$owned=cms_module_template_files($p);
av(count($owned)===43&&in_array('templates/base-minimal/modules/avatars/render.php',$owned,true)&&in_array('templates/admin/modules/avatars/panel.php',$owned,true),'declared template artwork and renderer');
foreach(cms_avatars_collections() as $group=>$items) foreach($items as $key=>$label) {
    if (str_starts_with((string)$key,'decade-')) continue;
    $path='templates/base-minimal/modules/avatars/'.$group.'/'.$key.'.svg';
    av(in_array($path,$owned,true)&&file_get_contents(DR.'/'.$path)===cms_avatars_svg((string)$key),'exact asset from base theme');
}
av(!cms_module_requested_state($d,[],'avatars')&&cms_module_requested_state($d,['avatars'=>true],'avatars'),'module default off');
// Render the actual administration template, using only an isolated GET
// fixture. The real database activation and POST are covered by module-lifecycle.php.
class Module {public static function enabled($id): bool {return $id==='avatars';}}
function sps_admin_csrf_input(): string {return '<input type="hidden" name="csrf" value="fixture">';}
function sps_admin_module_url(string $id): string {return 'module.php?module='.$id;}
$status='admin';$_SERVER['REQUEST_METHOD']='GET';$_COOKIE=[];
foreach (['ru','en','de','fr','it','be'] as $lang) {
    $_GET=['lang'=>$lang];ob_start();require DR.'/modules/avatars/admin.php';$html=ob_get_clean();
    av(str_contains($html,cms_h(cms_mt('avatars','help','',$lang)))&&str_contains($html,cms_h(cms_mt('avatars','fallback','',$lang))),'localized module settings');
    av(str_contains($html,cms_h(cms_mt('avatars','planet_help','',$lang)))&&str_contains($html,cms_h(cms_mt('avatars','planet_moon','',$lang))),'localized planet help and preview');
    av(substr_count($html,'class="admin-avatar-sample"')===count($images)+1&&substr_count($html,'class="admin-avatar-small"')===count($images),'all previews and small-size checks');
    av(str_contains($html,'name="csrf"')&&str_contains($html,'name="revision"')&&str_contains($html,'name="mode"'),'guarded settings form');
}
echo "PASS: $n avatar selection, fallback, vector, settings and manifest checks.\n";
