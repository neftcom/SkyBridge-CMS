<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require_once DR.'/templates/admin/chrome.php';
require_once DR.'/templates/base-minimal/common/chrome.php';
require_once DR.'/system/core/page-tabs.php';
require_once DR.'/system/core/media-references.php';
require_once DR.'/system/core/content-access.php';
require_once DR.'/system/core/content.php';
require_once DR.'/system/content-index.php';
require_once DR.'/system/core/blocks.php';
require_once DR.'/system/core/public-addresses.php';
require_once DR.'/system/core/output-format.php';
require_once DR.'/system/public-media.php';
require_once DR.'/system/record-fields.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
// Do not treat an unused-by-core function as dead when an external module or
// template may need it. Keep explicit regression coverage of these entrypoints.
foreach(['cms_media_ref_replace','cms_content_browse_selection','cms_content_access_user','cms_content_browse_groups','cms_content_public_entries','cms_block_slug','cms_content_reply_counts','sps_content_index_bytes','sps_site_file_url','cms_public_address_rows','cms_xml_escape','cms_iterable_pages','sps_fields','sps_fields_decode'] as $name)
    ck(is_callable($name),'retained API '.$name);
foreach(['<script>alert(1)</script>',"'\"<&>","broken \xff UTF-8",'Русский & Français',42,0,false,true,null,'&amp;'] as $v) {
    $expected=htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    ck(cms_h($v)===$expected,'canonical escaping');
    foreach(['sps_panel_h','base_minimal_h','sps_site_h'] as $alias) ck($alias($v)===$expected,'alias preserves escaping '.$alias);
}
$removed=['cms_admin_media_url','sps_site_theme_minimal','sps_media_path','sps_media_name','sps_article_teaser','sps_article_public_view','sps_contact_public_links','sps_digest_fetch','sps_digest_import','cms_content_access_policy_token','picker_h','cms_material_browse_query','cms_content_input_mask','author_fields_present','author_fields','legacyBlocks','sps_page_legacy_blocks','sps_page_block_catalog','sps_page_tab_appearances','sps_page_tab_address_fixed','sps_page_block_fields','sps_site_public_tabs','sps_site_tabs','sps_admin_legacy_module_action'];
$pattern='~\b(?:'.implode('|',$removed).')\b|(?:^|/)admin-media-url\.php~m';
foreach(['system','modules','templates','vid'] as $folder) {
    $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR.'/'.$folder,FilesystemIterator::SKIP_DOTS));
    foreach($files as $file) {
        if (!$file->isFile()||!in_array($file->getExtension(),['php','dat','js','json','html','css'],true)) continue;
        $raw=file_get_contents($file->getPathname());
        if (preg_match($pattern,$raw,$m)) throw new LogicException('Retired internal API referenced: '.$file->getPathname().' '.$m[0]);
    }
}
ck(!file_exists(DR.'/system/core/admin-media-url.php'),'orphan removed');
ck(!file_exists(DR.'/templates/admin/assets/core/site-editor/page-blocks.js'),'empty placement picker removed');
ck(sps_content_index_bytes(['abc^Title','def^Second'])==="abc^Title\ndef^Second\n",'external record serializer still works');
ck(sps_fields_decode('$title="<text>";', ['title'])===['title'=>'<text>'],'literal history parser preserved');
echo "PASS: $n retained API, canonical escaping and retired internal source checks.\n";
