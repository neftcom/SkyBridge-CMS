<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__).'/security.php';
// Opt-in pilot. The anonymous API only supports the canonical HTTPS origin.
function cms_webmcp_public_search_enabled($setting,string $origin,string $primary,bool $primaryHost): bool {
    return $setting==='1'&&$primaryHost&&str_starts_with($origin,'https://')&&
        cms_security_origin($origin)===$origin&&$origin===$primary;
}
function cms_webmcp_public_search_asset(): string {return '/pages/assets/webmcp-search.js';}
