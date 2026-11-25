<?php
if (!defined('DR')) {http_response_code(403);exit;}
require_once DR.'/modules/sps-expert/sections.php';
if ($MODULE_URI!=='/') {http_response_code(404);require DR.'/templates/404.html';exit;}
$reviews=sps_site_reviews();
return $reviews!==''?'<div class="sps-reviews-archive">'.$reviews.'</div>':'<p>Отзывы заказчиков пока не опубликованы.</p>';
