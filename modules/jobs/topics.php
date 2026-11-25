<?php
// Topics are presentation data, independent of the public URL and the legacy RSS columns.
function sps_job_topics(): array {
    $dir='/templates/sps-expert/assets/images/';
    return [
        'mines'=>['label'=>'Рудники и шахты','image'=>$dir.'jobs/mines.webp'],
        'shafts'=>['label'=>'Стволы и подземные сооружения','image'=>$dir.'jobs/shafts.webp'],
        'quarries'=>['label'=>'Карьеры','image'=>$dir.'quarry.webp'],
        'tailings'=>['label'=>'Хвостохранилища','image'=>$dir.'jobs/tailings.webp'],
        'industry'=>['label'=>'Промышленные предприятия','image'=>$dir.'jobs/industry.webp'],
        'inspections'=>['label'=>'Обследования и мониторинг','image'=>$dir.'ultrasonic-testing.webp'],
        'other'=>['label'=>'Прочие инженерные работы','image'=>$dir.'jobs/other.webp'],
    ];
}
function sps_job_topic_valid($value): bool {
    return is_string($value) && isset(sps_job_topics()[$value]);
}
function sps_job_topic(array $row): string {
    $saved=is_string($row[9] ?? null)?trim($row[9]):'';
    if (sps_job_topic_valid($saved)) return $saved;
    // Legacy hosting data can be displayed without replacing its list.dat.
    // Specific objects take precedence over a general mention of a mine or plant.
    $title=html_entity_decode(strip_tags($row[1] ?? ''),ENT_QUOTES|ENT_HTML5,'UTF-8');
    foreach ([
        'tailings'=>'хвостохранилищ|хвостовое\s+хозяйство',
        'shafts'=>'ствол[а-яё]*|коп[её]р|под[ъь]?емных\s+машин|надшахтн',
        'quarries'=>'карьер|открытых\s+горных\s+работ',
        'inspections'=>'обследован|мониторинг|неразрушающ[а-яё]*\s+контрол',
        'mines'=>'рудник|шахт|сдвижени[а-яё]*\s+горных\s+пород|горных\s+выработ',
        'industry'=>'промышленн[а-яё]*\s+предприяти|завод|обогатительн[а-яё]*\s+фабрик',
    ] as $key=>$pattern) if (preg_match('~'.$pattern.'~iu',$title)) return $key;
    return 'other';
}
function sps_job_topic_input($value,array $fallback=[]): string {
    if ($value===null) return sps_job_topic($fallback);
    if (!sps_job_topic_valid($value)) throw new InvalidArgumentException('Выберите тематику работы.');
    return $value;
}
function sps_job_photo_blank($value): bool {
    return is_string($value) && in_array(trim($value),['','/modules/jobs/default.jpg'],true);
}
function sps_job_picture(array $row): array {
    $raw=trim($row[3] ?? '');
    if (!sps_job_photo_blank($raw)) {
        $url=sps_site_file_url($raw);
        if ($url!=='') {
            $ext=strtolower(pathinfo(parse_url($url,PHP_URL_PATH) ?? '',PATHINFO_EXTENSION));
            if (in_array($ext,['jpg','jpeg','png','webp','gif'],true)) return ['url'=>$url,'illustration'=>false];
        }
    }
    return ['url'=>sps_job_topics()[sps_job_topic($row)]['image'],'illustration'=>true];
}
function sps_job_photo_field($value): string {
    if (!is_string($value)) throw new InvalidArgumentException('Некорректный адрес фотографии.');
    $url=trim(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if (sps_job_photo_blank($url)) return '';
    if (preg_match('~[\x00-\x1f\x7f"<>\\\\^]~',$url)) throw new InvalidArgumentException('Некорректный адрес фотографии.');
    if (str_starts_with($url,'files/')) $url='/'.$url;
    if (str_starts_with($url,'/files/')) {
        require_once dirname(__DIR__,2).'/system/public-media.php';
        $url=sps_public_media_file($url,['jpg','jpeg','png','webp','gif'],true);
    } else {
        $parts=parse_url($url);
        if (!$parts || isset($parts['user']) || isset($parts['pass']) || !filter_var($url,FILTER_VALIDATE_URL)
            || !in_array(strtolower($parts['scheme'] ?? ''),['http','https'],true)) $url='';
    }
    if ($url==='' || !in_array(strtolower(pathinfo(parse_url($url,PHP_URL_PATH) ?? '',PATHINFO_EXTENSION)),
        ['jpg','jpeg','png','webp','gif'],true)) throw new InvalidArgumentException('Выберите существующее изображение или корректный адрес фотографии.');
    return htmlspecialchars($url,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
function sps_job_photo_meta(string $photo): array {
    if (!str_starts_with($photo,'/files/')) return ['',''];
    $file=sps_data_path('media/'.rawurldecode(substr($photo,7)));
    if (!is_file($file) || is_link($file)) return ['',''];
    $type=mime_content_type($file);
    return is_string($type) && str_starts_with($type,'image/')?[(string)filesize($file),$type]:['',''];
}
function sps_job_editor_fields(array $row=[]): string {
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $topics=sps_job_topics();$topic=sps_job_topic($row);$photo=trim($row[3] ?? '');
    $photo=sps_job_photo_blank($photo)?'':html_entity_decode($photo,ENT_QUOTES|ENT_HTML5,'UTF-8');
    $picture=$topics[$topic]['image'];
    $previewNote='Тематическая иллюстрация';
    if ($photo!=='' && str_starts_with($photo,'/files/')) {
        $picture='/vid/media-preview.php?path='.rawurlencode($photo);
        $previewNote='Фотография объекта';
    } elseif ($photo!=='' && filter_var($photo,FILTER_VALIDATE_URL) && in_array(parse_url($photo,PHP_URL_SCHEME),['https','http'],true)
        && parse_url($photo,PHP_URL_USER)===null && parse_url($photo,PHP_URL_PASS)===null) {
        $picture=$photo;$previewNote='Фотография объекта';
    }
    $options='';
    foreach ($topics as $id=>$entry) $options.='<option value="'.$h($id).'" data-image="'.$h($entry['image']).'"'
        .($id===$topic?' selected':'').'>'.$h($entry['label']).'</option>';
    return '<tr><td>Тематика работы:</td><td><select name="job_topic" id="job-topic" required>'.$options.'</select></td></tr>'
        .'<tr><td>Фотография объекта:</td><td><input type="text" name="link_prev" id="inputimg" value="'.$h($photo).'" placeholder="Тематическая иллюстрация автоматически">'
        .'<button type="button" id="job-photo-pick">Выбрать файл</button> <button type="button" id="job-photo-default">Использовать иллюстрацию</button></td></tr>'
        .'<tr><td>Предпросмотр:</td><td><img id="job-photo-preview" src="'.$h($picture).'" alt="" style="width:360px;max-width:100%;aspect-ratio:16/9;object-fit:contain">'
        .'<p id="job-photo-note" role="status">'.$h($previewNote).'</p><script type="module" src="/modules/jobs/topics-form.js"></script></td></tr>';
}
function sps_job_archive_url(string $base,string $topic='',int $number=1): string {
    $query=[];
    if ($topic!=='') $query['topic']=$topic;
    if ($number>1) $query['archive-page']=$number;
    return $base.($query?'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986):'');
}
function sps_job_filters(string $base,string $active=''): string {
    $html='<nav class="sps-filter sps-job-filters" aria-label="Тематики выполненных работ">';
    foreach ([''=>['label'=>'Все']]+sps_job_topics() as $id=>$entry)
        $html.='<a href="'.sps_site_h(sps_job_archive_url($base,$id)).'"'
            .($id===$active?' aria-current="page"':'').'>'.sps_site_h($entry['label']).'</a>';
    return $html.'</nav>';
}
function sps_job_cards(array $rows,string $base): string {
    $html='';
    foreach ($rows as $row) {
        $path=sps_module_data('jobs').'/txt-'.$row[0].'.dat';
        if (!is_file($path)) continue;
        $topic=sps_job_topics()[sps_job_topic($row)];$photo=sps_job_picture($row);
        $summary=sps_article_teaser(sps_article_read($path));
        $href=$base.'?id-jobs='.rawurlencode($row[0]);
        $html.='<li><a class="sps-job-card" href="'.sps_site_h($href).'">'
            .'<span class="sps-job-thumb"><img loading="lazy" src="'.sps_site_h($photo['url']).'" alt="">'
            .($photo['illustration']?'<small>Тематическая иллюстрация</small>':'').'</span>'
            .'<span class="sps-job-card-copy"><strong>'.sps_site_h(sps_text($row[1])).'</strong>'
            .'<span class="sps-job-topic">'.sps_site_h($topic['label']).'</span>'
            .($summary!==''?'<span class="sps-job-summary">'.sps_site_h($summary).'</span>':'')
            .'<span class="sps-job-more">Подробнее →</span></span></a></li>';
    }
    return $html?'<ul class="sps-archive sps-job-cards">'.$html.'</ul>':'<p>Работы по выбранной тематике пока не опубликованы.</p>';
}
