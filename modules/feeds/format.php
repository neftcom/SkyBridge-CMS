<?php
// Protocol-only checks. Authorization, identity, addresses and attachment
// permissions remain with the shared core projection; no storage is read here.
function mod_feeds__string($value): string {
    if (!is_string($value)||!preg_match('//u',$value)) throw new UnexpectedValueException('Invalid feed text.');
    return $value;
}
function mod_feeds__url($value): string {
    $value=mod_feeds__string($value);
    $p=parse_url($value);
    if (!is_array($p)||!in_array($p['scheme']??'',['http','https'],true)||empty($p['host'])||
        isset($p['user'])||isset($p['pass'])||preg_match('/[\x00-\x20\x7f]/',$value)||!filter_var($value,FILTER_VALIDATE_URL))
        throw new UnexpectedValueException('Invalid feed URL.');
    return $value;
}
function mod_feeds__header(array $model): array {
    $title=mod_feeds__string($model['title']??null);
    if (trim($title)===''||!cms_locale_code($model['locale']??null)||!is_iterable($model['items']??null))
        throw new UnexpectedValueException('Invalid feed header.');
    return ['title'=>$title,'description'=>mod_feeds__string($model['description']??''),
        'home'=>mod_feeds__url($model['home']??null),'url'=>mod_feeds__url($model['url']??null),'locale'=>$model['locale']];
}
function mod_feeds__item(array $row): array {
    $id=mod_feeds__string($row['id']??null);
    $title=mod_feeds__string($row['title']??null);
    $summary=mod_feeds__string($row['summary']??null);
    $full=array_key_exists('text',$row);
    $text=$full?mod_feeds__string($row['text']):$summary;
    $language=$row['language']??null;
    $summaryLanguage=$row['summary_language']??null;
    $titleLanguage=$row['title_language']??null;
    if (trim($id)===''||!is_int($row['published']??null)||!is_int($row['modified']??null)||
        ($language!==null&&!cms_locale_code($language))||
        ($summaryLanguage!==null&&!cms_locale_code($summaryLanguage))||
        ($titleLanguage!==null&&!cms_locale_code($titleLanguage))||
        (array_key_exists('attachments',$row)&&!is_array($row['attachments'])))
        throw new UnexpectedValueException('Invalid feed item.');
    // An empty full-text projection must not hide an available summary
    // or inherit its missing body's language. Use the actual field locale.
    if ($full&&$text===''&&$summary!=='') {$text=$summary;$language=$summaryLanguage;$full=false;}
    if ($text==='') $language=$titleLanguage;
    return ['id'=>$id,'title'=>$title,'url'=>mod_feeds__url($row['url']??null),
        'text'=>$text,'summary'=>$full?$summary:'','language'=>$language,'title_language'=>$titleLanguage,
        'summary_language'=>$full&&$summary!==''?$summaryLanguage:null,
        'published'=>$row['published'],'modified'=>$row['modified'],
        'attachments'=>cms_content_feed_item_attachments($row)];
}
