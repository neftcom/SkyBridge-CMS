<?php
// The neutral distribution has no deployment-owned illustrations. User
// images are chosen from the shared file library.
function sps_admin_preset_groups(): array {return [];}
function sps_admin_preset_json(): string {
    return json_encode((object)sps_admin_preset_groups(),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR);
}
