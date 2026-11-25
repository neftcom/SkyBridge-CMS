<?php
require_once __DIR__.'/private-storage.php';
require_once __DIR__.'/storage-atomic.php';

// One private draft per editorial context. The site currently has a single
// administrative role; different authenticated tabs still use compare-and-swap.
class SpsDraftConflictException extends RuntimeException {}
function sps_editor_draft_context($value): array {
    if (!is_array($value) || !is_string($value['kind'] ?? null) || !is_string($value['mode'] ?? null)
        || !is_string($value['id'] ?? null) || !is_string($value['base'] ?? null))
        throw new InvalidArgumentException('Неизвестный редактор.');
    $kind=$value['kind'];$mode=$value['mode'];$id=$value['id'];$base=$value['base'];
    if (!in_array($kind,['page','newstape','jobs','scientific','events'],true)
        || !in_array($mode,['new','edit','copy','candidate'],true)
        || ($mode==='copy' && $kind!=='page') || ($mode==='candidate' && $kind!=='newstape'))
        throw new InvalidArgumentException('Неизвестный вид черновика.');
    if ($mode==='new') {
        if ($id!=='' || $base!=='') throw new InvalidArgumentException('Некорректный новый черновик.');
    } elseif (!preg_match('/^[a-f0-9]{64}$/D',$base)
        || ($mode==='candidate'?!preg_match('/^[a-f0-9]{64}$/D',$id):
            (strlen($id)>200 || !preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id))))
        throw new InvalidArgumentException('Некорректная версия исходного материала.');
    return compact('kind','mode','id','base');
}
function sps_editor_draft_from_post(string $kind,array $post): array {
    if ($kind==='page') {
        $mode=($post['new_page'] ?? '')==='on'?'new':((string)($post['dub'] ?? '')==='1'?'copy':'edit');
        $id=$mode==='new'?'':($post['page'] ?? null);$base=$mode==='new'?'':($post['page_revision'] ?? null);
    } elseif (($post['act'] ?? '')==='addblock') {
        $candidate=$kind==='newstape'?($post['rss_candidate'] ?? ''):'';
        $mode=$candidate!==''?'candidate':'new';$id=$candidate;$base=$mode==='candidate'?($post['rss_candidate_revision'] ?? null):'';
    } else {
        $mode='edit';$id=$post[$kind==='events'?'nom_file':'id_old'] ?? null;$base=$post['publication_revision'] ?? null;
    }
    return sps_editor_draft_context(compact('kind','mode','id','base'));
}
function sps_editor_draft_fields(string $kind): array {
    $article=['article_layout','article_summary','article_phrase','article_title','article_description'];
    return match($kind) {
        'page'=>['editor','article_layout','new_cfg_name','new_cfg_title','new_cfg_keywords','new_cfg_description',
            'new_cfg_module','new_cfg_show','in_sitemap','new_cfg_template','new_cfg_id_page','page_view',
            'page_blocks','tab_title[]','tab_id[]','tab_html[]','tab_blocks[]','tab_appearance[]','tab_uid[]'],
        'newstape'=>array_merge($article,['id_news','name_news','content','data_news','link_file','link_video','link_prev',
            'link_source','related_json','news_owner','news_attachments[]']),
        'jobs'=>array_merge($article,['id_jobs','name_jobs','content','link_video','job_topic','link_prev']),
        'scientific'=>array_merge($article,['id_development','name_development','content','data_development','link_file','link_video','link_prev']),
        'events'=>['id_event','name_event','content','data_event','link_img','link_file','link_source','title_event','keywords_event','description_event'],
        default=>throw new InvalidArgumentException('Неизвестный редактор.')
    };
}
function sps_editor_draft_data(array $context,$value): array {
    if (!is_array($value)) throw new InvalidArgumentException('Не удалось прочитать черновик.');
    $allowed=sps_editor_draft_fields($context['kind']);$data=[];
    foreach ($value as $key=>$values) {
        if (!is_string($key) || !in_array($key,$allowed,true) || ($key==='news_owner' && $context['mode']==='edit')
            || !is_array($values) || !array_is_list($values) || count($values)>(str_ends_with($key,'[]')?100:1))
            throw new InvalidArgumentException('Недопустимое поле черновика.');
        foreach ($values as $v) {
            if (!is_string($v) || strlen($v)>4000000 || str_contains($v,"\0") || !preg_match('//u',$v))
                throw new InvalidArgumentException('Некорректный текст черновика.');
            if ($key==='tab_uid[]' && $v!=='' && !preg_match('/^[a-f0-9]{32}$/D',$v))
                throw new InvalidArgumentException('Некорректный идентификатор вкладки.');
            if ($key==='news_owner' && !preg_match('/^[a-f0-9]{32}$/D',$v))
                throw new InvalidArgumentException('Некорректный владелец вложений черновика.');
            if ($key==='news_attachments[]' && (!str_starts_with($v,'/files/') || strlen($v)>4096))
                throw new InvalidArgumentException('Некорректная ссылка на вложение.');
            if (in_array($key,['page_blocks','tab_blocks[]','related_json'],true)) {
                $items=json_decode($v,true,32,JSON_THROW_ON_ERROR);
                if (!is_array($items) || !array_is_list($items)) throw new InvalidArgumentException('Некорректный состав черновика.');
                foreach ($items as $item) {
                    if ($key==='related_json') {
                        if (!is_array($item) || !is_string($item['title'] ?? null)
                            || (!is_string($item['ref'] ?? null) && !is_string($item['url'] ?? null)))
                            throw new InvalidArgumentException('Некорректная связанная публикация.');
                    } elseif (!is_string($item)) throw new InvalidArgumentException('Некорректный блок страницы.');
                }
            }
        }
        $data[$key]=$values;
    }
    if ($context['kind']==='page') {
        $counts=[];
        foreach (['tab_title[]','tab_id[]','tab_html[]','tab_blocks[]','tab_appearance[]'] as $key) $counts[]=count($data[$key] ?? []);
        if (isset($data['tab_uid[]'])) $counts[]=count($data['tab_uid[]']);
        if (count(array_unique($counts))!==1) throw new InvalidArgumentException('Не совпадает состав вкладок черновика.');
        if (isset($data['tab_uid[]'])) {
            $ids=array_filter($data['tab_uid[]'],static fn($id)=>$id!=='');
            if (count($ids)!==count(array_unique($ids))) throw new InvalidArgumentException('Повтор идентификатора вкладки.');
        }
    }
    // Never silently truncate a draft. The browser can export it on quota failure.
    if (strlen(json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))>12000000)
        throw new InvalidArgumentException('Черновик слишком велик для автоматического сохранения.');
    return $data;
}
function sps_editor_draft_key(array $context): string {
    return hash('sha256',json_encode([$context['kind'],$context['mode'],$context['id']],JSON_THROW_ON_ERROR));
}
function sps_editor_draft_lock(bool $exclusive,callable $run) {
    $dir=sps_private_area('editor-drafts');$path=$dir.'/write.lock';
    if (is_link($path)) throw new RuntimeException('Хранилище черновиков недоступно.');
    $lock=fopen($path,'c');
    if (!$lock || !flock($lock,$exclusive?LOCK_EX:LOCK_SH)) throw new RuntimeException('Хранилище черновиков занято.');
    try {return $run($dir);}
    finally {fclose($lock);}
}
function sps_editor_draft_read_at(string $path,array $context): array {
    if (is_link($path)) throw new RuntimeException('Недопустимый файл черновика.');
    if (!is_file($path)) return ['revision'=>'','draft'=>null];
    $size=filesize($path);
    if ($size===false || $size>12500000 || ($raw=file_get_contents($path))===false)
        throw new RuntimeException('Не удалось прочитать черновик.');
    $draft=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($draft) || ($draft['schema'] ?? '')!=='sps.editor.draft' || ($draft['version'] ?? 0)!==1
        || !is_int($draft['updated'] ?? null)) throw new RuntimeException('Поврежден черновик.');
    $stored=sps_editor_draft_context($draft['context'] ?? null);
    if (sps_editor_draft_key($stored)!==sps_editor_draft_key($context)) throw new RuntimeException('Черновик относится к другому материалу.');
    $draft['data']=sps_editor_draft_data($stored,$draft['data'] ?? null);
    return ['revision'=>hash('sha256',$raw),'draft'=>$draft];
}
function sps_editor_draft_read(array $context): array {
    return sps_editor_draft_lock(false,static fn($dir)=>sps_editor_draft_read_at($dir.'/'.sps_editor_draft_key($context).'.json',$context));
}
function sps_editor_draft_require_revision(array $current,$expected): void {
    if (!is_string($expected) || !hash_equals($current['revision'],$expected))
        throw new SpsDraftConflictException('Черновик изменен в другом окне. Ваши правки не перезаписаны.');
}
function sps_editor_draft_put(array $context,$data,$expected): array {
    $data=sps_editor_draft_data($context,$data);
    return sps_editor_draft_lock(true,static function($dir) use($context,$data,$expected) {
        $path=$dir.'/'.sps_editor_draft_key($context).'.json';$current=sps_editor_draft_read_at($path,$context);
        sps_editor_draft_require_revision($current,$expected);
        if ($current['draft']!==null && $current['draft']['context']['base']!==$context['base'])
            throw new SpsDraftConflictException('Исходный материал изменился. Сохраните копию старого черновика перед новым редактированием.');
        $draft=['schema'=>'sps.editor.draft','version'=>1,'context'=>$context,'updated'=>time(),
            'nonce'=>bin2hex(random_bytes(12)),'data'=>$data];
        $raw=json_encode($draft,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $total=strlen($raw);
        foreach (glob($dir.'/*.json') ?: [] as $other) {
            if ($other===$path) continue;
            if (is_link($other) || !is_file($other) || ($size=filesize($other))===false) throw new RuntimeException('Недоступно хранилище черновиков.');
            $total+=$size;
            if ($total>128*1024*1024) throw new RuntimeException('Хранилище черновиков заполнено. Удалите ненужные черновики или выгрузите копию.');
        }
        sps_storage_atomic($path,$raw);
        return ['revision'=>hash('sha256',$raw),'updated'=>$draft['updated']];
    });
}
function sps_editor_draft_drop(array $context,$expected,bool $requireBase=false): void {
    sps_editor_draft_lock(true,static function($dir) use($context,$expected,$requireBase) {
        $path=$dir.'/'.sps_editor_draft_key($context).'.json';$current=sps_editor_draft_read_at($path,$context);
        sps_editor_draft_require_revision($current,$expected);
        if ($current['draft']===null) return;
        if ($requireBase && $current['draft']['context']['base']!==$context['base'])
            throw new SpsDraftConflictException('Нельзя удалить черновик другой версии.');
        if (!unlink($path)) throw new RuntimeException('Не удалось удалить черновик.');
    });
}
// Called only after the normal, validated publication has succeeded. A failure
// to remove a draft never makes an already committed publication look failed.
function sps_editor_draft_after_publish(string $kind,array $post): void {
    $token=$post['draft_revision'] ?? null;
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D',$token)) return;
    try {sps_editor_draft_drop(sps_editor_draft_from_post($kind,$post),$token,true);}
    catch (Throwable $error) {error_log('SPS: published record retained an unremoved editor draft');}
}
function sps_editor_draft_script(string $kind): string {
    return '<script src="/modules/site-editor/editor-drafts.js?v=2" defer data-draft-kind="'.$kind.'" data-draft-fields="'.
        htmlspecialchars(json_encode(sps_editor_draft_fields($kind),JSON_THROW_ON_ERROR),ENT_QUOTES,'UTF-8').'"></script>';
}
