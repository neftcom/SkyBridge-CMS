<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require DR.'/modules/avatars/model.php';
$n=0;
function planet_check(bool $ok,string $label): void {
    global $n;
    if (!$ok) throw new LogicException($label);
    ++$n;
}
$cases=['2000-01-03'=>'planet_moon','2000-01-04'=>'planet_mars','2000-01-05'=>'planet_mercury',
    '2000-01-06'=>'planet_jupiter','2000-01-07'=>'planet_venus','2000-01-08'=>'planet_saturn','2000-01-09'=>'planet_sun',
    '2000-02-29'=>'planet_mars','1900-01-01'=>'planet_moon','1899-12-31'=>'planet_sun','0001-01-01'=>'planet_moon'];
$original=date_default_timezone_get();
try {
    foreach(['UTC','Pacific/Kiritimati','America/Adak'] as $zone) {
        date_default_timezone_set($zone);
        foreach($cases as $date=>$expected) foreach(['','male','female',null,[]] as $gender)
            planet_check(cms_avatars_key('planet',$gender,$date)===$expected,'civil date and gender independence');
    }
} finally {date_default_timezone_set($original);}
foreach(['','2001-02-29','1900-02-29','0000-01-01','2999-01-01','2000-1-3','2000-01-03T00:00:00Z',null,[]] as $date)
    planet_check(cms_avatars_image('planet','male',$date)===null,'missing or invalid date uses neutral fallback');
$keys=array_values(array_slice($cases,0,7));
planet_check(array_keys(cms_avatars_collections()['planet'])===$keys,'preview order matches ISO weekdays');
planet_check(in_array('planet',cms_avatars_modes(),true),'mode available');
planet_check(cms_avatars_settings_decode(null)===['mode'=>'neutral','revision'=>0],'default remains neutral');
planet_check(cms_avatars_settings_decode('{"mode":"planet","revision":1}')===['mode'=>'planet','revision'=>1],'existing settings contract');
$seen=[];
foreach(array_slice($cases,0,7) as $date=>$key) {
    $svg=cms_avatars_image('planet','',$date);
    planet_check(is_string($svg)&&$svg===cms_avatars_svg($key),'uses shared vector renderer');
    planet_check(str_contains($svg,'viewBox="0 0 32 32"')&&!str_contains($svg,$date)&&!preg_match('/<(?:script|image|foreignObject|text)|\bhref=|\bon[a-z]+=/i',$svg),'no personal data, external resources or executable markup');
    planet_check(!isset($seen[$svg]),'distinct vector');$seen[$svg]=true;
}
planet_check(cms_avatars_key('zodiac','','1980-03-21')==='aries','zodiac remains independent');
planet_check(cms_avatars_key('gender','male','')==='male','gender mode unchanged');
echo "PASS: $n planet avatar, date, locale-independent selection and safe vector checks.\n";
