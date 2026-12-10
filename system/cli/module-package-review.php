<?php
// SPDX-License-Identifier: MIT
// Read-only entry to the existing native ZIP review. No installation action.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/core/db-maintenance.php';
require_once DR.'/system/core/module-zip.php';
try {
    if (count($argv)!==2 || !is_string($argv[1]) || $argv[1]==='' || $argv[1][0]!=='/' ||
        realpath($argv[1])!==$argv[1] || !is_file($argv[1]) || !is_readable($argv[1]))
        throw new InvalidArgumentException('A canonical native module ZIP is required.');
    sps_storage_assert_layout();
    $db=cms_db_open_readonly();cms_db_require_version($db);
    $review=cms_rollback_snapshot($db,static function(PDO $db) use($argv): array {
        cms_core_verify_schema($db,CMS_DB_SCHEMA);
        cms_db_integrity($db,true);
        cms_module_installation_packages();
        return cms_module_zip_review($db,$argv[1],cms_module_raw_registry());
    });
    echo json_encode($review,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
