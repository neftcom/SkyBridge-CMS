<?php
// SPDX-License-Identifier: MIT
require __DIR__.'/../system/core/service-blocks/astrology/interpretation-guide.php';
$entries=['elements-modes','house-groups','house-lord','horary-contact','lunar-divisions','birth-dasha','positional-strength','raw-sarva'];
foreach(['ru','en','be','de','fr','it','sa'] as $locale) {
    foreach($entries as $entry) {
        $card=cms_astrology_interpretation_guide(compact('entry','locale'));
        if($card['id']!==$entry||$card['edition']!=='SkyBridge 1'||trim($card['title'])===''||strlen($card['text'])<60)
            throw new LogicException('Incomplete handbook entry.');
    }
}
foreach([['entry'=>'absent','locale'=>'ru'],['entry'=>'house-lord','locale'=>'?']] as $invalid) {
    try {cms_astrology_interpretation_guide($invalid);} catch(InvalidArgumentException $expected) {continue;}
    throw new LogicException('Unrecognized handbook selection accepted.');
}
echo "ASTROLOGY_HANDBOOK=PASS 8 articles, 7 languages\n";
