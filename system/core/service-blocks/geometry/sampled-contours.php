<?php
// SPDX-License-Identifier: MIT

// Domain-neutral extrema of finite ordered samples. Exact binary64
// comparison, no interpolation, no assumption of a smooth/unimodal function.
// A run touching either endpoint is not an interior extremum.
function cms_geometry_sampled_extrema(array $raw): array {
    $n=count($raw);
    if(!array_is_list($raw)||$n<1||$n>512) throw new InvalidArgumentException('geometry_extrema_samples');
    $values=array_map('cms_geometry_number_exact',$raw);$out=[];
    for($first=0;$first<$n;$first=$last+1) {
        $last=$first;$v=$values[$first];
        while($last+1<$n&&$values[$last+1]===$v) ++$last;
        if($first===0||$last===$n-1) continue;
        $left=$values[$first-1];$right=$values[$last+1];
        $kind=$v<$left&&$v<$right?'minimum':($v>$left&&$v>$right?'maximum':null);
        if($kind!==null) $out[]=['kind'=>$kind,'left_index'=>$first-1,'first_index'=>$first,
            'last_index'=>$last,'right_index'=>$last+1,'value'=>cms_geometry_exact_text($v)];
    }
    return ['coverage'=>'sampled-interior-only','sample_count'=>$n,'extrema'=>$out];
}

