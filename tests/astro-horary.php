<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/modules/astro-horary/workspace.php';
function horary_check(bool $ok,string $label): void {
    if(!$ok) throw new LogicException($label);
}
$sample=['ascendant'=>'10','midheaven'=>'290','cusps'=>[],'positions'=>[]];
foreach(range(0,11) as $i) $sample['cusps'][]=['house'=>$i+1,'longitude'=>(string)($i*30)];
foreach(['sun'=>310,'moon'=>42,'mercury'=>15,'venus'=>13,'mars'=>197,'jupiter'=>304,'saturn'=>75] as $body=>$degree) {
    $sample['positions'][]=['body'=>$body,'longitude'=>(string)$degree,'speed'=>$body==='venus'?'2':'1'];
}
$f=mod_astro_horary__figure($sample);
$r=mod_astro_horary__judgment($f,'partnership');
horary_check($r['house']===7&&$r['querent']==='mars'&&$r['subject']==='venus'&&$r['aspect']===180&&$r['phase']==='applying'
    &&$r['mutual_domicile']&&$r['orb']==='4.000000','Domicile rulers, reciprocal domiciles, applying opposition across zero');
foreach(['career'=>['saturn',10],'journey'=>['jupiter',9],'home'=>['moon',4]] as $topic=>[$body,$house]) {
    $other=mod_astro_horary__judgment($f,$topic);
    horary_check($other['subject']===$body&&$other['house']===$house,'Topic ruler '.$topic);
}
$same=$f;$same['rulers'][7]=$same['rulers'][1];
horary_check(mod_astro_horary__judgment($same,'partnership')['phase']==='shared','One ruler for both houses');
$rights=['allowed'=>['chart'=>true,'interpret'=>true,'explain'=>false,'topic_career'=>true]];
horary_check(mod_astro_horary__allowed($rights,'chart','')&&mod_astro_horary__allowed($rights,'rules','career')&&
    !mod_astro_horary__allowed($rights,'rules','partnership')&&!mod_astro_horary__allowed($rights,'ai','career')&&
    !mod_astro_horary__allowed($rights,'unknown','career'),'Separate mode and topic permissions');
$packet=json_decode(mod_astro_horary__messages($r,'ru')[1]['content'],true,16,JSON_THROW_ON_ERROR);
horary_check($packet===['language'=>'ru','judgment'=>$r]&&!array_intersect(['utc','latitude','longitude','actor','question'],array_keys($r)),
    'AI receives only this rule result');
horary_check(mod_astro_horary__ai_text('{"explanation":"Qualified account of the aspect."}')==='Qualified account of the aspect.','AI text contract');
foreach(['{"extra":1}','{"explanation":""}','{"explanation":"<script>test</script>"}'] as $bad) {
    try {mod_astro_horary__ai_text($bad);} catch(RuntimeException|InvalidArgumentException $expected) {continue;}
    throw new LogicException('Invalid AI response accepted');
}
echo "HORARY_METHOD=PASS seven planets, four topics, reception, phase, isolated AI input\n";

if(isset($argv[1])) {
    require_once dirname(__DIR__).'/modules/astro-calculations/provider.php';
    require_once dirname(__DIR__).'/modules/astro-calculations/facts.php';
    $provider=new VedaAstroPhpCandidate(realpath($argv[1]));
    foreach(['51.4779','-51.4779'] as $latitude) {
        $input=['profile'=>'western-horary','local_time'=>'2000-01-01T12:00:00','zone'=>'UTC','offset'=>'','latitude'=>$latitude,
            'longitude'=>'0','ayanamsa'=>'profile','houses'=>'profile','nodes'=>'profile'];
        $legacy=mod_astro_calculations__chart($input,$provider);
        $raw=$provider->sample(mod_astro_calculations__instant($input),mod_astro_calculations__profile($input));
        $sample=['ascendant'=>cms_astronomy_decimal($raw['ascendant']),'midheaven'=>cms_astronomy_decimal($raw['midheaven']),
            'cusps'=>[],'positions'=>[]];
        foreach($raw['cusps'] as $house=>$lon) $sample['cusps'][]=['house'=>$house,'longitude'=>cms_astronomy_decimal($lon)];
        foreach($raw['positions'] as $id=>$pos) $sample['positions'][]=['body'=>$id,'longitude'=>cms_astronomy_decimal($pos['longitude']),
            'speed'=>cms_astronomy_decimal($pos['speed'])];
        $figure=mod_astro_horary__figure($sample);
        foreach(['ascendant','midheaven','cusps'] as $k) horary_check($figure['chart'][$k]===$legacy[$k],'Archive axis and cusp parity');
        $planets=array_column($legacy['positions'],null,'body');
        foreach($figure['chart']['positions'] as $row) foreach(['longitude','sign','house'] as $k) {
            horary_check($row[$k]===$planets[$row['body']][$k],'Archive planet parity');
        }
        $trad=mod_astro_calculations__traditional_facts($legacy);
        horary_check($figure['rulers']===array_column($trad['house_rulers'],'ruler','house'),'Archive house rulers');
    }
    echo "HORARY_ARCHIVE_PARITY=PASS two hemispheres, seven planets, twelve houses and rulers\n";
}
