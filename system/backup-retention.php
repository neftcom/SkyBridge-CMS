<?php
// Count dates per scope, not across unrelated partial and full backups.
// Zero means keep all. This selector performs no I/O or deletions.
function sps_backup_retention($value): int {
    if ((!is_int($value) && !is_string($value)) || !preg_match('/^\d+$/D',(string)$value)
        || filter_var(ltrim((string)$value,'0') ?: '0',FILTER_VALIDATE_INT)===false)
        throw new InvalidArgumentException('Укажите число дат хранения (0 — без автоматического удаления).');
    return (int)$value;
}
function sps_backup_retention_candidates(array $ids,string $created,int $keep): array {
    $keep=sps_backup_retention($keep);$scope=substr($created,10);
    // Manual recovery points are never expired by the automatic daily policy.
    if ($keep===0||preg_match('/-m[a-f0-9]{16}$/D',$created)) return [];
    $dates=[];$out=[];
    // Accept only validated archive identifiers provided by the caller.
    $ids=array_values(array_unique($ids));rsort($ids,SORT_STRING);
    foreach ($ids as $id) {
        if (preg_match('/-m[a-f0-9]{16}$/D',$id)||substr($id,10)!==$scope) continue;
        $date=substr($id,0,10);
        $dates[$date]=true;
        if ($id!==$created && count($dates)>$keep) $out[]=$id;
    }
    return $out;
}
