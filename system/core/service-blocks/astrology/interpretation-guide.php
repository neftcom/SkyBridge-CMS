<?php
// SPDX-License-Identifier: MIT

function cms_astrology_interpretation_guide(array $input): array {
    $locale=$input['locale'];
    if(!in_array($locale,['ru','en','be','de','fr','it','sa'],true)) throw new InvalidArgumentException('Unknown handbook language.');
    static $editions=[];
    if(!isset($editions[$locale])) {
        $raw=file_get_contents(__DIR__.'/guide-'.$locale.'.json');
        $editions[$locale]=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    }
    $entry=$input['entry'];
    [$title,$text]=$editions[$locale][$entry]??throw new InvalidArgumentException('Unknown handbook entry.');
    return ['edition'=>'SkyBridge 1','id'=>$entry,'title'=>$title,'text'=>$text];
}
