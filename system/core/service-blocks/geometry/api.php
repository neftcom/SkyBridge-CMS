<?php
// SPDX-License-Identifier: MIT
// Deployment-owned adapter: no DB, actor, network, arbitrary PHP or HTML.
$number=static function(string $value): float {
    if(strlen($value)>32||!preg_match('/^[+-]?(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,15})?$/D',$value))
        throw new InvalidArgumentException('Invalid geometry decimal.');
    $v=(float)$value;
    if(!is_finite($v)) throw new InvalidArgumentException('Invalid geometry decimal.');
    return $v;
};
$text=static function(float $v): string {
    if(!is_finite($v)) throw new InvalidArgumentException('Invalid geometry result.');
    return number_format($v===0.0?0.0:$v,10,'.','');
};
return [
    'normalize'=>static function(array $in)use($number,$text):array {
        $v=$number($in['degrees']);
        // Keep the output inside the advertised half-open ranges after rounding.
        $unsigned=cms_geometry_angle(round(cms_geometry_angle($v),10));
        $signed=cms_geometry_signed_angle($unsigned);
        return ['unsigned'=>$text($unsigned),'signed'=>$text($signed)];
    },
    'separation'=>static function(array $in)use($number,$text):array {
        return ['degrees'=>$text(cms_geometry_spherical_separation(
            $number($in['longitude_a']),$number($in['latitude_a']),$number($in['longitude_b']),$number($in['latitude_b'])))];
    },
    'circle_points'=>static function(array $in)use($number,$text):array {
        if(count($in['angles'])>4096) throw new InvalidArgumentException('Geometry operation batch too large.');
        $radius=$number($in['radius']);$cx=$number($in['center_x']);$cy=$number($in['center_y']);$out=[];
        if($radius<0.0) throw new InvalidArgumentException('Invalid circle radius.');
        foreach($in['angles'] as $angle) {
            [$x,$y]=cms_geometry_circle_point($number($angle),$radius,$cx,$cy,10);
            $out[]=['x'=>$text($x),'y'=>$text($y)];
        }
        return ['points'=>$out];
    }
];
