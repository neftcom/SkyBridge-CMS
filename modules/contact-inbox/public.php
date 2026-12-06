<?php
require_once dirname(__DIR__,2).'/system/site-templates.php';
require_once dirname(__DIR__,2).'/system/messaging/service.php';
require_once __DIR__.'/recipient-policy.php';
// In the base theme no corporate or administrator mailbox is an implicit
// recipient. Configure an explicit delivery address in the contact module.
function sps_contact_default_email(object $config): string {
    return ''; // Only the explicitly configured delivery recipient is used.
}
function sps_contact_public_settings(): array {
    $file=sps_module_data('contact-inbox').'/settings.dat';
    return array_replace_recursive(sps_contact_settings_defaults(),sps_storage_json_read($file,sps_contact_settings_defaults()));
}
function sps_contact_channels(array $settings): array {
    $labels=['mail'=>function_exists('cms_mt')?cms_mt('contact-inbox','j0447','Email'):'Email','telegram'=>'Telegram','max'=>'MAX'];
    return array_filter($labels,static function($key) use($settings) {
        return sps_contact_recipient($settings,$key)!==null;
    },ARRAY_FILTER_USE_KEY);
}
function sps_contact_choose(array $settings,$requested=null): string {
    $channels=sps_contact_channels($settings);
    if ($requested===null || $requested==='') return (string)(array_key_first($channels) ?? '');
    return is_string($requested) && isset($channels[$requested])?$requested:'';
}
