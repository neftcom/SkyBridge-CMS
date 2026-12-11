<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/modules/astro-horary/workspace.php';
function horary_check(bool $ok,string $label): void {
    if(!$ok) throw new LogicException($label);
}
$edge=cms_core_api_call('block.astrology.domicile_positions',['longitudes'=>[
    '359.9999999999','0.0000000000','29.9999999999','30.0000000000','30.0000000000'
]],null,1)['rows'];
horary_check(array_column($edge,'sign')===[12,1,1,2,2]&&array_column($edge,'ruler')===['jupiter','mars','mars','venus','venus'],
    'Exact sign boundaries and repeated cusp or planet positions');
$directions=mod_astro_horary__aspect_targets();
horary_check(array_values($directions['types'])===[0,60,60,90,90,120,120,180]&&
    array_column($directions['angles'],'degrees')===['0','60','300','90','270','120','240','180'],'Directed aspect targets');
foreach(['0','8','30.0','007'] as $choice) {
    try {mod_astro_horary__days($choice);} catch(InvalidArgumentException $expected) {continue;}
    throw new LogicException('Unsupported interval');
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
horary_check($r['roles']===['querent'=>['body'=>'mars','ruled_house'=>1,'cusp_sign'=>1,'occupied_house'=>7,'sign'=>7,'sign_ruler'=>'venus'],
    'subject'=>['body'=>'venus','ruled_house'=>7,'cusp_sign'=>7,'occupied_house'=>1,'sign'=>1,'sign_ruler'=>'mars']],
    'The two domicile chains explain the mutual reception and distinguish ruled and occupied houses');
foreach(['career'=>['saturn',10],'journey'=>['jupiter',9],'home'=>['moon',4]] as $topic=>[$body,$house]) {
    $other=mod_astro_horary__judgment($f,$topic);
    horary_check($other['subject']===$body&&$other['house']===$house,'Topic ruler '.$topic);
}
$none=mod_astro_horary__judgment($f,'home');
horary_check($none['phase']==='none'&&$none['aspect']===null&&count($none['roles'])===2,'Two roles without a major aspect');
$sharedSample=$sample;
// Capricorn and Aquarius share Saturn: use adjacent cusp signs for the IX and I houses.
$sharedSample['cusps']=[];
foreach([310,340,15,45,75,105,135,165,280,290,300,305] as $i=>$lon)$sharedSample['cusps'][]=['house'=>$i+1,'longitude'=>(string)$lon];
$shared=mod_astro_horary__judgment(mod_astro_horary__figure($sharedSample),'journey');
horary_check($shared['phase']==='shared'&&$shared['aspect']===null&&$shared['roles']['querent']['body']==='saturn'&&
    $shared['roles']['subject']['body']==='saturn'&&array_column($shared['roles'],'ruled_house')===[1,9],
    'One planet rules two distinct house cusps');
$rights=['allowed'=>['chart'=>true,'interpret'=>true,'explain'=>false,'topic_career'=>true]];
horary_check(mod_astro_horary__allowed($rights,'chart','')&&mod_astro_horary__allowed($rights,'rules','career')&&
    !mod_astro_horary__allowed($rights,'rules','partnership')&&!mod_astro_horary__allowed($rights,'ai','career')&&
    !mod_astro_horary__allowed($rights,'unknown','career'),'Separate mode and topic permissions');
$packet=json_decode(mod_astro_horary__messages($r,'ru')[1]['content'],true,16,JSON_THROW_ON_ERROR);
horary_check($packet===['language'=>'ru','judgment'=>$r]&&!array_intersect(['utc','latitude','longitude','actor','question'],array_keys($r)),
    'AI receives only this rule result');
horary_check(mod_astro_horary__ai_text('{"explanation":"Qualified account of the aspect."}')==='Qualified account of the aspect.','AI text contract');
// Exercise the real CMS grant, payload and response adapter with an in-memory transport.
$task='explain-figure';
$declaration=cms_module_package('astro-horary')['capabilities']['ai']['tasks'][$task];
$profile='ai-'.str_repeat('a',24);
$connection=['provider'=>'openai','url'=>'https://api.openai.com/v1/chat/completions','model'=>'fixture','key'=>'fixture','ready'=>true];
$grant=['profile'=>$profile,'declaration'=>cms_ai_declaration_hash('astro-horary',$task,$declaration),
    'destination'=>sps_ai_fingerprint($connection),'generation'=>str_repeat('b',32)];
$previous=$declaration;
$previous['description']='Explain only the selected significators, aspect phase and mutual domicile from the local horary rules.';
$oldGrant=array_replace($grant,['declaration'=>cms_ai_declaration_hash('astro-horary',$task,$previous)]);
horary_check(cms_ai_binding('astro-horary',$task,$declaration,$oldGrant,[$profile=>$connection],true)===null,
    'An older task grant cannot authorize the expanded evidence');
$resolve=static fn()=>cms_ai_binding('astro-horary',$task,$declaration,$grant,[$profile=>$connection],true);
$messages=mod_astro_horary__messages($r,'ru');
$send=static function($c,$url,$payload) use($messages): array {
    horary_check($payload['messages']===$messages&&$payload['response_format']===['type'=>'json_object'],'Horary provider payload');
    return ['choices'=>[['message'=>['content'=>'{"explanation":"Test reading."}']]]];
};
$checks=0;
$reply=cms_ai_exchange($messages,$resolve,$send,$resolve()['stamp'],static function()use(&$checks){++$checks;});
horary_check(mod_astro_horary__ai_text($reply)==='Test reading.'&&$checks===2,'Horary model adapter and access guards');
foreach(['{"extra":1}','{"explanation":""}','{"explanation":"<script>test</script>"}'] as $bad) {
    try {mod_astro_horary__ai_text($bad);} catch(RuntimeException|InvalidArgumentException $expected) {continue;}
    throw new LogicException('Invalid AI response accepted');
}
// The shared reading gate must never replace a method-specific topic grant.
foreach([false,true] as $chart) foreach([false,true] as $interpret) foreach([false,true] as $explain) {
    $rights=['allowed'=>compact('chart','interpret','explain')];
    foreach(['chart'=>$chart,'rules'=>$chart&&$interpret,'ai'=>$chart&&$interpret&&$explain,'unknown'=>false] as $mode=>$expected) {
        foreach([false,true] as $topic) {
            $rights['allowed']['topic_fixture']=$topic;
            horary_check(mod_astro_horary__allowed($rights,$mode,'fixture')===($expected&&($mode==='chart'||$topic)),'Horary topic mode');
        }
    }
}
echo "HORARY_METHOD=PASS seven planets, four topics, reception, phase, isolated AI input, 64 topic grant checks\n";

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
