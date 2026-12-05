<?php
// One owned receiver adapter. The queue, configuration, receipts and
// operator reconciliation continue to use the existing delivery engine.
require_once __DIR__.'/delivery.php';
return [
    'channels'=>static function(): array {
        $settings=sps_contact_public_settings();$out=[];
        foreach(sps_contact_channels($settings) as $channel=>$label)
            $out[$channel]=['label'=>$label,'url'=>$channel==='mail'?'':cms_messaging_public_url($channel,$settings[$channel]['public_url']??'')];
        return $out;
    },
    'enqueue'=>static function(PDO $db,string $id,string $body,string $reply,string $channel): void {
        $settings=sps_contact_settings();
        if (sps_contact_choose($settings,$channel)!==$channel) throw new DomainException('Intake channel changed.');
        cms_contact_enqueue_inside($db,$id,sps_contact_record($body,$reply,[$channel=>$settings[$channel]],''));
    },
    'dispatch'=>static fn(string $id): bool=>sps_contact_process($id,''),
    'private_target'=>static function(string $service): ?string {
        $settings=sps_contact_public_settings();
        if (isset($settings[$service])&&(!is_array($settings[$service])||!is_bool($settings[$service]['enabled']??null)))
            throw new RuntimeException('Invalid intake configuration.');
        if (($settings[$service]['enabled']??false)!==true) return null;
        $target=$settings[$service]['to']??null;
        if (!is_string($target)||$target==='') throw new RuntimeException('Invalid intake target.');
        return $target;
    }
];
