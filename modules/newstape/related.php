<?php
function sps_news_h($value) {
    return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
function sps_news_web_url($value) {
    if (!is_string($value)) return '';
    $url=trim($value);
    if ($url==='' || preg_match('~[\x00-\x20\x7f\\\\<>"\x27]~',$url)) return '';
    $parts=parse_url($url);
    if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''),['https','http'],true)
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) return '';
    return $url;
}
function sps_news_ref($fields) {
    return ($fields[14] ?? '') ?: hash('sha256','legacy:'.$fields[0]);
}
function sps_news_index($lines) {
    $index=[];
    foreach ($lines as $line) {
        $r=explode('^',rtrim($line,"\r\n"));
        if (!System::validPath($r[0])) continue;
        $index[sps_news_ref($r)]=['id'=>$r[0],'title'=>html_entity_decode($r[1] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8'),'date'=>$r[2] ?? ''];
    }
    return $index;
}
function sps_news_related($fields) {
    return json_decode(rawurldecode($fields[13] ?? ''),true) ?: [];
}
function sps_news_related_entries($items,$index,$self) {
    $out=[];
    foreach($items as $item) {
        if (!is_array($item)) continue;
        if (isset($item['ref']) && is_string($item['ref'])) {
            $ref=$item['ref'];
            if ($ref!==$self && isset($index[$ref])) $out['i'.$ref]=['ref'=>$ref];
        } else {
            $url=sps_news_web_url($item['url'] ?? null);
            if ($url && !isset($out['e'.$url])) $out['e'.$url]=['url'=>$url,'title'=>trim(is_string($item['title'] ?? null)?$item['title']:'') ?: parse_url($url,PHP_URL_HOST)];
        }
    }
    return array_values($out);
}
function sps_news_related_html($fields,$index,$pageId) {
    require_once dirname(__DIR__,2).'/system/page-routes.php';
    $items=sps_news_related_entries(sps_news_related($fields),$index,sps_news_ref($fields));
    if (!$items) return '';
    $html='<aside class="news-related"><h3>Читайте также</h3><ul>';
    foreach ($items as $item) {
        if (isset($item['ref'])) {
            $target=$index[$item['ref']]; $title=$target['title'];
            $url=sps_site_page_path($pageId).'?id-news='.rawurlencode($target['id']); $site='';
        } else {
            $url=$item['url']; $title=$item['title']; $site=' <small>'.sps_news_h(parse_url($url,PHP_URL_HOST)).'</small>';
        }
        $html.='<li><a href="'.sps_news_h($url).'">'.sps_news_h($title).'</a>'.$site.'</li>';
    }
    return $html.'</ul></aside>';
}
function sps_news_related_form($fields=[]) {
    $index=sps_news_index(cms_record_lines(sps_data_root().'/modules/newstape/list.dat',FILE_IGNORE_NEW_LINES) ?: []);
    $self=$fields?sps_news_ref($fields):'';
    $selected=sps_news_related_entries(sps_news_related($fields),$index,$self);
    foreach ($selected as &$item) if(isset($item['ref'])) $item['title']=$index[$item['ref']]['title'];
    unset($item);
    ob_start(); ?>
    <tr><td>Читайте также</td><td><div id="news-related" data-self="<?=sps_news_h($self)?>">
    <input type="hidden" disabled name="related_json" value="<?=sps_news_h(json_encode($selected,JSON_UNESCAPED_UNICODE))?>">
    <label>Искать в <select data-scope><option value="site">Новостях сайта</option><option value="external">Внешних новостях из каталогов</option></select></label>
    <label>Найти новость <input type="search" data-search placeholder="Заголовок или слова из текста"></label>
    <div data-results></div>
    <details><summary>Добавить внешнюю новость</summary>
      <label>Заголовок <input type="text" data-title></label>
      <label>Адрес <input type="text" inputmode="url" data-url placeholder="https://"></label>
      <button type="button" data-add>Добавить ссылку</button>
    </details>
    <ol data-selected></ol><span role="status"></span></div>
    <script src="/modules/newstape/related.js" defer></script></td></tr>
    <?php return ob_get_clean();
}
