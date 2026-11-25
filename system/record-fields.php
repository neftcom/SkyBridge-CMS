<?php
require_once __DIR__.'/module-settings.php';
// Legacy .dat files contain literal assignments. Only the named fields are read.
function sps_fields($path,array $allowed) {
    $data=is_file($path) ? file_get_contents($path) : '';
    if ($data===false) throw new RuntimeException('Не удалось прочитать параметры материала.');
    return sps_fields_decode($data,$allowed);
}
// The same non-executing parser also reads metadata held in a history snapshot.
function sps_fields_decode(string $data,array $allowed): array {
    $out=[];
    $pattern=<<<'REGEX'
~^\h*\$(\w+)(?:\[(\d+)\])?\h*=\h*(?:"((?:\\.|[^"\\])*)"|'((?:\\.|[^'\\])*)')\h*;\h*\r?$~ms
REGEX;
    preg_match_all($pattern,$data,$rows,PREG_SET_ORDER|PREG_UNMATCHED_AS_NULL);
    foreach ($rows as $row) {
        if (!in_array($row[1],$allowed,true)) continue;
        $value=$row[3]!==null ? strtr($row[3],['\\"'=>'"','\\\\'=>'\\','\\$'=>'$'])
            : strtr($row[4],["\\'"=>"'","\\\\"=>"\\"]);
        if ($row[2]===null) $out[$row[1]]=$value;
        else $out[$row[1]][(int)$row[2]]=$value;
    }
    return $out;
}
