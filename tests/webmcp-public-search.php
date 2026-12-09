<?php
if(PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/system/public-routes.php';
$origin='https://example.test';$n=0;
function wm_check(bool $ok): void {global $n;if(!$ok)throw new RuntimeException('WebMCP check '.($n+1));++$n;}
wm_check(cms_webmcp_public_search_enabled('1',$origin,$origin,true));
foreach([false,'0','true','',1,null] as $setting) wm_check(!cms_webmcp_public_search_enabled($setting,$origin,$origin,true));
foreach(['http://example.test','https://child.example.test','https://example.test/path','https://example.test:443'] as $other)
    wm_check(!cms_webmcp_public_search_enabled('1',$other,$origin,true));
wm_check(!cms_webmcp_public_search_enabled('1',$origin,$origin,false));
$alias=cms_webmcp_public_search_asset();
wm_check($alias==='/pages/assets/webmcp-search.js'&&sps_public_asset_aliases()[$alias]==='system/core/webmcp/public-search.js');
wm_check(is_file(dirname(__DIR__).'/'.sps_public_asset_aliases()[$alias]));
echo "PASS: $n WebMCP public exposure checks.\n";
