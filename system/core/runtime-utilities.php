<?php
// Shared pure utilities and validated mail boundary.
function random($length): string {
    if (!is_int($length)||$length<0) throw new InvalidArgumentException('Invalid random string length.');
    $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
    $value='';
    for ($i=0;$i<$length;++$i) $value.=$alphabet[random_int(0,strlen($alphabet)-1)];
    return $value;
}
function sbstrm($string,$offset,$length,$trimmarker='...'): string {
    if (!is_string($string)||!is_int($offset)||!is_int($length)||$length<0||!preg_match('//u',$string))
        throw new InvalidArgumentException('Invalid text slice.');
    $total=iconv_strlen($string,'UTF-8');
    $slice=iconv_substr($string,$offset,$length,'UTF-8');
    if ($slice===false||$total===false) throw new RuntimeException('Invalid text encoding.');
    $start=$offset<0?max(0,$total+$offset):$offset;
    return $slice.($start+$length<$total?$trimmarker:'');
}
function addmail($to,$theme,$message,$from=''): bool {
    if (!is_string($to)||!filter_var($to,FILTER_VALIDATE_EMAIL)||!is_string($theme)||
        !is_string($message)||!is_string($from)||preg_match('/[\x00-\x1f\x7f]/',$theme)||
        ($from!==''&&!filter_var($from,FILTER_VALIDATE_EMAIL))) return false;
    $headers=['MIME-Version'=>'1.0','Content-Type'=>'text/plain; charset=UTF-8','Content-Transfer-Encoding'=>'8bit'];
    if ($from!=='') $headers['From']=$from;
    return mail($to,'=?UTF-8?B?'.base64_encode($theme).'?=',$message,$headers);
}
function specfilter($text): string {
    return str_replace(["\r","\n","\0","\v"],'',(string)$text);
}
function convert_size($bytes): string {
    $value=max(0,(float)$bytes);
    foreach(['b','Kb','Mb','Gb','Tb','Pb'] as $unit) {
        if ($value<1024||$unit==='Pb') return (string)round($value,$unit==='b'?0:2).' '.$unit;
        $value/=1024;
    }
    throw new LogicException('Unreachable unit.');
}
function numDec($number,$forms): string {
    $n=abs((int)$number);
    if ($n%100>=11&&$n%100<=14) return $forms[2];
    return $forms[match($n%10) {1=>0,2,3,4=>1,default=>2}];
}
function human_time($seconds,string $locale='ru'): string {
    require_once __DIR__.'/dictionary.php';
    $seconds=max(0,(float)$seconds);$dictionary=cms_core_dictionary();
    if (!in_array($locale,CMS_LOCALE_IDS,true)) $locale='ru';
    foreach([31536000=>'year',2592000=>'month',604800=>'week',86400=>'day',3600=>'hour',60=>'minute',1=>'second'] as $duration=>$unit) if ($seconds>=$duration||$duration===1) {
        $count=(int)round($seconds/$duration);
        $form=in_array($locale,['ru','be'],true)?numDec($count,[0,1,2]):(($count===1||($locale==='fr'&&$count===0))?0:2);
        return $count.' '.cms_dictionary_lookup($dictionary,'duration_'.$unit.'_'.$form,$locale);
    }
    return '';
}
function dirname7($path,$levels=1): string {return dirname($path,$levels);}
function Rdate($format,$time,string $locale='ru'): string {
    require_once __DIR__.'/dictionary.php';
    $dictionary=cms_core_dictionary();$map=[];
    if (!in_array($locale,CMS_LOCALE_IDS,true)) $locale='ru';
    for($month=1;$month<=12;++$month) {
        $date=new DateTimeImmutable(sprintf('2000-%02d-01',$month));
        $map[$date->format('F')]=cms_dictionary_lookup($dictionary,'month_'.$month,$locale);
        $map[$date->format('M')]??=cms_dictionary_lookup($dictionary,'month_short_'.$month,$locale);
    }
    return strtr(date($format,$time),$map);
}
