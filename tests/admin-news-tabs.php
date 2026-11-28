<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/admin-news-tabs.php';
$n=0;
function tabs_check($ok,$msg) {global $n;if (!$ok) throw new LogicException($msg);++$n;}
$labels=['pending'=>'Входящие','ready'=>'На согласовании','transferred'=>'Передано в конструктор','dismissed'=>'Отложенные','excluded'=>'Исключённые'];
[$base,$active]=sps_admin_news_tabs(true,'newstape','index');
tabs_check(array_keys($base)===['list','add','digest-pending','digest-ready','digest-transferred','digest-dismissed','digest-excluded'],'single row of seven tabs');
tabs_check($active==='list'&&$base['list'][1]==='core.php?view=content_records'&&$base['add'][1]==='core.php?view=content_types','constructor navigation');
tabs_check(sps_admin_news_tabs(true,'newstape','add_block')[1]==='add','add news');
foreach ($labels as $key=>$label) {
    [$tabs,$active]=sps_admin_news_tabs(true,'news-digest','index',$key);
    tabs_check($tabs===$base,'stable common navigation');
    tabs_check($active==='digest-'.$key,'active state');
    tabs_check($tabs[$active]===[$label,'module.php?module=news-digest&filter='.$key],'state link');
    tabs_check(sps_admin_digest_url($key)===$tabs[$active][1],'redirect preserves filter');
}
foreach ([null,[],42,'','unknown','<script>'] as $invalid) {
    tabs_check(sps_admin_digest_filter($invalid)==='ready','default state');
    tabs_check(sps_admin_news_tabs(true,'news-digest','index',$invalid)[1]==='digest-ready','default active tab');
}
[$disabled,$active]=sps_admin_news_tabs(false,'newstape','index');
tabs_check(array_keys($disabled)===['list','add'] && $active==='list','disabled digest absent');
echo "PASS: $n news navigation and filter checks.\n";
