<?php
// SPDX-License-Identifier: MIT
// Closed aspect figures use the same accepted pair edges as the natal facts.
// A subset is accepted only if every one of its unordered pairs is present.
function cms_astrology_aspect_patterns(array $bodies,array $edges): array {
    $ids=array_column($bodies,'body');sort($ids,SORT_STRING);
    $graph=[];
    foreach($edges as $edge) {
        $graph[$edge['a']][$edge['b']]=$edge;
        $graph[$edge['b']][$edge['a']]=$edge;
    }
    $out=[];
    $inspect=static function(array $members)use(&$out,$graph):void {
        $pairs=[];$counts=[];$degree=[];$max=0.0;$n=count($members);
        for($i=0;$i<$n;++$i) for($j=$i+1;$j<$n;++$j) {
            $a=$members[$i];$b=$members[$j];$e=$graph[$a][$b]??null;
            if($e===null) return;
            $angle=$e['aspect'];
            $counts[$angle]=($counts[$angle]??0)+1;
            foreach([$a,$b] as $v) $degree[$v][$angle]=($degree[$v][$angle]??0)+1;
            $pairs[]=['a'=>$a,'b'=>$b,'aspect'=>$angle,'orb'=>$e['orb']];
            $max=max($max,(float)$e['orb']);
        }
        ksort($counts,SORT_NUMERIC);$type=null;$focal=null;
        if($n===3) {
            if($counts===[120=>3]) $type='grand-trine';
            elseif($counts===[90=>2,180=>1]) {
                $type='t-square';
                foreach($degree as $v=>$d) if(($d[90]??0)===2) $focal=$v;
            } elseif($counts===[60=>1,150=>2]) {
                $type='yod';
                foreach($degree as $v=>$d) if(($d[150]??0)===2) $focal=$v;
            } elseif($counts===[60=>2,120=>1]) {
                $type='minor-trine';
                foreach($degree as $v=>$d) if(($d[60]??0)===2) $focal=$v;
            }
        } elseif($n===4) {
            if($counts===[90=>4,180=>2]) {
                foreach($degree as $d) if(($d[180]??0)!==1) return;
                $type='grand-cross';
            } elseif($counts===[60=>2,120=>2,180=>2]) {
                foreach($degree as $d) if(($d[60]??0)!==1||($d[120]??0)!==1||($d[180]??0)!==1) return;
                $type='mystic-rectangle';
            } elseif($counts===[60=>2,120=>3,180=>1]) {
                // A kite must contain a complete grand trine; counting angles
                // alone is insufficient to identify its fourth vertex.
                foreach($degree as $v=>$d) if(($d[60]??0)===2&&($d[180]??0)===1) {
                    $focal=$v;$type='kite';break;
                }
                if($focal!==null) {
                    $others=array_values(array_diff($members,[$focal]));
                    for($i=0;$i<3;++$i) for($j=$i+1;$j<3;++$j)
                        if($graph[$others[$i]][$others[$j]]['aspect']!==120) return;
                }
            }
        } elseif($n===6&&$counts===[60=>6,120=>6,180=>3]) {
            foreach($degree as $d) if(($d[60]??0)!==2||($d[120]??0)!==2||($d[180]??0)!==1) return;
            $type='grand-sextile';
        }
        if($type!==null) $out[]=['id'=>$type,'bodies'=>$members,'focal'=>$focal,
            'max_orb'=>cms_astrology_decimal6($max),'edges'=>$pairs];
    };
    // An incomplete prefix can never become a complete aspect figure.
    // Keep the original sorted traversal and let the existing inspector
    // classify completed candidates (including their final missing edge).
    $choose=static function(array $members,int $next,int $size)use(&$choose,$ids,$inspect,$graph):void {
        $remaining=$size-count($members);
        if($remaining===0) {$inspect($members);return;}
        $last=count($ids)-$remaining;
        for($i=$next;$i<=$last;++$i) {
            $candidate=$ids[$i];
            if($remaining>1) foreach($members as $member)
                if(!isset($graph[$member][$candidate])) continue 2;
            $choose([...$members,$candidate],$i+1,$size);
        }
    };
    foreach([3,4,6] as $size) $choose([],0,$size);
    return $out;
}

function cms_astrology_western_natal(array $in): array {
    $bodies=$in['positions'];
    cms_astrology_western_bodies($bodies);
    foreach($bodies as $body) {
        cms_astrology_number($body['speed'],-101,101);
        cms_astrology_longitude_units($body['longitude']);
    }
    foreach(['ascendant','midheaven'] as $axis) cms_astrology_longitude_units($in[$axis]);
    $candidates=cms_astrology_western_pairs($bodies);
    $major=cms_astrology_western_edges('major',$candidates);
    $elements=['fire'=>0,'earth'=>0,'air'=>0,'water'=>0];
    $modalities=['cardinal'=>0,'fixed'=>0,'mutable'=>0];$rows=[];$angleInputs=[];
    $majorPairs=[];foreach($major as $e) {$majorPairs[$e['a']][$e['b']]=true;$majorPairs[$e['b']][$e['a']]=true;}
    $minor=array_values(array_filter(cms_astrology_western_edges('minor',$candidates),
        static fn($e)=>!isset($majorPairs[$e['a']][$e['b']])));
    foreach($bodies as $i=>$a) {
        $s=cms_astrology_varga_sign($a['longitude'],1);
        $element=['fire','earth','air','water'][($s-1)%4];
        $mode=['cardinal','fixed','mutable'][($s-1)%3];
        ++$elements[$element];++$modalities[$mode];$rows[]=['body'=>$a['body'],'element'=>$element,'modality'=>$mode];
        foreach(['ascendant','midheaven'] as $point) {
            // Angles have no speed in the snapshot; phase is intentionally static.
            $angleInputs[]=['a'=>$a['body'],'b'=>$point,'left'=>$a['longitude'],'right'=>$in[$point],'relative_speed'=>null];
        }
    }
    $angles=cms_astrology_western_edges('angles',$angleInputs);
    return ['version'=>1,'convention'=>'western-natal-geometric-v1','state'=>'candidate',
        'body_count'=>count($bodies),'elements'=>$elements,'modalities'=>$modalities,'rows'=>$rows,
        'minor_aspects'=>$minor,'angle_aspects'=>$angles,
        'pattern_convention'=>'complete-pair-graph-existing-orbs-v1',
        'patterns'=>cms_astrology_aspect_patterns($bodies,array_merge($major,$minor))];
}
