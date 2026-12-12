<?php
// SPDX-License-Identifier: MIT
// Raw physical positions are tropical. Applying the selected zodiac, mapping
// opposite nodes, classifying houses and interpreting the chart remain outside.
final class CmsAstronomyCandidate {
    private static ?string $loadedRoot=null;
    private static ?array $verified=null;
    private const EQUATORIAL_CACHE_EPOCHS=512;
    private static array $equatorialCache=[];
    private array $pin;
    private string $digest;
    public function __construct(?string $root=null) {
        $root??=cms_astronomy_candidate_root();
        if($root!==cms_astronomy_candidate_root()&&PHP_SAPI!=='cli') throw new CmsAstronomyUnavailable('engine_conflict');
        if (!extension_loaded('mbstring')) throw new CmsAstronomyUnavailable('engine_extension_missing');
        $real=realpath($root);
        if ($real===false||$real!==$root||!is_dir($root)) throw new CmsAstronomyUnavailable('engine_missing');
        if (self::$loadedRoot!==null&&self::$loadedRoot!==$root) throw new CmsAstronomyUnavailable('engine_conflict');
        if (self::$verified!==null) {
            [$this->pin,$this->digest]=self::$verified;return;
        }
        $pinPath=__DIR__.'/provider-pin.json';
        if(realpath($pinPath)!==$pinPath||!is_file($pinPath)||!is_readable($pinPath)) throw new CmsAstronomyUnavailable('engine_integrity');
        $this->pin=json_decode(file_get_contents($pinPath),true,32,JSON_THROW_ON_ERROR);
        $expected=[];$hashes=[];
        foreach($this->pin['files'] as $row) {
            $name=$row['path'];
            if (isset($expected[$name])||!preg_match('~^(?:src/|resources/astro/)[A-Za-z0-9_./-]+$~D',$name)&&!in_array($name,['LICENSE.md','composer.json'],true)
                ||in_array('..',explode('/',$name),true)||in_array('.',explode('/',$name),true))
                throw new CmsAstronomyUnavailable('engine_integrity');
            $expected[$name]=$row;
        }
        $actual=[];
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
        foreach($it as $file) {
            $path=$file->getPathname();
            if ($file->isLink()||realpath($path)!==$path) throw new CmsAstronomyUnavailable('engine_integrity');
            if ($file->isDir()) continue;
            $name=substr($path,strlen($root)+1);$row=$expected[$name]??null;
            if (!$file->isFile()||$row===null||$file->getSize()!==$row['bytes']) throw new CmsAstronomyUnavailable('engine_integrity');
            $bytes=file_get_contents($path);
            if (!is_string($bytes)||strlen($bytes)!==$row['bytes']||!hash_equals($row['git_blob_sha1'],sha1('blob '.strlen($bytes)."\0".$bytes)))
                throw new CmsAstronomyUnavailable('engine_integrity');
            $actual[$name]=true;$hashes[$name]=hash('sha256',$bytes);
        }
        if (array_diff_key($expected,$actual)||array_diff_key($actual,$expected)) throw new CmsAstronomyUnavailable('engine_integrity');
        // Prevent mixing another loaded version of the same namespace.
        foreach([...get_declared_classes(),...get_declared_interfaces(),...get_declared_traits()] as $class)
            if (str_starts_with(strtolower($class),'astronomy\\')) throw new CmsAstronomyUnavailable('engine_conflict');
        ksort($hashes,SORT_STRING);
        $this->digest=hash('sha256',json_encode($hashes,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
        spl_autoload_register(static function(string $class) use($root,$expected): void {
            if (!str_starts_with($class,'Astronomy\\')) return;
            $relative='src/'.str_replace('\\','/',substr($class,10)).'.php';
            if (!isset($expected[$relative])) throw new CmsAstronomyUnavailable('engine_integrity');
            require $root.'/'.$relative;
        },true,true);
        self::$loadedRoot=$root;self::$verified=[$this->pin,$this->digest];
    }
    public function angularIdentity(): array {
        return ['provider'=>'edulazaro/astronomy','version'=>$this->pin['version'],'commit'=>$this->pin['commit'],
            'data_sha256'=>$this->digest,'frame'=>'apparent-geocentric-true-ecliptic-of-date'];
    }
    private function timeAndAyanamsa(int $utc,string $ayanamsa): array {
        $d=cms_astronomy_utc($utc);cms_astronomy_ayanamsa($ayanamsa);
        [$tt,$ut]=\Astronomy\Time::utcToJulianDay((int)$d->format('Y'),(int)$d->format('m'),(int)$d->format('d'),
            (int)$d->format('H'),(int)$d->format('i'),(float)$d->format('s'),true);
        $offset=0.0;$delta=0.0;
        if($ayanamsa!=='none') {
            $aya=\Astronomy\Ayanamsa::from($ayanamsa);
            $offset=$aya->value($tt);
            $delta=$aya->value($tt+0.5)-$aya->value($tt-0.5);
        }
        return [$tt,$ut,$offset,$delta];
    }
    private function physicalPosition(string $body,float $tt): array {
        $v=\Astronomy\Ephemeris::position(\Astronomy\Body::from($body),$tt);
        return ['longitude'=>$v->longitude,'latitude'=>$v->latitude,'speed'=>$v->speed];
    }

    public function earthOrientation(int $utc): array {
        // The same verified physical time model as equatorialSample and
        // all existing chart calculations. No second delta-T series.
        $date=cms_astronomy_utc($utc);
        [$tt,$ut]=$this->timeAndAyanamsa($utc,'none');
        $label=\Astronomy\Time::julianDay($date);
        $tai=\Astronomy\Time::taiMinusUtc($label);
        $t=\Astronomy\Time::centuries($tt);$dt=\Astronomy\Time::deltaT($tt);
        $until=\Astronomy\Time::deltaTObservedUntil();
        [$dpsi,$deps]=\Astronomy\Time::nutation($t);
        $mean=\Astronomy\Time::meanObliquity($t);$true=\Astronomy\Time::trueObliquity($t);
        $columns=[];
        foreach([[1.0,0.0,0.0],[0.0,1.0,0.0],[0.0,0.0,1.0]] as $v)
            $columns[]=cms_astronomy_cartography_vector(\Astronomy\Precession::toDate($v,$t));
        return ['engine'=>$this->angularIdentity(),'utc'=>$utc,
            'time_model'=>'pinned-provider-utc-to-jd-v1',
            'time_coverage'=>$tai===null?'historical-ut1-label':($ut<=$until?'pinned-observed-era':'forecast-or-extrapolation'),
            'observed_until_jd'=>$until===0.0?'0':cms_astronomy_decimal($until),
            'jd_tt'=>cms_astronomy_decimal($tt),'jd_ut1'=>cms_astronomy_decimal($ut),
            'tai_minus_utc_seconds'=>$tai,
            'ut1_minus_utc_seconds'=>$tai===null?null:cms_astronomy_decimal($tai+\Astronomy\Time::TT_MINUS_TAI-$dt),
            'delta_t_model_seconds'=>cms_astronomy_decimal($dt),'tt_minus_ut1_jd_seconds'=>cms_astronomy_decimal(($tt-$ut)*86400),
            'gmst_degrees'=>cms_astronomy_decimal(\Astronomy\Time::meanSiderealTime($ut)),
            'gast_degrees'=>cms_astronomy_decimal(\Astronomy\Time::apparentSiderealTime($ut)),
            'precession_model'=>'provider-elp-chapront','general_precession_arcsec'=>cms_astronomy_decimal(\Astronomy\Time::generalPrecession($t)),
            'nutation_model'=>'IAU-2000B-provider','nutation_longitude_arcsec'=>cms_astronomy_decimal(rad2deg($dpsi)*3600),
            'nutation_obliquity_arcsec'=>cms_astronomy_decimal(rad2deg($deps)*3600),
            'obliquity_model'=>'Laskar-provider','mean_obliquity_j2000_degrees'=>cms_astronomy_decimal(rad2deg(\Astronomy\Time::meanObliquity(0.0))),
            'mean_obliquity_degrees'=>cms_astronomy_decimal(rad2deg($mean)),
            'true_obliquity_degrees'=>cms_astronomy_decimal(rad2deg($true)),
            'mean_ecliptic_j2000_to_date'=>array_map(null,...$columns)];
    }

    public function equatorialSample(int $utc,array $bodies): array {
        cms_astronomy_targets($bodies);
        // One verified provider per PHP request/process. Only exact UTC and
        // geocentric body positions are retained, never observer or ACL data.
        $entry=self::$equatorialCache[$utc]??null;
        if($entry===null) {
            [$tt,$ut]=$this->timeAndAyanamsa($utc,'none');
            $gast=\Astronomy\Time::apparentSiderealTime($ut);
            $entry=['tt'=>$tt,'time'=>['jd_tt'=>cms_astronomy_decimal($tt),
                'jd_ut1'=>cms_astronomy_decimal($ut),'gast_degrees'=>cms_astronomy_decimal($gast)],'positions'=>[]];
        }
        $positions=[];
        foreach($bodies as $body) {
            if(!isset($entry['positions'][$body])) {
                $p=\Astronomy\Horizon::equatorialOf(\Astronomy\Body::from($body),$entry['tt']);
                $entry['positions'][$body]=['body'=>$body,'right_ascension_degrees'=>cms_astronomy_decimal($p->rightAscension),
                    'declination_degrees'=>cms_astronomy_decimal($p->declination),
                    'distance_km'=>$p->distanceKm===null?null:cms_astronomy_decimal($p->distanceKm)];
            }
            $positions[]=$entry['positions'][$body];
        }
        // Publish only a completed sample, with a bounded FIFO of exact
        // epochs. Unset preserves integer timestamp keys, unlike array_shift.
        if(!isset(self::$equatorialCache[$utc])&&count(self::$equatorialCache)>=self::EQUATORIAL_CACHE_EPOCHS)
            unset(self::$equatorialCache[array_key_first(self::$equatorialCache)]);
        self::$equatorialCache[$utc]=$entry;
        // Keep the older identity contract: its frame identifies the
        // ephemeris source; this result explicitly identifies its own axes.
        return ['engine'=>$this->angularIdentity(),'equatorial_frame'=>'apparent-geocentric-true-equator-of-date',
            'utc'=>$utc]+$entry['time']+['positions'=>$positions];
    }
    public function angularSample(int $utc,string $ayanamsa,array $bodies): array {
        cms_astronomy_targets($bodies);
        [$tt,$ut,$offset,$delta]=$this->timeAndAyanamsa($utc,$ayanamsa);
        $positions=[];
        foreach($bodies as $body) $positions[$body]=$this->physicalPosition($body,$tt);
        return ['ayanamsa'=>$offset,'ayanamsa_delta'=>$delta,'positions'=>$positions];
    }
    public function solarAltitude(int $utc,float $latitude,float $longitude): float {
        return $this->solarAltitudeAt($utc,CmsAstronomyObserver::fromFloats($latitude,$longitude));
    }
    public function solarAltitudeAt(int $utc,CmsAstronomyObserver $observer): float {
        [$tt,$ut]=$this->timeAndAyanamsa($utc,'none');
        $place=new \Astronomy\Place('','', '', '',$observer->latitude,$observer->longitude,'UTC');
        $horizon=new \Astronomy\Horizon($place,0.0);
        $equatorial=\Astronomy\Horizon::equatorialOf(\Astronomy\Body::Sun,$tt);
        return $horizon->horizontal($horizon->topocentric($equatorial,$ut),$ut)->altitude;
    }
    // A window validates the fixed observer once, not for each sample.
    public function solarWindow(int $start,int $end,float $latitude,float $longitude,float $threshold): array {
        cms_astronomy_solar_bounds($start,$end,$threshold);
        return $this->solarWindowAt($start,$end,CmsAstronomyObserver::fromFloats($latitude,$longitude),$threshold);
    }
    public function solarWindowAt(int $start,int $end,CmsAstronomyObserver $observer,float $threshold): array {
        return cms_astronomy_solar_scan(fn(int $utc):float=>$this->solarAltitudeAt($utc,$observer),$start,$end,$threshold);
    }
    public function sample(int $utc,float $latitude,float $longitude,string $ayanamsa,string $houses,string $nodes): array {
        return $this->sampleAt($utc,CmsAstronomyObserver::fromFloats($latitude,$longitude),$ayanamsa,$houses,$nodes);
    }
    public function sampleAt(int $utc,CmsAstronomyObserver $observer,string $ayanamsa,string $houses,string $nodes): array {
        cms_astronomy_houses($houses,$nodes);
        $latitude=$observer->latitude;$longitude=$observer->longitude;
        [$tt,$ut,$offset,$delta]=$this->timeAndAyanamsa($utc,$ayanamsa);
        try {$h=\Astronomy\Houses::calculate(\Astronomy\HouseSystem::from($houses),$ut,$latitude,$longitude);}
        catch(Throwable $e) {throw new CmsAstronomyUnavailable('houses_unavailable',0,$e);}
        $positions=[];
        foreach(cms_astronomy_bodies() as $body) $positions[$body]=$this->physicalPosition($body,$tt);
        $node=\Astronomy\Ephemeris::position($nodes==='true'?\Astronomy\Body::TrueNode:\Astronomy\Body::MeanNode,$tt);
        $positions['north-node']=['longitude'=>$node->longitude,'latitude'=>0.0,'speed'=>$node->speed];
        return $this->angularIdentity()+['jd_tt'=>$tt,'jd_ut1'=>$ut,'ayanamsa'=>$offset,'ayanamsa_delta'=>$delta,
            'ascendant'=>$h->ascendant,'midheaven'=>$h->midheaven,'cusps'=>$h->cusps,'positions'=>$positions];
    }
}
