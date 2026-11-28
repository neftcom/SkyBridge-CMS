<?php
require_once dirname(__DIR__,2).'/system/site-templates.php';
// In the base theme no corporate or administrator mailbox is an implicit
// recipient. Configure an explicit delivery address in the contact module.
function sps_contact_default_email(object $config): string {
    return ''; // Only the explicitly configured delivery recipient is used.
}
function sps_contact_public_url($service,$url) {
    if (!is_string($url) || $url==='') return '';
    $host=$service==='max'?'max.ru':'t.me';
    if (!filter_var($url,FILTER_VALIDATE_URL) || preg_match('~[\s\\\\<>"\x27]~',$url)) return '';
    $p=parse_url($url);
    if (($p['scheme'] ?? '')!=='https' || strtolower($p['host'] ?? '')!==$host || empty(trim($p['path'] ?? '','/'))
        || isset($p['user']) || isset($p['pass']) || isset($p['port'])) return '';
    return $url;
}

function sps_contact_public_settings(): array {
    $file=sps_module_data('contact-inbox').'/settings.dat';
    return sps_storage_json_read($file,['mail'=>['enabled'=>true],'telegram'=>['enabled'=>false],'max'=>['enabled'=>false]]);
}
function sps_contact_channels(array $settings): array {
    $labels=['mail'=>function_exists('cms_mt')?cms_mt('contact-inbox','email','Email'):'Email','telegram'=>'Telegram','max'=>'MAX'];
    return array_filter($labels,static function($key) use($settings) {
        if (empty($settings[$key]['enabled'])) return false;
        if ($key==='mail')
            return is_string($settings[$key]['to'] ?? null) && filter_var($settings[$key]['to'],FILTER_VALIDATE_EMAIL)!==false;
        return true;
    },ARRAY_FILTER_USE_KEY);
}
function sps_contact_choose(array $settings,$requested=null): string {
    $channels=sps_contact_channels($settings);
    if ($requested===null || $requested==='') return (string)(array_key_first($channels) ?? '');
    return is_string($requested) && isset($channels[$requested])?$requested:'';
}
function sps_contact_public_links() {
    $settings=sps_contact_public_settings();
    $links=[];
    foreach (['max'=>'MAX','telegram'=>'Telegram'] as $key=>$label) {
        $url=sps_contact_public_url($key,$settings[$key]['public_url'] ?? '');
        if ($url) $links[]='<a href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">Написать в '.$label.'</a>';
    }
    return $links ? '<p class="sps-contact-channels">'.implode(' ',$links).'</p>' : '';
}
