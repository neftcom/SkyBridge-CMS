<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/content-language.php';
$n=0;
function lang_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Localization check '.($n+1));++$n;}
$source=['locale'=>'en','title'=>'Source','summary'=>'Summary','body'=>'<p>Text</p>'];
$row=$source+['translation_locale'=>'de','translation_title'=>'Titel','translation_summary'=>'','translation_body'=>'<p>Deutsch</p>'];
$view=cms_content_localize_row($row);
lang_check($view['title']==='Titel'&&$view['title_locale']==='de');
lang_check($view['summary']==='Summary'&&$view['summary_locale']==='en');
lang_check($view['body']==='<p>Deutsch</p>'&&$view['body_locale']==='de');
lang_check($view['locale']==='en'&&!isset($view['translation_title'],$view['translation_locale']));
$view=cms_content_localize_row($source);
lang_check($view['title']==='Source'&&$view['title_locale']==='en');
$view=cms_content_localize_row(['locale'=>'fr','title'=>'Titre','translation_locale'=>null,'translation_title'=>null]);
lang_check($view['title']==='Titre'&&$view['title_locale']==='fr'&&!array_key_exists('body',$view));
lang_check(!str_contains(cms_content_translation_columns(false),'tr.body')&&str_contains(cms_content_translation_columns(true),'tr.body'));
echo "PASS: $n content language projection checks.\n";
