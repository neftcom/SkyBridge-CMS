<?php
require_once dirname(__DIR__).'/newstape/related.php';
require_once dirname(__DIR__).'/newstape/storage.php';

function sps_digest_defaults() {
    return ['sources'=>['https://www.mdpi.com/rss/journal/geotechnics','https://www.mdpi.com/rss/journal/buildings'],
        'topics'=>['ai-geomechanics'=>['name'=>'ИИ в геомеханике','criteria'=>'Применение ИИ и машинного обучения для геомеханических моделей, прогноза деформаций и мониторинга массива.'],
                   'ai-design'=>['name'=>'ИИ в проектировании','criteria'=>'Применение ИИ при инженерном проектировании, расчетах, работе с BIM и выборе проектных решений.']],
        'items'=>[]];
}
function sps_digest_dir() {return sps_data_root().'/modules/news-digest';}
function sps_digest_read() {
    $file=sps_digest_dir().'/catalog.dat';
    return is_file($file)?json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR):sps_digest_defaults();
}
function sps_digest_prepare() {
    $dir=sps_digest_dir();
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Не удалось создать каталог подбора.');
    return $dir;
}
function sps_digest_change($change) {
    $dir=sps_digest_prepare();
    $lock=fopen($dir.'/write.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Каталог подбора занят.');
    try {
        $data=sps_digest_read();$result=$change($data);
        sps_news_atomic($dir.'/catalog.dat',json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR));
        return $result;
    } finally {flock($lock,LOCK_UN);fclose($lock);}
}
function sps_digest_text($value,$length) {
    $text=trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($value),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?? '');
    preg_match('/^.{0,'.$length.'}/us',$text,$m);
    return $m[0] ?? '';
}
function sps_digest_import($entries) {
    return sps_digest_change(static function (&$data) use($entries) {
        $new=0;
        foreach ($entries as $entry) {
            $id=hash('sha256',$entry['url']); if(isset($data['items'][$id])) continue;
            $data['items'][$id]=$entry+['added'=>time(),'published'=>[],'dismissed'=>false,'review'=>null,'edited'=>0];++$new;
        }
        return $new;
    });
}
function sps_digest_catalogs($state) {
    $catalogs=[];
    foreach ($state['topics'] as $id=>$topic) {
        foreach ($state['items'] as $key=>$item) if (in_array($id,$item['published'],true)) $catalogs[$id][$key]=$item;
        if(isset($catalogs[$id])) uasort($catalogs[$id],static fn($a,$b)=>$b['edited']<=>$a['edited']);
    }
    return $catalogs;
}
function sps_digest_catalog_html($page,$topic,$state) {
    $groups=sps_digest_catalogs($state); $base='/'.rawurlencode($page).'/topics';
    if (!$groups || ($topic!==null && !isset($groups[$topic]))) return null;
    $h='sps_news_h';
    if ($topic===null) {
        $html='<h2>Каталоги по темам</h2><ul>';
        foreach($groups as $id=>$items) $html.='<li><a href="'.$base.'/'.$id.'">'.$h($state['topics'][$id]['name']).'</a> ('.count($items).')</li>';
        return $html.'</ul>';
    }
    $html='<p><a href="'.$base.'">Все темы</a></p><h2>'.$h($state['topics'][$topic]['name']).'</h2>';
    foreach ($groups[$topic] as $item) {
        $html.='<article><h3><a href="'.$h($item['url']).'">'.$h($item['title']).'</a></h3><small>'.$h(parse_url($item['url'],PHP_URL_HOST)).($item['date']?' · '.$h($item['date']):'').'</small>';
        if (!empty($item['note'])) $html.='<p>'.$h($item['note']).'</p>';
        $html.='</article>';
    }
    return $html;
}
