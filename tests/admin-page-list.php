<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/admin-page-list.php';
$n=0;
function pages_check($ok,$label) {global $n;if (!$ok) throw new LogicException($label);++$n;}
$page=(object)['id'=>'contacts','name'=>'Контакты &amp; адрес','title'=>'Техническая служба','keywords'=>'телефон','description'=>'Горные сооружения'];
foreach (['контАКТЫ','& адрес','техническая','телефон','горные','CONTACTS',''] as $query)
    pages_check(sps_admin_page_match($page,$query),'matching field');
foreach (['несуществующее','.*','<script>'] as $query) pages_check(!sps_admin_page_match($page,$query),'literal query');
foreach ([null,[],"\xff","a\nb"] as $query) pages_check(sps_admin_page_query($query)==='','bad query');
pages_check(sps_admin_page_query(' Контакты ')==='Контакты','trim');
$items=range(1,151);
$view=sps_admin_page_slice($items,2);
pages_check($view['page']===2&&$view['pages']===4&&$view['count']===151&&$view['items']===range(51,100),'ordinary page');
$view=sps_admin_page_slice($items,99);
pages_check($view['page']===4&&$view['items']===[151],'last page');
foreach ([0,-1,[],'1.2','bad'] as $bad) pages_check(sps_admin_page_slice($items,$bad)['page']===1,'invalid page fallback');
pages_check(sps_admin_page_slice([],1)===['page'=>1,'pages'=>1,'count'=>0,'items'=>[]],'empty view');
$url=sps_admin_page_list_url('А & Б',3);
parse_str(parse_url($url,PHP_URL_QUERY),$params);
pages_check($params===['q'=>'А & Б','nom_page'=>'3'],'preserved search');
pages_check(sps_admin_page_list_url()==='pages.php#page-visibility','clean default URL');
echo "PASS: $n page search and pagination checks.\n";
