<?php
// One review pool for the archive and the rotating home card.
function sps_review_cards(array $rows,callable $resolve,callable $plain): array {
    $cards=[];
    foreach ($rows as $row) {
        $name=trim($plain($row[1] ?? ''));
        if ($name==='') continue;
        $cards[]=['name'=>$name,'image'=>$resolve($row[2] ?? ''),'document'=>$resolve($row[3] ?? '')];
    }
    return $cards;
}
function sps_review_home_card(array $cards): array {
    $available=array_values(array_filter($cards,static fn($card)=>$card['image']!=='' || $card['document']!==''));
    if (!$available) return [];
    return [$available[random_int(0,count($available)-1)]];
}
