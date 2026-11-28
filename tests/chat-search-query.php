<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/ai-chat/search.php';
$n=0;
foreach(['text','  exact  ','%_','Привет','💬',"x' OR 1=1 --"] as $term) {
    if (cms_chat_search_term($term)!==trim($term)) throw new LogicException('Search text altered.');
    ++$n;
}
foreach([null,[],1,'', " \t ", "\x00","\xff"] as $term) {
    try {cms_chat_search_term($term);throw new LogicException('Invalid term accepted.');}
    catch(InvalidArgumentException $e){++$n;}
}
echo json_encode(['checks'=>$n,'sql'=>cms_chat_search_sql()],JSON_THROW_ON_ERROR);
