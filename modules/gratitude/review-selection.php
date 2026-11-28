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
function sps_review_home_cards(array $cards,int $count=1,string $order='random'): array {
    $available=array_values(array_filter($cards,static fn($card)=>$card['image']!=='' || $card['document']!==''));
    if (!$available || $count<=0) return [];
    if ($order==='reverse') $available=array_reverse($available);
    elseif ($order==='random') {
        // Sample without replacement, so a letter cannot appear twice in one block.
        for ($i=0,$n=count($available);$i<min($count,$n);++$i) {
            $j=random_int($i,$n-1);
            [$available[$i],$available[$j]]=[$available[$j],$available[$i]];
        }
    }
    return array_slice($available,0,$count);
}
function sps_review_home_card(array $cards): array {return sps_review_home_cards($cards);}
