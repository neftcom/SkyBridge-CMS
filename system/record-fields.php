<?php
require_once __DIR__.'/module-settings.php';
// Legacy .dat files contain literal assignments. Only the named fields are read.
function sps_fields($path,array $allowed) {
    $out=[];
    $data=is_file($path) ? file_get_contents($path) : '';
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
