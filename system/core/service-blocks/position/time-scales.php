<?php
// SPDX-License-Identifier: MIT


// Explicit-offset time scales. A split integer MJD day and nanoseconds
// within it avoid binary64 cancellation on a large Julian date. These
// are ordinary UTC labels, not the extra civil label 23:59:60.
function cms_position_time_scale_split(int $day,int $ns): array {
    $span=86400000000000;
    if($ns<0) {--$day;$ns+=$span;}
    elseif($ns>=$span) {++$day;$ns-=$span;}
    return ['mjd_day'=>$day,'nanoseconds_of_day'=>$ns];
}
function cms_position_time_scales(array $in): array {
    $utc=$in['utc'];$ns=$in['nanoseconds'];$o=$in['offsets'];
    if($utc<63072000||$utc>13601087999||(int)(new DateTimeImmutable('@'.$utc))->format('Y')>2400||
        $ns<0||$ns>=1000000000||$o['utc']!==$utc||$o['nanoseconds']!==$ns||
        abs($o['tai_minus_utc_seconds'])>1000||abs($o['ut1_minus_utc_nanoseconds'])>10000000000)
        throw new InvalidArgumentException('position_time_scale_epoch_or_offset');
    cms_position_geodesy_id($o['source']);cms_position_geodesy_id($o['revision']);
    // Unix epoch is MJD 40587. A supplied leap offset is authoritative
    // only for this exact ordinary label; no historical/future lookup.
    $day=40587+intdiv($utc,86400);
    $within=($utc%86400)*1000000000+$ns;
    $tai=$o['tai_minus_utc_seconds']*1000000000;
    $tt=$tai+32184000000;
    $dut=$o['ut1_minus_utc_nanoseconds'];
    return ['algorithm'=>'explicit-offset-split-mjd-v1','offsets'=>$o,
        'utc'=>cms_position_time_scale_split($day,$within),
        'tai'=>cms_position_time_scale_split($day,$within+$tai),
        'tt'=>cms_position_time_scale_split($day,$within+$tt),
        'ut1'=>cms_position_time_scale_split($day,$within+$dut),
        'delta_t_nanoseconds'=>$tt-$dut];
}
