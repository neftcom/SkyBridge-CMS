<?php
require_once dirname(__DIR__).'/error.php';
$lang=cms_error_locale($_GET['lang']??null,$_COOKIE['cms_lang']??null,null,$_SERVER['HTTP_ACCEPT_LANGUAGE']??null);
$title=htmlspecialchars(cms_dictionary_lookup(cms_core_dictionary(),'panel_open',$lang),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
?><!doctype html><html lang="<?=$lang?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=$title?></title></head><body><p><a href="/vid/?lang=<?=$lang?>"><?=$title?></a></p></body></html>
