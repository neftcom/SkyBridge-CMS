<?php
// SPDX-License-Identifier: MIT
if(!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/model.php';
return static function(PDO $db,object $user,object $config,string $section,int $page): array {
    if(!in_array($section,['catalog','orders'],true)) throw new DomainException('Unknown payment section.');
    $orders=$section==='orders';
    $read=$orders?'mod_payments__orders':'mod_payments__catalog';
    $slice=$read($db,cms_current_origin(),$page,20,$user->id,'mod_payments__grant');
    $links=[];
    $place=cms_account_module_placement($db,$user,$config,'payments','workspace','interact',['payment_view'=>$section]);
    if($place) $links[]=['title'=>cms_mt('payments',$section),'href'=>cms_ui_path(sps_site_page_path($place['page']->id)).'#block-'.$place['id']];
    $columns=[cms_t('title'),cms_mt('payments','amount')];
    if($orders) $columns[]=cms_t('status');
    $rows=[];
    foreach($slice['items'] as $r) {
        $line=[$r['title'],$r['price'].' '.$r['currency']];
        if($orders) $line[]=cms_mt('payments','state.'.$r['state']);
        $rows[]=$line;
    }
    return ['columns'=>$columns,'rows'=>$rows,'links'=>$links,'number'=>$slice['number'],'pages'=>$slice['pages'],'empty'=>cms_mt('payments','empty')];
};
