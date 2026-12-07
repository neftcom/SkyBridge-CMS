<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/model.php';
require_once dirname(__DIR__,2).'/system/core/block-actor.php';
require_once dirname(__DIR__,2).'/system/core/block-actions.php';
function mod_payments__config($config): array {
    if (!is_array($config)) throw new InvalidArgumentException('Invalid payments placement.');
    $view=$config['payment_view']??'catalog';
    if (!in_array($view,['catalog','orders'],true)) throw new InvalidArgumentException('Invalid payment view.');
    return ['title'=>cms_plain_text($config['title']??'',4096,true),'payment_view'=>$view,'size'=>cms_block_bounded_int($config['size']??null,1,50,20)];
}
function mod_payments__grant(PDO $db,int $actor,string $origin): bool {
    return cms_current_origin()===$origin&&cms_access_allowed($db,$actor,'module.payments.interact');
}
function mod_payments__models(PDO $db,array $blocks,object $page,?int $actor): array {
    if (!$db->inTransaction()) throw new LogicException('Payment snapshot required.');
    $out=[];
    foreach($blocks as $block) {
        try {
            $config=mod_payments__config($block['config']);$id=(int)$block['id'];$view=$config['payment_view'];
            $form=cms_block_form($block,$actor);
            $m=['title'=>$config['title']!==''?$config['title']:cms_mt('payments',$view),'form'=>$form,'view'=>$view,
                'items'=>[],'page_links'=>[],'previous'=>null,'next'=>null,'number'=>1,'pages'=>1];
            if ($actor!==null&&$form['allowed']&&mod_payments__grant($db,$actor,cms_current_origin())) {
                header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
                if (cms_module_installed($db,'payments')) {
                    $read=$view==='catalog'?'mod_payments__catalog':'mod_payments__orders';
                    $slice=$read($db,cms_current_origin(),cms_block_number($id),$config['size'],$actor,'mod_payments__grant');
                    $m['items']=$slice['items'];$m['number']=$slice['number'];$m['pages']=$slice['pages'];
                    if ($view==='catalog') {foreach($m['items'] as &$row) $row['request_key']=bin2hex(random_bytes(16));unset($row);}
                    $link=static fn(int $n)=>cms_block_url(sps_site_page_path($page->id),$id,$n);
                    $m['page_links']=cms_block_page_links($m['number'],$m['pages'],$link);
                    $m['previous']=$m['number']>1?$link($m['number']-1):null;
                    $m['next']=$m['number']<$m['pages']?$link($m['number']+1):null;
                }
            } else $m['form']['allowed']=false;
            $out[]=['model'=>$m,'failed'=>0];
        } catch(Throwable $e) {error_log('CMS: payment placement unavailable: '.get_class($e));$out[]=['model'=>null,'failed'=>1];}
    }
    return $out;
}
function mod_payments__action(array $block,object $user,string $action,array $post): array {
    $expected=match($action){'payments_create'=>'catalog','payments_cancel'=>'orders',default=>throw new InvalidArgumentException('Unknown payment action.')};
    $db=cms_db();
    if (($block['module_id']??null)!=='payments'||!cms_block_actor_current($db,$block,$user)||
        !mod_payments__grant($db,(int)$user->id,cms_current_origin())) throw new DomainException('Payment access denied.');
    if (mod_payments__config($block['config'])['payment_view']!==$expected||($post['confirm']??null)!=='1')
        throw new DomainException('Review required.');
    if (!cms_rate_reserve('payments-order-action',(string)$user->id,30,60)) return ['result'=>'limit'];
    require_once dirname(__DIR__,2).'/system/content-backup.php';
    $gate=sps_backup_lock(false);
    try {
        $db=cms_module_db('payments');
        cms_transaction($db,static function(PDO $db)use($block,$user,$action,$post): void {
            cms_store_reserve_inside($db);
            if (!cms_block_actor_current($db,$block,$user)) throw new DomainException('Payment access denied.');
            $actor=(int)$user->id;$origin=cms_current_origin();
            if ($action==='payments_create') mod_payments__create_order($db,$origin,$actor,$post,'mod_payments__grant',time());
            else mod_payments__cancel_order($db,$origin,$actor,cms_paid_id($post['order_id']??null),'mod_payments__grant',time());
        });
    } finally {fclose($gate);}
    return ['result'=>'saved'];
}
return [
    'options'=>static fn()=>[],
    'fields'=>static fn(array $o)=>[
        ['key'=>'payment_view','label'=>cms_mt('payments','payment_view'),'type'=>'select','default'=>'catalog','options'=>['catalog'=>cms_mt('payments','catalog'),'orders'=>cms_mt('payments','orders')],'required'=>true],
        ['key'=>'size','label'=>cms_t('j0478'),'type'=>'number','min'=>1,'max'=>50,'default'=>20,'required'=>true]
    ],
    'validate'=>'mod_payments__config','read_models'=>'mod_payments__models','action'=>'mod_payments__action',
    'model'=>static function(array $block,object $page,array $data): ?array {
        if ($data['placement']['failed']) throw new RuntimeException('Payments unavailable.');
        return $data['placement']['model'];
    }
];
