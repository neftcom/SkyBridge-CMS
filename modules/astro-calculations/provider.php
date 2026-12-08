<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/model.php';
require_once __DIR__.'/events.php';
require_once __DIR__.'/solar.php';
// Thin application adapter. Keep the existing provider interface for fake
// providers and archives; the verified ephemeris is owned by the core block.
final class VedaAstroPhpCandidate implements VedaAstroEphemeris,VedaAstroSolarWindowProvider {
    private CmsAstronomyCandidate $provider;
    private bool $canonical;
    public function __construct(string $root) {
        try {cms_core_service_block_load('astronomy');}
        catch(RuntimeException $e) {throw new VedaAstroUnavailable('engine_missing',0,$e);}
        $this->canonical=$root===mod_astro_calculations__candidate_root();
        $this->provider=$this->adapt(fn()=>new CmsAstronomyCandidate($root));
    }
    private function adapt(callable $run): mixed {
        try {return $run();}
        catch(CmsAstronomyInput $e) {throw new VedaAstroInput($e->getMessage(),0,$e);}
        catch(CmsAstronomyUnavailable $e) {throw new VedaAstroUnavailable($e->getMessage(),0,$e);}
        catch(DomainException|RuntimeException $e) {throw new VedaAstroUnavailable('engine_missing',0,$e);}
    }
    private function aya(array $p): string {return $p['zodiac']==='sidereal'?$p['ayanamsa']:'none';}
    public function angularIdentity(): array {
        return $this->adapt(fn()=>$this->canonical?cms_core_api_call('block.astronomy.identity',[],null,1):$this->provider->angularIdentity());
    }
    public function angularSample(int $utc,array $profile,array $bodies): array {
        // Bounded hot path: use the same loaded, verified in-process technical
        // service instead of compiling a new core read graph for every sample.
        $r=$this->adapt(fn()=>$this->provider->angularSample($utc,$this->aya($profile),$bodies));
        $rate=mod_astro_calculations__signed_angle($r['ayanamsa_delta']);$out=[];
        foreach($r['positions'] as $body=>$v) $out[$body]=['longitude'=>mod_astro_calculations__angle($v['longitude']-$r['ayanamsa']),
            'speed'=>$v['speed']-$rate];
        return $out;
    }
    public function solarAltitude(int $utc,float $latitude,float $longitude): float {
        return $this->adapt(fn()=>$this->provider->solarAltitude($utc,$latitude,$longitude));
    }
    public function solarWindow(int $start,int $end,float $latitude,float $longitude,float $threshold): array {
        if($this->canonical) {
            $r=$this->adapt(fn()=>cms_core_api_call('block.astronomy.solar_window',[
                'start_utc'=>$start,'end_utc'=>$end,'latitude'=>number_format($latitude,8,'.',''),
                'longitude'=>number_format($longitude,8,'.',''),'threshold_degrees'=>cms_astronomy_decimal($threshold)],null,1));
            return $r['scan'];
        }
        return $this->adapt(fn()=>$this->provider->solarWindow($start,$end,$latitude,$longitude,$threshold));
    }
    public function sample(array $instant,array $profile): array {
        $utc=mod_astro_calculations__event_time($instant['utc']);
        $houses=$profile['houses']==='whole-sign'?'equal':$profile['houses'];
        if($this->canonical) {
            $r=$this->adapt(fn()=>cms_core_api_call('block.astronomy.ephemeris_sample',[
                'utc'=>$utc,'latitude'=>$instant['latitude'],'longitude'=>$instant['longitude'],
                'ayanamsa'=>$this->aya($profile),'houses'=>$houses,'nodes'=>$profile['nodes']],null,1));
            foreach(['jd_tt','jd_ut1','ayanamsa','ayanamsa_delta','ascendant','midheaven'] as $k) $r[$k]=(float)$r[$k];
            $cusps=[];foreach($r['cusps'] as $row) $cusps[$row['house']]=(float)$row['longitude'];$r['cusps']=$cusps;
            $positions=[];foreach($r['positions'] as $row) $positions[$row['body']]=['longitude'=>(float)$row['longitude'],
                'latitude'=>(float)$row['latitude'],'speed'=>(float)$row['speed']];$r['positions']=$positions;
        } else {
            // CLI-only qualification against an exact staged provider path.
            $r=$this->adapt(fn()=>$this->provider->sample($utc,(float)$instant['latitude'],(float)$instant['longitude'],
                $this->aya($profile),$houses,$profile['nodes']));
        }
        $r['ayanamsa_rate']=mod_astro_calculations__signed_angle($r['ayanamsa_delta']);unset($r['ayanamsa_delta']);
        $node=$r['positions']['north-node'];
        $r['positions']['south-node']=['longitude'=>mod_astro_calculations__angle($node['longitude']+180.0),'latitude'=>0.0,'speed'=>$node['speed']];
        return $r;
    }
}
function mod_astro_calculations__candidate_root(): string {
    return dirname(__DIR__,2).'/vendor/astronomy-php/library';
}
