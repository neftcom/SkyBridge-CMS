<?php
// Shared value syntax. Catalogue offers are not trust or installation grants.
function cms_package_id($id): bool {
    return is_string($id)&&preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D',$id)===1;
}
function cms_package_version($value): bool {
    return is_string($value)&&preg_match('/^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)(?:-[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?$/D',$value)===1;
}
function cms_package_text($value): bool {
    return is_string($value)&&trim($value)!==''&&preg_match('//u',$value)===1&&!preg_match('/[\x00-\x1f\x7f]/',$value);
}
function cms_package_digest($value): bool {
    return is_string($value)&&preg_match('/^[a-f0-9]{64}$/D',$value)===1;
}
