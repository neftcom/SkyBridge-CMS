<?php
// SPDX-License-Identifier: MIT
// Expose only the existing non-secret selection mode. No artwork, account
// attributes, storage addresses or executable paths can be set by a recipe.
require_once __DIR__.'/model.php';
return [
    'read'=>static function(PDO $db): array {
        $current=cms_avatars_settings($db);
        return ['revision'=>$current['revision'],'values'=>['mode'=>$current['mode']]];
    },
    'write'=>static function(PDO $db,array $values): void {
        if(!$db->inTransaction()||array_keys($values)!==['mode']) throw new InvalidArgumentException('Invalid avatar recipe settings.');
        $current=cms_avatars_settings($db);
        cms_avatars_settings_write_inside($db,$values['mode'],(string)$current['revision']);
    }
];
