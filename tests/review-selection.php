<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/gratitude/review-selection.php';
function review_check($ok,$message) {if (!$ok) throw new RuntimeException($message);}
$rows=[
    ['1','First','/1.png','/1.pdf'],
    ['2','Second','/2.png','/2.pdf'],
    ['3','Third','/3.png','/3.pdf'],
    ['4','Fourth','/4.png','/4.pdf'],
    ['5','Missing','missing','missing'],
    ['6',' ','/6.png','/6.pdf']
];
$cards=sps_review_cards($rows,static fn($s)=>str_starts_with($s,'/')?$s:'',static fn($s)=>$s);
review_check(count($cards)===5,'Archive preserves named records');
review_check(sps_review_home_card([])===[],'Empty pool');
review_check(sps_review_home_card([$cards[4]])===[],'No files');
review_check(sps_review_home_card([$cards[1]])===[$cards[1]],'Single review');
$seen=[];
for($i=0;$i<256;$i++) {
    $card=sps_review_home_card($cards);
    review_check(count($card)===1 && in_array($card[0],array_slice($cards,0,4),true),'Exactly one eligible review');
    $seen[$card[0]['name']]=true;
}
review_check(count($seen)===4,'All four eligible reviews selectable');
$remaining=array_values(array_filter($cards,static fn($c)=>$c['name']!=='First'));
for($i=0;$i<32;$i++) review_check(sps_review_home_card($remaining)[0]['name']!=='First','Deleted review excluded');
echo "OK: review pool, empty and single item, missing files, four random choices, removal.\n";
