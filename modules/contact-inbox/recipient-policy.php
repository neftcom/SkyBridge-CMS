<?php
// The destination is explicit and private. Never derive it from a site
// mailbox, visitor data, public contact link or a newly configured target.
function sps_contact_recipient_valid(string $channel,$value): bool {
    if (!is_string($value)||$value===''||trim($value)!==$value) return false;
    return match($channel) {
        'mail'=>filter_var($value,FILTER_VALIDATE_EMAIL)!==false,
        'telegram'=>preg_match('/^-?[1-9]\d{0,18}$/D',$value)===1,
        'max'=>preg_match('/^(?:user:[1-9]\d{0,18}|-?[1-9]\d{0,18})$/D',$value)===1,
        default=>false
    };
}
function sps_contact_settings_defaults(): array {
    return array_fill_keys(['mail','telegram','max'],['enabled'=>false,'to'=>'']);
}
function sps_contact_recipient(array $settings,string $channel): ?string {
    $cfg=$settings[$channel]??null;
    if (!is_array($cfg)||($cfg['enabled']??null)!==true||!sps_contact_recipient_valid($channel,$cfg['to']??null)) return null;
    return $cfg['to'];
}
function sps_contact_recipient_allowed(array $settings,string $channel,string $pinned): bool {
    return sps_contact_recipient($settings,$channel)===$pinned;
}
// SQLite configuration revisions are integer CAS tokens, not hashes of
// visible fields. Reject loose numeric coercion and overflowing input.
function sps_contact_settings_revision_input($value): int {
    if (!is_string($value)||!preg_match('/^(?:0|[1-9][0-9]*)$/D',$value)||((string)(int)$value)!==$value)
        throw new InvalidArgumentException('Invalid contact settings revision.');
    return (int)$value;
}
