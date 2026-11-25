<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/news-digest/fetch-diagnostics.php';
$cases=[
    [403,0,false,'запретил доступ'],[429,0,false,'частоту запросов'],[503,0,false,'временно недоступен'],
    [0,6,false,'доменного имени'],[0,7,false,'соединение'],[0,28,false,'время ожидания'],
    [0,60,false,'TLS'],[0,56,false,'прервал соединение'],[200,23,true,'размер'],
    [0,99,false,'cURL 99'],[0,0,false,'HTTP 0']
];
foreach($cases as [$http,$curl,$large,$text])
    if(!str_contains(sps_digest_fetch_failure($http,$curl,$large),$text))throw new LogicException('Wrong diagnosis '.$http.'/'.$curl);
echo "PASS: ".count($cases)." source failure diagnostics.\n";
