<?php
// This is an opt-in fixed destination, separate from the model. Never reuse
// the AI credential or a user-supplied URL for advisory lookups.
function cms_diag_nvd_request(string $url): array {
    if (!function_exists('curl_init')) throw new RuntimeException('NVD transport unavailable.');
    $ch=curl_init($url);$body='';
    curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>['Accept: application/json'],CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>12,
        CURLOPT_WRITEFUNCTION=>static function($ch,$part) use (&$body) {
            if (strlen($body)+strlen($part)>4194304) return 0;
            $body.=$part;return strlen($part);
        }]);
    if (defined('CURLOPT_PROTOCOLS_STR')) curl_setopt($ch,CURLOPT_PROTOCOLS_STR,'https');
    else curl_setopt($ch,CURLOPT_PROTOCOLS,CURLPROTO_HTTPS);
    if (curl_exec($ch)!==true||curl_getinfo($ch,CURLINFO_RESPONSE_CODE)!==200)
        throw new RuntimeException('NVD query unavailable.');
    $v=json_decode($body,true,128,JSON_THROW_ON_ERROR);
    if (!is_array($v)) throw new RuntimeException('Invalid NVD response.');
    return $v;
}
function cms_diag_nvd_check(array $facts,?callable $request=null): array {
    $request??='cms_diag_nvd_request';
    $results=[];$now=time();$complete=true;$matches=false;
    foreach(['php','sqlite'] as $component) {
        $version=cms_diag_version($facts[$component.'_version']['value']??null);
        $result=['state'=>'unavailable','version'=>$version,'total'=>null,'ids'=>[]];
        if ($version!==null) {
            // Cache positive and negative results per exact component version.
            // Failed attempts are retried after one hour, not on every page view.
            $path=cms_diag_path('nvd-'.$component.'.json');
            try {
                $saved=sps_storage_json_read($path);
                $old=cms_diag_nvd_public([$component=>$saved['result']??null])[$component]??null;
                $age=is_int($saved['checked_at']??null)?$now-$saved['checked_at']:-1;
                if ($old!==null&&$old['version']===$version&&$age>=0&&$age<($old['state']==='unavailable'?3600:86400))
                    $result=$old;
                else {
                    try {$result=cms_diag_nvd_parse($request(cms_diag_nvd_url($component,$version)),$version);}
                    catch(Throwable $e) {}
                    sps_storage_json_write($path,['checked_at'=>$now,'result'=>$result]);
                }
            } catch(Throwable $e) {$result=['state'=>'unavailable','version'=>$version,'total'=>null,'ids'=>[]];}
        }
        $results[$component]=$result;
        $complete=$complete&&$result['state']==='complete';
        $matches=$matches||($result['total']??0)>0;
    }
    return cms_diag_fact($matches?'warning':($complete?'ok':'unavailable'),$results);
}
