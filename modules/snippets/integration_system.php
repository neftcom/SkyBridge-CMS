<?php
if (!defined('DR')) {http_response_code(403);exit;}
require_once __DIR__.'/records.php';
// The public layout and its two resource buttons use this single catalog.
try {$Snippet=sps_snippet_values(sps_snippet_read());}
catch (Throwable $error) {
    error_log('SPS: fragment catalog could not be read');
    $Snippet=new stdClass();
}
