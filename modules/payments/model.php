<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__,2).'/system/core/paid-access.php';
require_once dirname(__DIR__,2).'/system/core/input-number.php';
require_once dirname(__DIR__,2).'/system/core/query-page.php';
function mod_payments__integer($value,int $min=0): int {
    if (!is_int($value)&&(!is_string($value)||!preg_match('/^(0|[1-9][0-9]*)$/D',$value))) throw new InvalidArgumentException('Invalid integer.');
    return cms_input_integer($value,$min);
}
function mod_payments__terms(array $row): array {
    return cms_paid_terms(['service_id'=>$row['service_id'],'revision'=>(int)$row['revision'],'title'=>$row['title'],
        'currency'=>$row['currency'],'amount_minor'=>(int)$row['amount_minor'],'access_mode'=>$row['access_mode'],
        'duration_seconds'=>(int)$row['duration_seconds'],'units'=>(int)$row['units']]);
}
function mod_payments__write(PDO $db): void {
    if (!$db->inTransaction()) throw new LogicException('Payment transaction required.');
    cms_store_reserve_inside($db);
}
function mod_payments__service(PDO $db,string $origin,string $id): ?array {
    return cms_query($db,'SELECT * FROM mod_payments__services WHERE origin=? AND service_id=?',[cms_paid_origin($origin),cms_paid_id($id)])->fetch()?:null;
}
// Only the owner controller can call tariff writers. All edits withdraw the
// previous offer until the new revision is explicitly made available.
function mod_payments__save_tariff(PDO $db,string $origin,array $post,int $now): string {
    mod_payments__write($db);$origin=cms_paid_origin($origin);$id=$post['service_id']??'';
    $expected=mod_payments__integer($post['revision']??null);
    if ($expected>=PHP_INT_MAX-1||$now<0||($id==='')!==($expected===0)) throw new InvalidArgumentException('Invalid tariff revision.');
    $id=$expected?cms_paid_id($id):bin2hex(random_bytes(16));
    $currency=cms_paid_currency($post['currency']??null);
    $t=cms_paid_terms(['service_id'=>$id,'revision'=>$expected+1,'title'=>$post['title']??null,'currency'=>$currency,
        'amount_minor'=>cms_paid_minor($post['amount']??null,$currency),'access_mode'=>$post['access_mode']??null,
        'duration_seconds'=>mod_payments__integer($post['duration_seconds']??null),'units'=>mod_payments__integer($post['units']??null)]);
    $args=[$t['revision'],$t['title'],$currency,$t['amount_minor'],$t['access_mode'],$t['duration_seconds'],$t['units'],$now];
    if (!$expected) cms_query($db,"INSERT INTO mod_payments__services(service_id,origin,revision,title,currency,amount_minor,access_mode,duration_seconds,units,updated_at,state) VALUES(?,?,?,?,?,?,?,?,?,?,'draft')",[$id,$origin,...$args]);
    elseif (cms_query($db,"UPDATE mod_payments__services SET revision=?,title=?,currency=?,amount_minor=?,access_mode=?,duration_seconds=?,units=?,updated_at=?,state='draft' WHERE service_id=? AND origin=? AND revision=?",[...$args,$id,$origin,$expected])->rowCount()!==1)
        throw new DomainException('Tariff changed.');
    return $id;
}
function mod_payments__tariff_state(PDO $db,string $origin,string $id,int $expected,string $state,int $now): void {
    mod_payments__write($db);$origin=cms_paid_origin($origin);cms_paid_id($id);
    if (!in_array($state,['available','withdrawn'],true)||$expected<1||$expected>=PHP_INT_MAX-1||$now<0) throw new InvalidArgumentException('Invalid tariff transition.');
    $row=mod_payments__service($db,$origin,$id);
    if (!$row||(int)$row['revision']!==$expected||($state==='available'?$row['state']==='available':$row['state']!=='available')) throw new DomainException('Tariff changed.');
    mod_payments__terms($row);
    if (cms_query($db,'UPDATE mod_payments__services SET state=?,revision=revision+1,updated_at=? WHERE service_id=? AND origin=? AND revision=?',[$state,$now,$id,$origin,$expected])->rowCount()!==1) throw new DomainException('Tariff changed.');
}
function mod_payments__grant(PDO $db,int $actor,string $origin): bool {
    return cms_current_origin()===$origin&&cms_access_allowed($db,$actor,'module.payments.interact');
}
function mod_payments__authorize(PDO $db,int $actor,string $origin,callable $authorize): void {
    if (!$db->inTransaction()) throw new LogicException('Payment snapshot required.');
    if ($actor<1||$authorize($db,$actor,cms_paid_origin($origin))!==true) throw new DomainException('Payment access denied.');
}
function mod_payments__catalog(PDO $db,string $origin,int $page,int $size,?int $actor=null,?callable $authorize=null): array {
    $origin=cms_paid_origin($origin);
    if ($actor!==null) mod_payments__authorize($db,$actor,$origin,$authorize??throw new LogicException('Missing authorization.'));
    $from=' FROM mod_payments__services WHERE origin=?'.($actor===null?'':" AND state='available'");
    $out=cms_query_page($db,'SELECT count(*)'.$from,'SELECT *'.$from.' ORDER BY title,service_id LIMIT ? OFFSET ?',[$origin],$page,$size);
    foreach($out['items'] as &$row) {
        $terms=mod_payments__terms($row);$row['price']=cms_paid_money($terms['amount_minor'],$terms['currency']);
        if ($actor!==null) $row['quote_sha256']=cms_paid_quote_digest(cms_paid_quote_snapshot($terms,$actor,$origin));
    }unset($row);
    return $out;
}
function mod_payments__orders(PDO $db,string $origin,int $page,int $size,?int $actor=null,?callable $authorize=null): array {
    $origin=cms_paid_origin($origin);$args=[$origin];$from=' FROM mod_payments__orders WHERE origin=?';
    if ($actor!==null) {mod_payments__authorize($db,$actor,$origin,$authorize??throw new LogicException('Missing authorization.'));$from.=' AND account_id=?';$args[]=$actor;}
    $out=cms_query_page($db,'SELECT count(*)'.$from,'SELECT order_id,account_id,service_id,revision,title,currency,amount_minor,access_mode,duration_seconds,units,state,created_at,cancelled_at'.$from.' ORDER BY created_at DESC,order_id LIMIT ? OFFSET ?',$args,$page,$size);
    foreach($out['items'] as &$row) {$t=mod_payments__terms($row);$row['price']=cms_paid_money($t['amount_minor'],$t['currency']);}unset($row);return $out;
}
// Account and origin come from the server. Browser supplies only the chosen
// tariff, its reviewed digest/revision, consent and an idempotency key.
function mod_payments__create_order(PDO $db,string $origin,int $actor,array $post,callable $authorize,int $now): string {
    mod_payments__write($db);mod_payments__authorize($db,$actor,$origin,$authorize);
    if (($post['confirm']??null)!=='1'||$now<0) throw new InvalidArgumentException('Confirm reviewed order.');
    $id=cms_paid_id($post['service_id']??null);$rev=mod_payments__integer($post['revision']??null,1);$key=cms_paid_id($post['request_key']??null);$digest=$post['quote_sha256']??null;
    if (!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest)) throw new InvalidArgumentException('Invalid reviewed quote.');
    $old=cms_query($db,'SELECT order_id,service_id,revision,quote_sha256 FROM mod_payments__orders WHERE account_id=? AND origin=? AND request_key=?',[$actor,$origin,$key])->fetch();
    if ($old) {
        if ($old['service_id']!==$id||(int)$old['revision']!==$rev||!hash_equals($old['quote_sha256'],$digest)) throw new DomainException('Order identity already used.');
        return $old['order_id'];
    }
    $row=mod_payments__service($db,$origin,$id);
    if (!$row||$row['state']!=='available'||(int)$row['revision']!==$rev) throw new DomainException('Review current tariff.');
    $quote=cms_paid_quote($db,mod_payments__terms($row),$actor,$origin,static fn(PDO $db,int $actor,array $t,string $o)=>$authorize($db,$actor,$o));
    if (!hash_equals(cms_paid_quote_digest($quote),$digest)) throw new DomainException('Review current tariff.');
    $t=$quote['terms'];$order=bin2hex(random_bytes(16));
    cms_query($db,'INSERT INTO mod_payments__orders(order_id,account_id,origin,service_id,revision,title,currency,amount_minor,access_mode,duration_seconds,units,request_key,quote_sha256,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$order,$actor,$origin,$t['service_id'],$t['revision'],$t['title'],$t['currency'],$t['amount_minor'],$t['access_mode'],$t['duration_seconds'],$t['units'],$key,$digest,$now]);
    return $order;
}
function mod_payments__cancel_order(PDO $db,string $origin,int $actor,string $id,callable $authorize,int $now): void {
    mod_payments__write($db);mod_payments__authorize($db,$actor,$origin,$authorize);cms_paid_id($id);
    $row=cms_query($db,'SELECT state,created_at FROM mod_payments__orders WHERE order_id=? AND origin=? AND account_id=?',[$id,$origin,$actor])->fetch();
    if (!$row||$now<(int)$row['created_at']) throw new DomainException('Order unavailable.');
    if ($row['state']==='cancelled') return;
    if (cms_query($db,"UPDATE mod_payments__orders SET state='cancelled',cancelled_at=? WHERE order_id=? AND origin=? AND account_id=? AND state='unpaid'",[$now,$id,$origin,$actor])->rowCount()!==1) throw new DomainException('Order changed.');
}
