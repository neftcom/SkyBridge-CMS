<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/catalog.php';
require_once dirname(__DIR__,2).'/system/core/accounts.php';
require_once dirname(__DIR__,2).'/system/core/module-store.php';

function cms_avatars_modes(): array {return ['neutral','gender','decade','generation','zodiac','planet'];}
function cms_avatars_key($mode,$gender,$birthday): ?string {
    if ($mode==='gender') return in_array($gender,['male','female'],true)?$gender:null;
    if (!in_array($mode,['decade','generation','zodiac','planet'],true)) return null;
    try {$date=cms_account_birthday($birthday);} catch(InvalidArgumentException $e) {return null;}
    if ($date==='') return null;
    if ($mode==='planet') return cms_avatars_planet_key($date);
    $year=(int)substr($date,0,4);
    if ($mode==='decade') {
        $decade=intdiv($year,10)*10;
        return $decade>=1900&&$decade<=2020?(string)$decade:'decade-'.$decade;
    }
    if ($mode==='generation') return match(true) {
        $year<1928=>'earlier',$year<1946=>'silent',$year<1965=>'boomers',$year<1981=>'gen-x',
        $year<1997=>'millennials',$year<2013=>'gen-z',default=>'alpha'
    };
    $day=(int)str_replace('-','',substr($date,5));
    foreach ([1222=>'capricorn',1122=>'sagittarius',1023=>'scorpio',923=>'libra',823=>'virgo',723=>'leo',621=>'cancer',521=>'gemini',420=>'taurus',321=>'aries',219=>'pisces',120=>'aquarius'] as $boundary=>$sign)
        if ($day>=$boundary) return $sign;
    return 'capricorn';
}
function cms_avatars_image($mode,$gender,$birthday): ?string {
    $key=cms_avatars_key($mode,$gender,$birthday);
    return $key===null?null:cms_avatars_svg($key);
}
function cms_avatars_settings_address(): array {
    return cms_store_address(sps_data_path('modules/avatars/settings.json'))??throw new LogicException('Avatar settings address unavailable.');
}
function cms_avatars_settings_decode(?string $raw): array {
    if ($raw===null) return ['mode'=>'neutral','revision'=>0];
    $value=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if (!is_array($value)||count($value)!==2||!in_array($value['mode']??null,cms_avatars_modes(),true)||
        !is_int($value['revision']??null)||$value['revision']<1||$value['revision']===PHP_INT_MAX)
        throw new RuntimeException('Invalid avatar settings.');
    return $value;
}
function cms_avatars_settings(?PDO $db=null): array {return cms_avatars_settings_decode(cms_store_read(cms_avatars_settings_address(),$db));}
function cms_avatars_settings_save($mode,$revision): void {
    if (!in_array($mode,cms_avatars_modes(),true)||!is_string($revision)||!preg_match('/^(?:0|[1-9][0-9]*)$/D',$revision))
        throw new InvalidArgumentException(cms_t('request_rejected'));
    cms_transaction(cms_db(),static function(PDO $db) use($mode,$revision) {
        cms_store_reserve_inside($db);
        if (!Module::enabled('avatars')) throw new DomainException(cms_t('access_denied'));
        $current=cms_avatars_settings($db);
        if ((string)$current['revision']!==$revision) throw new DomainException(cms_t('mt_stale'));
        if ($current['mode']===$mode) return;
        if ($current['revision']>=PHP_INT_MAX-1) throw new DomainException(cms_t('settings_save_failed'));
        cms_store_write_inside($db,cms_avatars_settings_address(),json_encode(['mode'=>$mode,'revision'=>$current['revision']+1],JSON_THROW_ON_ERROR));
    });
}
function cms_avatars_collections(): array {
    $decades=[];
    for ($year=1900;$year<=intdiv((int)gmdate('Y'),10)*10;$year+=10)
        $decades[$year<=2020?(string)$year:'decade-'.$year]=(string)$year.'–'.($year+9);
    return [
        'gender'=>['male'=>'male','female'=>'female'],
        'decade'=>$decades,
        'generation'=>['earlier'=>'earlier','silent'=>'silent','boomers'=>'boomers','gen-x'=>'gen_x','millennials'=>'millennials','gen-z'=>'gen_z','alpha'=>'alpha'],
        'zodiac'=>array_combine(['aries','taurus','gemini','cancer','leo','virgo','libra','scorpio','sagittarius','capricorn','aquarius','pisces'],['aries','taurus','gemini','cancer','leo','virgo','libra','scorpio','sagittarius','capricorn','aquarius','pisces']),
        'planet'=>array_column(cms_avatars_planets(),'key','key')
    ];
}
