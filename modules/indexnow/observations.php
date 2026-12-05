<?php
require_once dirname(__DIR__,2).'/system/core/hosts.php';
require_once dirname(__DIR__,2).'/system/core/module-store.php';
// Read only this module's existing operational history. No network request,
// no key read, no second journal and no inference about search indexing.
function mod_indexnow__observations(PDO $db,string $origin): array {
    if (!$db->inTransaction()) throw new LogicException('Observation snapshot required.');
    if (!isset(cms_active_site_hosts($db)[$origin])) throw new DomainException('Site origin unavailable.');
    $a=cms_store_address(sps_data_path('modules/indexnow/listHistory.dat'));
    $raw=cms_store_read($a,$db);
    $rows=json_decode($raw??'[]',true,512,JSON_THROW_ON_ERROR);
    if (!is_array($rows)||!array_is_list($rows)) throw new RuntimeException('Invalid notification history.');
    $total=0;$accepted=0;$rejected=0;$latest=null;
    foreach($rows as $row) {
        if (!is_array($row)||!is_string($row['url']??null)||!is_int($row['time']??null)||$row['time']<0||
            !in_array($row['status']??null,['ok','error'],true)) throw new RuntimeException('Invalid notification observation.');
        if (!str_starts_with($row['url'],$origin.'/')) continue;
        ++$total;
        if ($row['status']==='ok') ++$accepted;else ++$rejected;
        $latest=max($latest??0,$row['time']);
    }
    return ['origin'=>$origin,'total'=>$total,'accepted'=>$accepted,'rejected'=>$rejected,'latest_at'=>$latest];
}
