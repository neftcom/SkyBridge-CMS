<?php
// Common private record boundary for trusted, enabled connection adapters.
// No credential is part of a public or module-owned report, AI or selection
// inventory. The existing private DB policy owns access and full backups.
require_once __DIR__.'/module-store.php';
function cms_private_connection_address(string $module,string $scope): array {
    if (!cms_module_id_valid($module)||cms_core_package($module)||!preg_match('/^[a-f0-9]{64}$/D',$scope)||
        !in_array('security',cms_module_package($module)['uses']??[],true))
        throw new InvalidArgumentException('Invalid private connection identity.');
    $a=cms_store_address(sps_data_path('private/connections/'.$module.'/'.$scope.'.json'));
    if (!$a||$a['space']!=='private') throw new LogicException('Private connection namespace unavailable.');
    return $a;
}
function cms_private_connection_read(PDO $db,string $module,string $scope): array {
    $raw=cms_store_read(cms_private_connection_address($module,$scope),$db);
    if ($raw===null) return [];
    $v=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    if (!is_array($v)||($v&&array_is_list($v))) throw new RuntimeException('Invalid private connection.');
    return $v;
}
function cms_private_connection_write_inside(PDO $db,string $module,string $scope,array $record): void {
    if (!$db->inTransaction()||($record&&array_is_list($record))) throw new LogicException('Private connection transaction required.');
    cms_store_write_inside($db,cms_private_connection_address($module,$scope),json_encode((object)$record,JSON_THROW_ON_ERROR));
}
