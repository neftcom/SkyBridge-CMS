<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
require_once dirname(__DIR__,2).'/system/storage/image-variants.php';
require_once dirname(__DIR__,2).'/system/site-profile.php';
require_once dirname(__DIR__,2).'/system/public-media.php';
require_once dirname(__DIR__,2).'/system/core/locale.php';
// Topics are presentation data, independent of the public URL and the legacy RSS columns.
function sps_job_topics(): array {
    return [
        'mines'=>['label'=>'Рудники и шахты','image'=>''],
        'shafts'=>['label'=>'Стволы и подземные сооружения','image'=>''],
        'quarries'=>['label'=>'Карьеры','image'=>''],
        'tailings'=>['label'=>'Хвостохранилища','image'=>''],
        'industry'=>['label'=>'Промышленные предприятия','image'=>''],
        'inspections'=>['label'=>'Обследования и мониторинг','image'=>''],
        'other'=>['label'=>'Прочие инженерные работы','image'=>''],
    ];
}
function sps_job_topic_valid($value): bool {
    return is_string($value) && isset(sps_job_topics()[$value]);
}
function sps_job_topic_rules(): array {
    return [
        'tailings'=>'хвостохранилищ|хвостовое\s+хозяйство',
        'shafts'=>'ствол[а-яё]*|коп[её]р|под[ъь]?емных\s+машин|надшахтн',
        'quarries'=>'карьер|открытых\s+горных\s+работ',
        'inspections'=>'обследован|мониторинг|неразрушающ[а-яё]*\s+контрол',
        'mines'=>'рудник|шахт|сдвижени[а-яё]*\s+горных\s+пород|горных\s+выработ',
        'industry'=>'промышленн[а-яё]*\s+предприяти|завод|обогатительн[а-яё]*\s+фабрик',
    ];
}
function sps_job_topic(array $row): string {
    $saved=is_string($row[9] ?? null)?trim($row[9]):'';
    if (sps_job_topic_valid($saved)) return $saved;
    // Legacy hosting data can be displayed without replacing its list.dat.
    // Specific objects take precedence over a general mention of a mine or plant.
    $title=trim(preg_replace('/[\s\p{Z}]+/u',' ',html_entity_decode(strip_tags($row[1] ?? ''),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?? '');
    foreach (sps_job_topic_rules() as $key=>$pattern) if (preg_match('~'.$pattern.'~iu',$title)) return $key;
    return 'other';
}
function sps_job_topic_input($value,array $fallback=[]): string {
    if ($value===null) return sps_job_topic($fallback);
    if (!sps_job_topic_valid($value)) throw new InvalidArgumentException('Выберите тематику работы.');
    return $value;
}
function sps_job_photo_blank($value): bool {
    return is_string($value) && trim($value)==='';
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
    return ['url'=>'','illustration'=>false];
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
    if (!cms_record_is_file($file) || is_link($file)) return ['',''];
    $type=mime_content_type($file);
    return is_string($type) && str_starts_with($type,'image/')?[(string)cms_record_size($file),$type]:['',''];
}
function sps_job_editor_fields(array $row=[]): string {
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $topics=sps_job_topics();$topic=sps_job_topic($row);$photo=trim($row[3] ?? '');
    $photo=sps_job_photo_blank($photo)?'':html_entity_decode($photo,ENT_QUOTES|ENT_HTML5,'UTF-8');
    $picture=$topics[$topic]['image'];
    $previewNote='Фотография не выбрана';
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
        .'<tr><td>Фотография объекта:</td><td><input type="text" name="link_prev" id="inputimg" value="'.$h($photo).'" placeholder="Необязательная фотография">'
        .'<button type="button" id="job-photo-pick">Выбрать файл</button> <button type="button" id="job-photo-default">Убрать фотографию</button></td></tr>'
        .'<tr><td>Предпросмотр:</td><td><img id="job-photo-preview"'.($picture!==''?' src="'.$h($picture).'"':' hidden').' alt="" style="width:360px;max-width:100%;aspect-ratio:16/9;object-fit:contain">'
        .'<p id="job-photo-note" role="status">'.$h($previewNote).'</p><script type="module" src="/modules/jobs/topics-form.js?v=20261128-1"></script></td></tr>';
}
function sps_job_archive_url(string $base,string $topic='',int $number=1): string {
    $query=[];
    if ($topic!=='') $query['topic']=$topic;
    if ($number>1) $query['archive-page']=$number;
    return $base.($query?'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986):'');
}
function sps_job_cards(array $rows,string $base): string {
    $html='';
    foreach ($rows as $row) {
        $path=sps_module_data('jobs').'/txt-'.$row[0].'.dat';
        if (!cms_record_is_file($path)) continue;
        $photo=sps_job_picture($row);
        $summary=sps_article_teaser(sps_article_read($path));
        $href=$base.'?id-jobs='.rawurlencode($row[0]);
        $html.='<li><a class="sps-job-card" href="'.cms_h($href).'">'
            .($photo['url']!==''?'<span class="sps-job-thumb"><img loading="lazy" decoding="async" src="'.cms_h(sps_image_variant_url($photo['url'],'thumb')).'" alt=""></span>':'')
            .'<span class="sps-job-card-copy"><strong>'.cms_h(sps_text($row[1])).'</strong>'
            .($summary!==''?'<span class="sps-job-summary">'.cms_h($summary).'</span>':'')
            .'<span class="sps-job-more">Подробнее →</span></span></a></li>';
    }
    return $html?'<ul class="sps-archive sps-job-cards">'.$html.'</ul>':'<p>Работы по выбранной тематике пока не опубликованы.</p>';
}
