<?php
if (!defined('DR')) {http_response_code(403);exit;}
$page->headhtml.='<link rel="alternate" type="application/rss+xml" title="Новости" href="/news-rss.xml">';
return null;
