<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/facts.php';
require_once __DIR__.'/archive.php';

// Explicitly minimized chart facts for a core-mediated rule-evaluation job.
// No timestamp, coordinates, label, account/chart ID, ephemeris digest,
// question text or full longitude table crosses this contract. Derived
// facts can still be personal data and require consent before external AI.
function mod_astro_calculations__interpretation_facts(array $chart): array {
    mod_astro_calculations__snapshot_verify($chart);
    $positions=[];
    foreach($chart['positions'] as $r) $positions[]=array_intersect_key($r,array_fill_keys(
        ['body','sign','house','retrograde','nakshatra','pada','navamsa'],true));
    $aspects=[];
    foreach(mod_astro_calculations__aspects($chart['positions']) as $r)
        $aspects[]=array_intersect_key($r,array_fill_keys(['a','b','aspect','orb','phase'],true));
    return ['schema'=>1,'quality'=>'development-candidate','profile'=>$chart['profile']['id'],
        'zodiac'=>$chart['profile']['zodiac'],'ayanamsa'=>$chart['profile']['ayanamsa'],
        'houses'=>$chart['profile']['houses'],'nodes'=>$chart['profile']['nodes'],
        'asc_sign'=>mod_astro_calculations__sign((float)$chart['ascendant']),
        'positions'=>$positions,'aspects'=>$aspects];
}
function mod_astro_calculations__interpretation_read(PDO $db,int $actor,array $inputs): array {
    mod_astro_calculations__archive_tx($db,$actor);
    $out=[];$cache=[];
    foreach($inputs as $input) {
        $id=mod_astro_calculations__archive_id($input['chart_id']??null);
        $rev=mod_astro_calculations__archive_revision($input['revision']??null);
        if (!isset($cache[$id])) {
            $r=mod_astro_calculations__archive_read($db,$actor,$id);
            if ($r===null) throw new DomainException('archive_unavailable');
            $cache[$id]=$r;
        }
        $r=$cache[$id];
        if ($r['revision']!==$rev) throw new DomainException('archive_unavailable');
        $out[]=['facts'=>mod_astro_calculations__interpretation_facts($r['chart']),'snapshot_sha256'=>$r['chart']['sha256']];
    }
    return $out;
}

 // The generic visualizer owns neutral data and selection; the module supplies
 // only its existing minimized facts. Stable machine labels keep receipts
 // independent of UI locale. No birth coordinates, raw chart or clock values.
function mod_astro_calculations__visual_evidence(array $facts,string $kind): array {
    require_once dirname(__DIR__,2).'/system/core/visualizer/evidence.php';
    $fields=match($kind) {
        'positions'=>['body'=>'text','sign'=>'number','house'=>'number','retrograde'=>'boolean',
            'nakshatra'=>'number','pada'=>'number','navamsa'=>'number'],
        'aspects'=>['a'=>'text','b'=>'text','aspect'=>'number','orb'=>'number','phase'=>'text'],
        default=>throw new InvalidArgumentException('Unknown chart data selection.')
    };
    $columns=[];foreach($fields as $id=>$type) $columns[]=['id'=>$id,'label'=>$id,'kind'=>$type,'field'=>$id];
    $projected=cms_visualizer_project_rows(['rows'=>$facts[$kind],'columns'=>$columns]);
    $data=$projected['dataset'];$n=count($data['rows']);
    $selection=cms_visualizer_select_data(['dataset'=>$data,'dataset_sha256'=>$projected['dataset_sha256'],
        'columns'=>array_keys($fields),'rows'=>$n?range(0,$n-1):[]]);
    return ['quality'=>$facts['quality'],'profile'=>$facts['profile'],'zodiac'=>$facts['zodiac'],
        'ayanamsa'=>$facts['ayanamsa'],'houses'=>$facts['houses'],'nodes'=>$facts['nodes'],
        'kind'=>$kind,'dataset'=>$selection['dataset'],'dataset_sha256'=>$selection['dataset_sha256']];
}
