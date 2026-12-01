<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__).'/system/core/structure-address.php';
$primary='https://example.test';
$valid=[
 '/forum'=>[$primary,'/forum','directory'],
 '/community/forum/topics'=>[$primary,'/community/forum/topics','directory'],
 '/community/about.html'=>[$primary,'/community/about.html','page'],
 'forum.example.test'=>['https://forum.example.test','/','root'],
 'other.test/community/blog'=>['https://other.test','/community/blog','directory'],
 'https://other.test/community/blog/'=>['https://other.test','/community/blog','directory'],
];
$local='https://localhost:18447';
if (cms_structure_address_parse($local.'/forum',$local)['url']!==$local.'/forum')
    throw new RuntimeException('Canonical primary URL must round-trip on development hosts.');
foreach($valid as $input=>$expected) {
    $r=cms_structure_address_parse($input,$primary);
    if ([$r['origin'],$r['path'],$r['kind']]!==$expected||$r['url']!==$expected[0].$expected[1])
        throw new RuntimeException('Unexpected address: '.$input);
}
foreach(['','forum','https://forum',"/forum\n",'//other.test','/a/../b','/a//b','/a/%2e%2e/b','/vid/admin','/system/test','/a.php','/a.html/b','/a?x=1','https://user@other.test','http://other.test','/a\\b','/a#b'] as $input) {
    try {cms_structure_address_parse($input,$primary);}
    catch(InvalidArgumentException $e) {continue;}
    throw new RuntimeException('Accepted invalid address: '.$input);
}
echo "Structure address parser PASS\n";
