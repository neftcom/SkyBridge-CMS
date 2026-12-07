<?php
// The current public catalogue belongs to the core. The only other proof
// accepted for IndexNow is a retained checkpoint or an automatic notification
// created by a previous public catalogue scan. A manual URL is not evidence.
function mod_sitemap__notification_target(PDO $db,string $origin,string $target): void {
    mod_sitemap__target($origin,$target);
    $scope=mod_sitemap__scope('indexnow',$origin);
    $known=cms_query($db,"SELECT 1 FROM mod_sitemap__indexnow_catalog WHERE scope=? AND url=?
        UNION ALL SELECT 1 FROM mod_sitemap__attempts WHERE scope=? AND action='notify'
        AND source='automatic' AND target_url=? LIMIT 1",[$scope,$target,$scope,$target])->fetchColumn();
    if ($known===false) mod_sitemap__public_target($db,$origin,$target);
}

// For a submit, unavailable is a failed read-only provider prerequisite
// (OAuth token or account lookup). An unconfirmed write is always unknown.
// Forget only safely rejected/unsent fingerprints; never replay an unknown.
function mod_sitemap__backoff_result(string $action,string $state): bool {
    return in_array($state,['quota','authorization','rejected'],true)||($action==='submit'&&$state==='unavailable');
}