// Sample the finite-sphere tangent cone generators against a centered,
// axis-aligned ellipsoid. The reference circle is in the occluder's
// central plane; forward rays use the SAME angles as the margin solver.
// Only the first forward hit from a generator origin outside the surface
// is returned. No implicit polygon closure or horizon completion.
function cms_geometry_tangent_cone_contours(array $source,array $occluder,float $rs,float $ro,array $axes,int $samples,int $depth=0): array {
    if($samples<12||$samples>180) throw new InvalidArgumentException('geometry_contour_samples');
    if($depth<0||$depth>6) throw new InvalidArgumentException('geometry_contour_depth');
    $small=min($axes);$large=max($axes);
    if($small<1e-6||$large/$small>1e6) throw new InvalidArgumentException('geometry_ellipsoid_axes');
    [$l,$si,$so,$ci,$co,$axis]=cms_geometry_sphere_tangent_basis(cms_geometry_subtract($source,$occluder),$rs,$ro);
    // Choose the least aligned Cartesian basis to avoid a degenerate cross.
    $k=0;for($i=1;$i<3;++$i) if(abs($axis[$i])<abs($axis[$k])) $k=$i;
    $e=[0.0,0.0,0.0];$e[$k]=1.0;
    $u=cms_geometry_unit(cms_geometry_cross($axis,$e));
    $v=cms_geometry_unit(cms_geometry_cross($axis,$u));
    $contours=[];
    foreach([['inner',-$si,$ci],['outer',$so,$co]] as [$kind,$sin,$cos]) {
        $radius=$ro/$cos;
        $sample=static function(float $az)use($occluder,$axes,$u,$v,$axis,$radius,$sin,$cos,$l,$ro,$large,$kind):array {
            $angle=deg2rad($az);
            $radial=cms_geometry_add(cms_geometry_scale($u,cos($angle)),cms_geometry_scale($v,sin($angle)));
            $point=cms_geometry_add($occluder,cms_geometry_scale($radial,$radius));
            $dir=cms_geometry_add(cms_geometry_scale($axis,$cos),cms_geometry_scale($radial,$sin));
            $row=['azimuth_degrees'=>cms_geometry_exact_text($az),'state'=>'origin-not-exterior',
                'branch'=>null,'point'=>[],'distance'=>null];
            $scaled=array_map(static fn($x,$a)=>$x/$a,$point,$axes);
            if(cms_geometry_norm($scaled)>1.0+1e-12) {
                $hit=cms_geometry_line_ellipsoid($point,$dir,$axes);
                $row['state']=$hit['state']==='two-points'?'behind':$hit['state'];
                foreach($hit['distances'] as $j=>$distance) {
                    $t=(float)$distance;if($t<0.0) continue;
                    // Restrict to forward geometry beyond the occluding
                    // sphere; do not extend a backward cone onto a target.
                    $eps=max(1e-12,64*PHP_FLOAT_EPSILON*max($l,$ro,$t,$large));
                    $signed=$radius+$t*$sin;
                    if($t*$cos<=$ro+$eps) {$row['state']='outside-forward-domain';break;}
                    if($kind==='inner'&&abs($signed)<=$eps) {$row['state']='apex-indeterminate';break;}
                    $row['state']='hit';
                    $row['branch']=$kind==='outer'?'outer':($signed>0.0?'inner-before-apex':'inner-after-apex');
                    $row['point']=$hit['points'][$j];$row['distance']=$distance;break;
                }
            }
            return $row;
        };
        $r=cms_geometry_cyclic_transition_refinement($samples,$depth,$sample);
        $cone=['kind'=>$kind,'slope_degrees'=>cms_geometry_exact_text(rad2deg(asin($sin))),
            'reference_radius'=>cms_geometry_exact_text($radius),'rays'=>$r['rays']];
        if($depth>0) $cone+=['evaluations'=>$r['evaluations'],'transition_brackets'=>$r['transition_brackets']];
        $contours[]=$cone;
    }
    $out=['coverage'=>$depth>0?'sampled-transition-refinement-only':'sampled-generators-only','samples_per_cone'=>$samples,
        'axis'=>cms_geometry_vector_text($axis),'basis_u'=>cms_geometry_vector_text($u),
        'basis_v'=>cms_geometry_vector_text($v),'contours'=>$contours];
    if($depth>0) $out+=['refinement_depth'=>$depth,
        'transition_step_degrees'=>cms_geometry_exact_text(360.0/($samples*(1<<$depth)))];
    return $out;
}
// Reuse a single physical generator evaluator. Integer dyadic ticks avoid
// repeated evaluation at 0/360 and give a deterministic angular bracket.
// Equal endpoint states do not establish continuous coverage.
function cms_geometry_cyclic_transition_refinement(int $samples,int $depth,callable $sample): array {
    $stride=1<<$depth;$total=$samples*$stride;$cache=[];
    $read=static function(int $tick)use(&$cache,$sample,$total):array {
        $key=$tick%$total;
        if(!array_key_exists($key,$cache)) {
            if(count($cache)>=1024) throw new DomainException('geometry_contour_budget');
            $cache[$key]=$sample(360.0*$key/$total);
        }
        return $cache[$key];
    };
    $same=static fn(array $a,array $b):bool=>$a['state']===$b['state']&&$a['branch']===$b['branch'];
    for($i=0;$i<$samples;++$i) $read($i*$stride);
    if($depth>0) {
        $refine=static function(int $lo,int $hi)use(&$refine,$read,$same):void {
            if($hi-$lo<=1||$same($read($lo),$read($hi))) return;
            $mid=$lo+intdiv($hi-$lo,2);$read($mid);
            $refine($lo,$mid);$refine($mid,$hi);
        };
        for($i=0;$i<$samples;++$i) $refine($i*$stride,($i+1)*$stride);
    }
    ksort($cache,SORT_NUMERIC);$ticks=array_keys($cache);$brackets=[];
    if($depth>0) for($i=0;$i<count($ticks);++$i) {
        $lo=$ticks[$i];$hi=$ticks[$i+1]??$total;$a=$read($lo);$b=$read($hi);
        if($same($a,$b)) continue;
        $brackets[]=['from_azimuth_degrees'=>cms_geometry_exact_text(360.0*$lo/$total),
            'to_azimuth_degrees'=>cms_geometry_exact_text(360.0*$hi/$total),
            'from_state'=>$a['state'],'to_state'=>$b['state'],'from_branch'=>$a['branch'],'to_branch'=>$b['branch']];
    }
    return ['rays'=>array_values($cache),'evaluations'=>count($cache),'transition_brackets'=>$brackets];
}
