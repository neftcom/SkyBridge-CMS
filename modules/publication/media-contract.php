<?php
require_once dirname(__DIR__,2).'/system/storage/media-access.php';
require_once dirname(__DIR__,2).'/system/content-visibility.php';
require_once dirname(__DIR__).'/site-editor/article.php';
require_once dirname(__DIR__).'/newstape/attachments.php';

// Project the module's actual current data into core-owned file identities.
// Raw source is indexed even when not published; the rendered check can only
// narrow access, e.g. when a conditional HTML list item is hidden.
function cms_material_media_refs(string $module,array $snapshot,bool $rendered): array {
    $id=$snapshot['id'];$row=$snapshot['row'];$records=$snapshot['records'];$site=$snapshot['site'];
    $public=$row!==null&&sps_content_row_public($module,$row);
    $links=[];$html='';
    if ($module==='events') {
        $cfg=$records['cfg_'.$id.'.dat']??null;$body=$records['content_'.$id.'.dat']??null;
        $public=$public&&$cfg!==null&&$body!==null;
        if ($cfg!==null) {
            if ($cfg['format']!=='event') throw new RuntimeException('Invalid event media record.');
            $event=json_decode($cfg['payload'],true,32,JSON_THROW_ON_ERROR)['fields']??null;
            if (!is_array($event)) throw new RuntimeException('Invalid event fields.');
            $links=[$event['link_img']??'',$event['link_file']??'',$event['link_source']??''];
        }
        $html=$body['payload']??'';
        if ($rendered) $html=sps_competence_public_html($html,false,$site);
    } elseif (in_array($module,['newstape','jobs','scientific'],true)) {
        $body=$records['txt-'.$id.'.dat']??null;$public=$public&&$body!==null;
        $cols=match($module) {'newstape'=>[3,4,5,6],'jobs'=>[2,3],default=>[3,4,5]};
        foreach($cols as $column) $links[]=$row[$column]??'';
        if ($module==='newstape'&&$row!==null) $links=array_merge($links,sps_news_attachments_from_row($row));
        if ($body!==null) {
            $article=sps_article_decode($body['payload']);
            $html=$rendered?sps_article_public_view($article,$site,false)['html']:$article['source_html'];
        }
    } elseif ($module==='documents') {
        $links=[$row[2]??''];$html=$records['txt-'.$id.'.dat']['payload']??'';
        if ($rendered) $html=sps_competence_public_html($html,false,$site);
    } elseif ($module==='advantages') $links=[$row[2]??''];
    elseif ($module==='gratitude') $links=[$row[2]??'',$row[3]??''];
    else throw new LogicException('Unknown material media provider.');
    $refs=[];
    $add=static function(string $relative) use(&$refs,$public,$site): void {
        if ($relative==='') return;
        $path=cms_media_url(sps_media_alias_target($site,$relative));
        $refs[$path]=['path'=>$path,'public'=>$public];
    };
    foreach($links as $url) $add(sps_media_ref_path($url,$site));
    foreach(sps_media_html_paths($html,$site) as $relative) $add($relative);
    return $refs;
}
