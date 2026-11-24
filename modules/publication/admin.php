<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

if (($status ?? '') !== 'admin') exit;
require_once __DIR__.'/catalog.php';
echo '<div class="header"><h1>Ленты публикаций</h1></div><div class="content">';
foreach (sps_feed_modules() as $key=>$module) {
    $cfg=sps_module_feed_config($module);
    echo '<p>'.htmlspecialchars($cfg['title']).' · <a href="/'.$key.'-rss.xml">RSS</a> · <a href="/'.$key.'-feed.json">JSON</a> · <a href="module.php?module='.$module.'&amp;act=cfg">Настройки</a></p>';
}
echo '</div>';
