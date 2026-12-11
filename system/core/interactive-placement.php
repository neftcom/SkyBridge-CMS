<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/account-session.php';
require_once __DIR__.'/form-values.php';
require_once dirname(__DIR__).'/admin-session.php';

function cms_interactive_placement_grants(PDO $db,string $module,array $keys,array $public): array {
    $actor=cms_account_session_actor($db);
    $permissions=array_map(static fn(string $k): string=>'module.'.$module.'.'.$k,$keys);
    $grants=cms_access_features($db,$actor,$permissions);
    $owner=cms_module_owner_session($db);
    $allowed=[];
    foreach($keys as $i=>$key) {
        $allowed[$key]=$owner||($grants[$permissions[$i]]&&($actor!==null||in_array($key,$public,true)));
    }
    return ['actor'=>$actor,'owner'=>$owner,'allowed'=>$allowed];
}

// Shared mode hierarchy. Individual methods may add a narrower grant.
function cms_interactive_reading_grants(PDO $db,string $module,array $extra=[]): array {
    return cms_interactive_placement_grants($db,$module,['chart','interpret','explain',...$extra],['chart']);
}
function cms_interactive_reading_allowed(array $rights,string $mode): bool {
    $a=$rights['allowed']??null;
    if(!is_array($a)||($a['chart']??false)!==true) return false;
    return match($mode) {
        'chart'=>true,
        'rules'=>($a['interpret']??false)===true,
        'ai'=>($a['interpret']??false)===true&&($a['explain']??false)===true,
        default=>false
    };
}

function cms_interactive_placement_current(PDO $db,string $module,string $feature,array $p): bool {
    return cms_module_output_allowed(cms_section_output_modes($db,$p['page_uid']),$module,$feature)
        &&cms_content_page_scope_allowed($db,$p['page_uid'],cms_account_session_actor($db),cms_site_section_host_key())
        &&(bool)cms_query($db,'SELECT 1 FROM core_page_blocks WHERE id=? AND page_uid=? AND module_id=? AND revision=? AND enabled=1',
            [$p['id'],$p['page_uid'],$module,$p['revision']])->fetchColumn();
}

function cms_interactive_placement_rate(string $bucket,array $rights): bool {
    $principal=$rights['owner']?'owner':($rights['actor']!==null?'account-'.$rights['actor']:'guest-'.hash('sha256',(string)IP));
    return cms_rate_reserve($bucket,$principal,12,60);
}
