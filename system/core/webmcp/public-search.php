<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__).'/security.php';
// Opt-in pilot. The anonymous API only supports the canonical HTTPS origin.
function cms_webmcp_public_search_enabled($setting,string $origin,string $primary,bool $primaryHost): bool {
    return $setting==='1'&&$primaryHost&&str_starts_with($origin,'https://')&&
        cms_security_origin($origin)===$origin&&$origin===$primary;
}
function cms_webmcp_public_search_asset(): string {return '/pages/assets/webmcp-search.js';}

// Reviewed browser tool catalogue. The address tool has a separate opt-in;
// the existing public-search setting is the master gate for both tools.
// No module registration, browser input or account grants can add a route.
function cms_webmcp_public_tools($setting,$addresses,string $origin,string $primary,bool $primaryHost): array {
    if (!cms_webmcp_public_search_enabled($setting,$origin,$primary,$primaryHost)) return [];
    $tools=['search'=>['name'=>'cms_public_search','route'=>'search','operation'=>'search.query','version'=>1,
        'title'=>'search','description'=>'webmcp_search_description']];
    if ($addresses==='1') $tools['addresses']=['name'=>'cms_public_addresses','route'=>'addresses','operation'=>'public_addresses.page',
        'version'=>1,'title'=>'webmcp_addresses_title','description'=>'webmcp_addresses_description'];
    return $tools;
}
