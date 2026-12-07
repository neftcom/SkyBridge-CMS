<?php
// SPDX-License-Identifier: MIT
// Shared price and entitlement-terms contract. A quote is not a payment
// receipt, an entitlement, a session or authorization to perform a charge.
require_once __DIR__.'/plain-text.php';
require_once __DIR__.'/security.php';
function cms_paid_id($value): string {
    if (!is_string($value)||!preg_match('/^[a-f0-9]{32}$/D',$value)) throw new InvalidArgumentException('Invalid paid-service identity.');
    return $value;
}
function cms_paid_currencies(): array {
    // Precision only; not a claim about a merchant or provider's availability.
    return ['RUB'=>2,'EUR'=>2,'USD'=>2,'GBP'=>2,'BYN'=>2,'KZT'=>2,'CNY'=>2,'INR'=>2,'JPY'=>0,'KWD'=>3];
}
function cms_paid_currency($currency): string {
    if (!is_string($currency)||!array_key_exists($currency,cms_paid_currencies())) throw new InvalidArgumentException('Unsupported currency.');
    return $currency;
}
function cms_paid_minor($decimal,$currency): int {
    $scale=cms_paid_currencies()[cms_paid_currency($currency)];
    if (!is_string($decimal)||strlen($decimal)>32||!preg_match('/^(0|[1-9][0-9]*)(?:\.([0-9]+))?$/D',$decimal,$m)||strlen($m[2]??'')>$scale)
        throw new InvalidArgumentException('Invalid exact amount.');
    $digits=ltrim($m[1].str_pad($m[2]??'',$scale,'0'),'0');
    if ($digits===''||strlen($digits)>strlen((string)PHP_INT_MAX)||
        (strlen($digits)===strlen((string)PHP_INT_MAX)&&strcmp($digits,(string)PHP_INT_MAX)>0)) throw new InvalidArgumentException('Amount outside integer range.');
    return (int)$digits;
}
function cms_paid_money(int $minor,string $currency): string {
    $scale=cms_paid_currencies()[cms_paid_currency($currency)];
    if ($minor<0) throw new InvalidArgumentException('Invalid amount.');
    if (!$scale) return (string)$minor;
    $s=str_pad((string)$minor,$scale+1,'0',STR_PAD_LEFT);
    return substr($s,0,-$scale).'.'.substr($s,-$scale);
}
function cms_paid_modes(): array {return ['once','timed','metered','unlimited'];}
function cms_paid_terms(array $value): array {
    $keys=['service_id','revision','title','currency','amount_minor','access_mode','duration_seconds','units'];
    if (count($value)!==count($keys)||array_diff(array_keys($value),$keys)) throw new InvalidArgumentException('Invalid tariff fields.');
    foreach(['revision','amount_minor','duration_seconds','units'] as $k)
        if (!is_int($value[$k])||$value[$k]<0) throw new InvalidArgumentException('Invalid tariff integer.');
    $mode=$value['access_mode'];$duration=$value['duration_seconds'];$units=$value['units'];
    if ($value['revision']<1||$value['amount_minor']<1||!match($mode) {
        'once'=>$duration===0&&$units===1,'timed'=>$duration>0&&$units===0,
        'metered'=>$units>0,'unlimited'=>$duration===0&&$units===0,default=>false
    }) throw new InvalidArgumentException('Invalid access terms.');
    return ['service_id'=>cms_paid_id($value['service_id']),'revision'=>$value['revision'],'title'=>cms_plain_text($value['title'],4096),
        'currency'=>cms_paid_currency($value['currency']),'amount_minor'=>$value['amount_minor'],'access_mode'=>$mode,
        'duration_seconds'=>$duration,'units'=>$units];
}
function cms_paid_origin($origin): string {
    if (!is_string($origin)||!str_starts_with($origin,'https://')||cms_security_origin($origin)!==$origin)
        throw new InvalidArgumentException('Invalid paid-service origin.');
    return $origin;
}
// Caller supplies a trusted, current server tariff, not browser price fields.
// This pure snapshot has no authority by itself; the live caller authorizes.
function cms_paid_quote_snapshot(array $terms,int $actor,string $origin): array {
    if ($actor<1) throw new InvalidArgumentException('Registered account required.');
    return ['schema'=>1,'account_id'=>$actor,'origin'=>cms_paid_origin($origin),'terms'=>cms_paid_terms($terms)];
}
function cms_paid_quote(PDO $db,array $terms,int $actor,string $origin,callable $authorize): array {
    if (!$db->inTransaction()) throw new LogicException('Paid-service snapshot required.');
    $quote=cms_paid_quote_snapshot($terms,$actor,$origin);
    if ($authorize($db,$actor,$quote['terms'],$origin)!==true) throw new DomainException('Paid service unavailable.');
    return $quote;
}
function cms_paid_quote_digest(array $quote): string {
    if (count($quote)!==4||array_diff(array_keys($quote),['schema','account_id','origin','terms'])||
        ($quote['schema']??null)!==1||!is_int($quote['account_id']??null)||!is_string($quote['origin']??null)||!is_array($quote['terms']??null))
        throw new InvalidArgumentException('Invalid quote.');
    $canonical=cms_paid_quote_snapshot($quote['terms'],$quote['account_id'],$quote['origin']);
    return hash('sha256',json_encode($canonical,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}
