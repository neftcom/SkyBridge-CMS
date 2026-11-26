<?php
// Compatibility for a contact template not yet replaced during deployment.
// There is no separate requisites document anymore.
if (!defined('DR')) {http_response_code(404);exit;}
header('Location: '.sps_site_page_path($page->id).'#requisites',true,301);
