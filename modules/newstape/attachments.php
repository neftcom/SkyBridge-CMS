<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
function sps_news_attachment_paths($value) {
    if (!is_array($value)) return [];
    $paths=[];
    foreach ($value as $path) {
        if (!is_string($path) || !str_starts_with($path,'/files/')) continue;
        $decoded=rawurldecode($path);
        if (preg_match('~[\x00-\x1f\\\\]|/(?:\.|/)|[?#]~',$decoded)) continue;
        $paths[]=implode('/',array_map('rawurlencode',explode('/',$decoded)));
    }
    return array_values(array_unique($paths));
}
function sps_news_attachments_from_row($row) {
    return sps_news_attachment_paths(json_decode(rawurldecode(trim($row[12] ?? '')),true));
}
function sps_news_attachment_column($post,$oldId=null) {
    $paths=sps_news_attachment_paths($post['news_attachments'] ?? []);
    if ($oldId!==null && !array_key_exists('news_media_form',$post) && !array_key_exists('news_attachments',$post)) {
        // A pre-upgrade form did not display attachments and cannot remove them.
        foreach (cms_record_lines(sps_data_root().'/modules/newstape/list.dat',FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $row=explode('^',$line);
            if ($row[0]===$oldId) { $paths=sps_news_attachments_from_row($row); break; }
        }
    }
    return $paths ? rawurlencode(json_encode($paths,JSON_THROW_ON_ERROR)) : '';
}
function sps_news_attachment_links($row) {
    $html='';
    foreach (sps_news_attachments_from_row($row) as $path) {
        $label=htmlspecialchars(rawurldecode(basename($path)),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html.='<p class="link-file"><a href="'.htmlspecialchars($path,ENT_QUOTES,'UTF-8').'" target="_blank" rel="noopener">'.$label.'</a> <span>»</span></p>';
    }
    return $html;
}
function sps_news_cover_info($url) {
    $paths=sps_news_attachment_paths([$url]);
    if (!$paths) return ['',0];
    $root=realpath(sps_media_root());
    require_once dirname(__DIR__,2).'/system/storage/media-aliases.php';
    try {$path=sps_data_path('media/'.sps_media_alias_target(DR,substr(rawurldecode($paths[0]),7)));} catch (Throwable $e) {return ['',0];}
    if (!$root || !$path || !str_starts_with($path,$root.'/') || !cms_record_is_file($path)) return ['',0];
    if (realpath($path)!==$path) return ['',0];
    $type=mime_content_type($path);
    return is_string($type) && str_starts_with($type,'image/')?[$type,cms_record_size($path)]:['',0];
}
