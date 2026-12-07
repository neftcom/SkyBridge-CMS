<?php
// Internal policy persistence for two independent discovery surfaces. Neither
// policy grants visibility, modifies module definitions, nor selects a URL.
function cms_discovery_selectors($values,array $allowed,bool $strict=true): array {
    if (!is_array($values)||!array_is_list($values)) throw new InvalidArgumentException('Invalid discovery selectors.');
    $valid=[];
    foreach($values as $v) {
        if (!is_string($v)) throw new InvalidArgumentException('Invalid discovery selector.');
        if (!in_array($v,$allowed,true)) {
            if ($strict) throw new InvalidArgumentException('Unknown discovery selector.');
            continue;
        }
        $valid[$v]=$v;
    }
    $out=array_values($valid);sort($out,SORT_STRING);return $out;
}
function cms_discovery_policy_path(string $kind): string {
    return sps_data_path(match($kind) {'search'=>'config/search.json','public_addresses'=>'config/sitemap.json',default=>throw new InvalidArgumentException('Unknown discovery policy.')});
}
function cms_discovery_policy_normalize(string $kind,array $input,array $catalog,bool $strict=true): array {
    return match($kind) {
        'search'=>cms_search_policy_normalize($input,cms_search_policy_catalog($catalog),$strict),
        'public_addresses'=>cms_public_address_policy_normalize($input,$catalog,$strict),
        default=>throw new InvalidArgumentException('Unknown discovery policy.')
    };
}
function cms_discovery_policy_token(string $kind,array $catalog,array $policy): string {
    // Preserve the current form-token contracts for both surfaces.
    $parts=match($kind) {'search'=>[$catalog,$policy],'public_addresses'=>[$policy,$catalog],default=>throw new InvalidArgumentException('Unknown discovery policy.')};
    return hash('sha256',json_encode($parts,JSON_THROW_ON_ERROR));
}
function cms_discovery_policy_read(string $kind,array $catalog,?PDO $db=null): array {
    $raw=sps_storage_json_read(cms_discovery_policy_path($kind),[],$db);
    return cms_discovery_policy_normalize($kind,$raw,$catalog,false);
}
function cms_discovery_policy_write_inside(PDO $db,string $kind,array $catalog,array $input,$revision): void {
    if (!$db->inTransaction()) throw new LogicException('Discovery policy transaction required.');
    $next=cms_discovery_policy_normalize($kind,$input,$catalog);
    $path=cms_discovery_policy_path($kind);$address=cms_store_address($path);
    if (!$address||$address['space']!=='core') throw new LogicException('Invalid discovery policy address.');
    // Reserve the writer before checking the live token. Use this same
    // connection, not a separately timed global or filesystem lock read.
    require_once dirname(__DIR__).'/database/adapter.php';
    cms_database_reserve_writer($db);
    $current=cms_discovery_policy_read($kind,$catalog,$db);
    if (!is_string($revision)||!hash_equals(cms_discovery_policy_token($kind,$catalog,$current),$revision))
        throw new DomainException('Discovery settings changed.');
    if ($current!==$next) cms_store_write_inside($db,$address,json_encode($next,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function cms_discovery_policy_save(string $kind,array $catalog,array $input,$revision): void {
    // Reject malformed input before opening or initializing storage.
    cms_discovery_policy_normalize($kind,$input,$catalog);
    $db=cms_db();
    cms_transaction($db,static fn(PDO $db)=>cms_discovery_policy_write_inside($db,$kind,$catalog,$input,$revision));
}
