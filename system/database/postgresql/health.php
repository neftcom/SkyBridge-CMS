<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/runtime-candidate.php';

// Cumulative counters, not a physical integrity test or per-query timing.
// A reset or a different observation interval must not be interpreted as a
// performance improvement. No relation, role, database or SQL text is exposed.
function cms_pg_health_counters(array $row): array {
    $out=[];
    foreach(['connections','commits','rollbacks','deadlocks','blocks_read','blocks_hit','temp_bytes','stats_reset_us'] as $key) {
        $v=$row[$key]??null;
        if(is_string($v)&&preg_match('/^(?:0|[1-9][0-9]*)$/D',$v)&&(string)(int)$v===$v) $v=(int)$v;
        $out[$key]=is_int($v)&&$v>=0?$v:null;
    }
    return $out;
}
function cms_pg_health_delta(array $before,array $after): ?array {
    $a=cms_pg_health_counters($before);$b=cms_pg_health_counters($after);
    if($a['stats_reset_us']===null||$b['stats_reset_us']!==$a['stats_reset_us']) return null;
    $out=[];
    foreach(['commits','rollbacks','deadlocks','blocks_read','blocks_hit','temp_bytes'] as $key) {
        if($a[$key]===null||$b[$key]===null||$b[$key]<$a[$key]) return null;
        $out[$key]=$b[$key]-$a[$key];
    }
    return $out;
}
// Only the existing restricted-role, signed, disposable runtime admission
// can obtain this report. It is not a new site bootstrap or installation mode.
function cms_pg_candidate_health(PDO $db,CmsPostgresqlSchemaPlan $plan,CmsPostgresqlSignedReceipt $receipt,
    CmsPostgresqlRoles $roles,array $context): array {
    return CmsPostgresqlRuntimeCandidate::run($db,$plan,$receipt,$roles,$context,static function(PDO $db): array {
        $scope=CmsPostgresqlRuntimeCandidate::current($db);
        $row=$db->query("SELECT numbackends AS connections,xact_commit AS commits,xact_rollback AS rollbacks,
            deadlocks,blks_read AS blocks_read,blks_hit AS blocks_hit,temp_bytes,
            CAST(floor(extract(epoch from stats_reset)*1000000) AS bigint) AS stats_reset_us
            FROM pg_catalog.pg_stat_database WHERE datname=current_database()")->fetch();
        $stats=cms_pg_health_counters(is_array($row)?$row:[]);
        return ['schema'=>'cms.postgresql.health','version'=>1,'checked_at'=>time(),'mode'=>'fixture',
            'schema_verified'=>true,'logical_schema'=>$scope['schema'],'installed_modules'=>count($scope['state']['modules']),
            'physical_integrity'=>null,'stats_scope'=>'current-database-cumulative','stats'=>$stats,'site_qualified'=>false];
    },true);
}
