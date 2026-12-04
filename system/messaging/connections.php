<?php
require_once __DIR__.'/publication.php';
// Owner-only caller supplies the action after HTTPS/CSRF. Verification runs
// before replacing the secret, under the existing credential lock.
function cms_messaging_connection_save(string $service,$input): void {
    cms_messaging_provider($service);
    sps_bot_save_token($service,$input,static function(string $token) use($service) {
        cms_messaging_verify_token($service,$token);
        if (cms_messaging_publication_enabled($service)) {
            $channel=cms_messaging_settings($service)['channel'];
            if ($channel!=='') cms_messaging_channel($service,$channel,$token);
        }
        if (class_exists('Module')&&Module::enabled('contact-inbox')&&($target=cms_messaging_contact_target($service))!==null)
            cms_messaging_verify_contact_token($service,$target,$token);
    });
}
function cms_messaging_connection_remove(string $service): void {
    cms_messaging_provider($service);
    sps_bot_remove_token($service,static function() use($service) {
        if (cms_messaging_publication_enabled($service)&&cms_messaging_settings($service)['channel']!=='')
            throw new DomainException(cms_t('messaging_disconnect_first'));
        if (class_exists('Module')&&Module::enabled('contact-inbox')&&cms_messaging_contact_target($service)!==null)
            throw new DomainException(cms_t('messaging_delivery_first'));
    });
}
function cms_messaging_connection_model(string $service): array {
    $provider=cms_messaging_provider($service);
    return ['label'=>$provider['label'],'configured'=>sps_bot_token($service)!=='',
        'publication_active'=>cms_messaging_publication_enabled($service)];
}
