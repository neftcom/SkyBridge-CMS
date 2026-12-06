<?php
// The same generic setting is used by manual placements and both theme recipes.
require_once dirname(__DIR__).'/system/core/blocks.php';
$block=require dirname(__DIR__).'/modules/text-library/block.php';
function library_collection_check($ok,$label): void {if(!$ok)throw new LogicException($label);}
$config=$block['validate'](['collection'=>'','size'=>20,'collection_labels'=>" books | Books\r\npoetry|Поэзия\n"]);
library_collection_check($config['collection_labels']==="books|Books\npoetry|Поэзия",'Canonical collection labels');
library_collection_check(mod_text_library__labels($config['collection_labels'])===['books'=>'Books','poetry'=>'Поэзия'],'Localized labels roundtrip');
foreach(["books|One\nbooks|Two","bad key|Name","books|","|Name","books"] as $bad) {
    try {$block['validate'](['collection_labels'=>$bad]);throw new LogicException('Invalid collection labels accepted');}catch(InvalidArgumentException $expected){}
}
echo "TEXT_LIBRARY_COLLECTIONS=PASS\n";
