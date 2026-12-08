<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/archive.php';
require_once DR.'/system/core/owner.php';
return static function(PDO $db,array $query): array {
    if (($query['download']??null)!=='json') throw new InvalidArgumentException('Invalid export format.');
    $id=mod_astro_calculations__archive_id($query['chart']??null);
    if (!cms_module_owner_session($db)||!Module::enabled('astro-calculations')||!cms_module_installed($db,'astro-calculations'))
        throw new DomainException('Archive unavailable.');
    return cms_transaction($db,static function(PDO $db) use($id): array {
        $owner=cms_owner_row($db);
        if (!$owner) throw new DomainException('Archive unavailable.');
        $row=mod_astro_calculations__archive_read($db,(int)$owner['id'],$id);
        if ($row===null) throw new DomainException('Archive unavailable.');
        return mod_astro_calculations__archive_export($row);
    });
};
