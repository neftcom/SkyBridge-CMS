<?php
// SPDX-License-Identifier: MIT
// Theme recipe projection of an existing module-owned setting. The ordinary
// digest writer and validator remain authoritative; no new configuration record.
require_once __DIR__.'/model.php';
return [
    'read'=>static function(PDO $db): array {
        return ['revision'=>cms_store_record_revision($db,sps_digest_address()),
            'values'=>['sort_order'=>sps_digest_header($db)['sort_order']]];
    },
    'write'=>static function(PDO $db,array $values): void {
        if(!$db->inTransaction()||array_keys($values)!==['sort_order']) throw new InvalidArgumentException('Invalid digest recipe settings.');
        $sort=sps_digest_sort_input($values['sort_order']);
        sps_digest_change(static function(array &$state)use($sort): void {$state['sort_order']=$sort;},$db,[]);
    }
];
