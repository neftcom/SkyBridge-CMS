<?php
if (!defined('DR')) {http_response_code(403);exit;}
// Generic settings only; no deployment-owned address, images or verification tokens.
foreach (['metaY','linkFavicon1','linkFavicon2','linkLogo','headerBanner','titrBanner','txtBtn','imgBanner1','imgBanner2',
    'address','numberPhone','emailAddress','mapsAPI','txtBtn2','blockUp','blockDown'] as $field)
    if (!isset($Config->$field)) $Config->$field='';
