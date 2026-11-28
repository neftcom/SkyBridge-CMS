<?php
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/component-format.php';
require_once dirname(__DIR__).'/publication-links.php';

function cms_component_fields(PDO $db,string $type): array {
    $out=[
        '@title'=>['field_type'=>'text','title'=>cms_t('title')],
        '@summary'=>['field_type'=>'textarea','title'=>cms_t('description')],
        '@body'=>['field_type'=>'html','title'=>cms_t('body')]
    ];
    foreach(cms_content_fields($db,$type) as $key=>$f) if ((int)$f['public']&&!(int)$f['archived']) {
        $out[$key]=['field_type'=>$f['field_type'],'title'=>cms_text_version($f['title'],$f['title_i18n'],cms_locale(),4096)];
    }
    return $out;
}
function cms_component_decode(string $json): array {
    return cms_component_layout(json_decode($json,true,16,JSON_THROW_ON_ERROR));
}
function cms_component_save(PDO $db,array $post): array {
    $id=cms_content_id($post['entry_id']??null);
    $rev=cms_content_revision($post['revision']??null,1);$schema=cms_content_revision($post['type_revision']??null,1);
    $raw=$post['component_json']??null;
    if (!is_string($raw)||strlen($raw)>4000000) throw new InvalidArgumentException('Invalid component data.');
    $input=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    return cms_transaction($db,static function(PDO $db) use($id,$rev,$schema,$input) {
        $entry=cms_content_entry($db,$id);
        if (!$entry||(int)$entry['revision']!==$rev) throw new DomainException('Content changed. Reopen component.');
        $type=cms_content_type($db,$entry['type_key']);
        if (!$type||(int)$type['revision']!==$schema) throw new DomainException('Content definition changed.');
        $layout=cms_component_layout($input,array_map(static fn($f)=>$f['field_type'],cms_component_fields($db,$entry['type_key'])));
        return cms_component_save_inside($db,$entry,$rev,$layout);
    });
}
function cms_component_save_inside(PDO $db,array $entry,int $rev,array $layout): array {
    if (!$db->inTransaction()) throw new LogicException('Component transaction required.');
    $id=$entry['entry_id'];
    $json=$layout['elements']?json_encode($layout,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE):'{}';
    if ($json!==$entry['component_json']) {
        if (cms_query($db,'UPDATE core_content_entries SET component_json=?,updated_at=?,revision=revision+1 WHERE entry_id=? AND revision=?',
            [$json,time(),$id,$rev])->rowCount()!==1) throw new DomainException('Content changed.');
        cms_content_history_append($db,$id);
    }
    return ['entry_id'=>$id,'ctype'=>$entry['type_key']];
}
function cms_component_library(PDO $db,array $query): array {
    $q=cms_plain_text($query['q']??'',4096,true);
    $number=cms_content_revision($query['p']??1,1);$size=30;
    $from=" FROM core_content_entries e WHERE e.component_json<>'{}' AND (instr(lower(e.title),lower(?))>0 OR instr(e.entry_id,?)>0 OR EXISTS(SELECT 1 FROM core_content_translations tr WHERE tr.entry_id=e.entry_id AND instr(lower(tr.title),lower(?))>0))";
    $args=[$q,$q,$q];$total=(int)cms_query($db,'SELECT count(*)'.$from,$args)->fetchColumn();
    $pages=max(1,(int)ceil($total/$size));$number=min($number,$pages);
    $items=cms_query($db,"SELECT e.entry_id,e.type_key,e.title,e.state,e.revision,(SELECT count(*) FROM core_page_blocks b WHERE b.module_id='@content' AND json_extract(b.config_json,'$.view')='component' AND json_extract(b.config_json,'$.entry')=e.entry_id) AS placements".$from.' ORDER BY e.title COLLATE NOCASE,e.entry_id LIMIT ? OFFSET ?',[...$args,$size,($number-1)*$size])->fetchAll();
    return compact('q','items','number','pages','total');
}
function cms_component_place(PDO $db,array $post): int {
    if (($post['complete']??null)!=='1') throw new InvalidArgumentException('Incomplete component placement.');
    $id=cms_content_id($post['entry_id']??null);$rev=cms_content_revision($post['revision']??null,1);
    $uid=$post['page_uid']??null;
    if (!is_string($uid)||!preg_match('/^[a-f0-9]{32}$/D',$uid)) throw new InvalidArgumentException('Invalid page.');
    return cms_transaction($db,static function(PDO $db) use($id,$rev,$uid,$post) {
        $entry=cms_content_entry($db,$id);
        if (!$entry||(int)$entry['revision']!==$rev||!cms_component_decode($entry['component_json'])['elements'])
            throw new DomainException('Component changed. Reopen library.');
        $position=(int)cms_query($db,'SELECT coalesce(max(position)+1,0) FROM core_page_blocks WHERE page_uid=?',[$uid])->fetchColumn();
        return cms_block_save_inside($db,['page_uid'=>$uid,'module_id'=>'@content','position'=>$position,'enabled'=>1,
            'config'=>['view'=>'component','type'=>$entry['type_key'],'entry'=>$id]+cms_component_overrides($post)]);
    });
}
function cms_component_model(PDO $db,array $config,string $locale,?int $actor): ?array {
    if (($config['view']??'')!=='component'||empty($config['entry'])) return null;
    $entry=null;
    foreach(cms_content_public_entries($db,$config,$locale,$actor) as $row) {$entry=$row;break;}
    if (!$entry) return null;
    $layout=cms_component_decode($entry['component_json']);
    if (!$layout['elements']) return null;
    $fields=cms_content_display_fields($db,$entry,$locale,$actor);
    $fields['@title']=['field_type'=>'text','title'=>cms_t('title',$locale),'value'=>$entry['title']];
    $fields['@summary']=['field_type'=>'textarea','title'=>cms_t('description',$locale),'value'=>$entry['summary']];
    $fields['@body']=['field_type'=>'html','title'=>cms_t('body',$locale),'value'=>sps_publication_local_media_html($entry['body'])];
    $model=cms_component_project($layout,$fields,$config);
    return $model['nodes']?['title'=>$config['title']??'','component'=>$model]:null;
}
