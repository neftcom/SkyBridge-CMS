<?php
// SPDX-License-Identifier: MIT
// Optional deployment-owned candidate ephemeris. No module imports, accounts,
// network, shell execution, arbitrary provider path or predictive rules.
final class CmsAstronomyInput extends InvalidArgumentException {}
final class CmsAstronomyUnavailable extends RuntimeException {}
function cms_astronomy_candidate_root(): string {
    return dirname(__DIR__,4).'/vendor/astronomy-php/library';
}
function cms_astronomy_bodies(): array {
    return ['sun','moon','mercury','venus','mars','jupiter','saturn','uranus','neptune','pluto'];
}
function cms_astronomy_utc(int $utc): DateTimeImmutable {
    $d=new DateTimeImmutable('@'.$utc);
    // Same civil-year coverage as the chart candidate; UTC, not wall time.
    if((int)$d->format('Y')<1600||(int)$d->format('Y')>2400) throw new CmsAstronomyInput('invalid_event_time');
    return $d;
}
function cms_astronomy_ayanamsa(string $name): void {
    if(!in_array($name,['none','lahiri','raman','krishnamurti'],true)) throw new CmsAstronomyInput('invalid_profile');
}
function cms_astronomy_targets(array $bodies): void {
    if(!array_is_list($bodies)||!$bodies||count($bodies)>10||count(array_unique($bodies,SORT_REGULAR))!==count($bodies))
        throw new CmsAstronomyInput('invalid_event_target');
    foreach($bodies as $body) if(!in_array($body,cms_astronomy_bodies(),true)) throw new CmsAstronomyInput('invalid_event_target');
}
function cms_astronomy_houses(string $houses,string $nodes): void {
    if(!in_array($houses,['equal','placidus','regiomontanus'],true)||!in_array($nodes,['mean','true'],true))
        throw new CmsAstronomyInput('invalid_profile');
}
// Numeric transport is lossless for finite binary64 values; no early rounding
// of positions, speeds or Julian dates before the module builds its snapshot.
function cms_astronomy_decimal(float $v): string {
    if(!is_finite($v)) throw new CmsAstronomyUnavailable('invalid_ephemeris');
    return sprintf('%.17H',$v);
}
// Immutable observer constructed exclusively through the typed position API.
// No direct peer loading or independent geographic range/format policy.
final class CmsAstronomyObserver {
    private function __construct(public readonly float $latitude,public readonly float $longitude) {}
    private static function validated(string $lat,string $lon,string $encoding): self {
        try {
            $r=cms_core_api_read_many('block.position.coordinate_exact',[
                ['kind'=>'latitude','value'=>$lat,'encoding'=>$encoding],
                ['kind'=>'longitude','value'=>$lon,'encoding'=>$encoding]]);
        } catch(InvalidArgumentException $e) {throw new CmsAstronomyInput('invalid_coordinates',0,$e);}
        return new self((float)$r[0]['value'],(float)$r[1]['value']);
    }
    public static function fromText(string $lat,string $lon): self {
        return self::validated($lat,$lon,'decimal8');
    }
    public static function fromFloats(float $lat,float $lon): self {
        return self::validated(sprintf('%.17H',$lat),sprintf('%.17H',$lon),'binary64');
    }
    // No serialized observer may bypass the validated constructor.
    public function __serialize(): array {throw new LogicException('Observer is calculation-local');}
    public function __unserialize(array $data): void {throw new LogicException('Observer is calculation-local');}
}
