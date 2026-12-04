<?php
require_once __DIR__.'/core/locale.php';
require_once __DIR__.'/core/module-store.php';
require_once __DIR__.'/private-storage.php';
require_once __DIR__.'/storage-atomic.php';
require_once __DIR__.'/page-composition.php';

// One private draft per editorial context. The site currently has a single
// administrative role; different authenticated tabs still use compare-and-swap.
class SpsDraftConflictException extends RuntimeException {}
function sps_editor_draft_context($value): array {
    if (!is_array($value) || !is_string($value['kind'] ?? null) || !is_string($value['mode'] ?? null)
        || !is_string($value['id'] ?? null) || !is_string($value['base'] ?? null))
        throw new InvalidArgumentException(cms_mt('site-editor','unknown_editor'));
    $kind=$value['kind'];$mode=$value['mode'];$id=$value['id'];$base=$value['base'];
    if ($kind==='template') {
        require_once __DIR__.'/core/theme-contract.php';
        [$theme,$file]=array_pad(explode('/',$id,2),2,null);
        if ($mode!=='edit'||cms_theme_editor_id($file,$theme)!==$id||!preg_match('/^[a-f0-9]{64}$/D',$base))
            throw new InvalidArgumentException(cms_mt('site-editor','draft_kind'));
        return compact('kind','mode','id','base');
    }
    if ($kind==='material') {
        if (!in_array($mode,['new','edit'],true)||!preg_match('/^([a-z][a-z0-9_-]{0,62}):((?:c-[a-f0-9]{32})?)$/D',$id,$identity)||
            !preg_match('/^([1-9][0-9]*):(0|[1-9][0-9]*):(0|[1-9][0-9]*)$/D',$base,$versions)||
            ($mode==='new'?($identity[2]!==''||$versions[2]!=='0'||$versions[3]!=='0'):($identity[2]===''||$versions[2]==='0')))
            throw new InvalidArgumentException(cms_mt('site-editor','source_version_invalid'));
        foreach(array_slice($versions,1) as $v) if (filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])===false)
            throw new InvalidArgumentException(cms_mt('site-editor','source_version_invalid'));
        return compact('kind','mode','id','base');
    }
    if ($kind!=='page'||!in_array($mode,['new','edit','copy'],true))
        throw new InvalidArgumentException(cms_mt('site-editor','draft_kind'));
    if ($mode==='new') {
        if ($id!=='' || $base!=='') throw new InvalidArgumentException(cms_mt('site-editor','draft_new_invalid'));
    } elseif (!preg_match('/^[a-f0-9]{64}$/D',$base)
        || (strlen($id)>200 || !preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)))
        throw new InvalidArgumentException(cms_mt('site-editor','source_version_invalid'));
    return compact('kind','mode','id','base');
}
function sps_editor_draft_from_post(string $kind,array $post): array {
    if ($kind==='page') {
        $mode=($post['new_page'] ?? '')==='on'?'new':((string)($post['dub'] ?? '')==='1'?'copy':'edit');
        $id=$mode==='new'?'':($post['page'] ?? null);$base=$mode==='new'?'':($post['page_revision'] ?? null);
    } elseif ($kind==='material') {
        $type=$post['type_key']??null;$entry=$post['entry_id']??null;$revision=$post['revision']??null;
        $schema=$post['type_revision']??null;$page=$post['page']['revision']??'0';
        foreach([$type,$entry,$revision,$schema,$page] as $part) if (!is_string($part)&&!is_int($part))
            throw new InvalidArgumentException(cms_mt('site-editor','source_version_invalid'));
        $mode=$entry===''?'new':'edit';$id=$type.':'.$entry;$base=$schema.':'.$revision.':'.$page;
    } else throw new InvalidArgumentException(cms_mt('site-editor','unknown_editor'));
    return sps_editor_draft_context(compact('kind','mode','id','base'));
}
function sps_editor_draft_fields(string $kind): array {
    return match($kind) {
        'page'=>['editor','article_layout','new_cfg_name','new_cfg_title','new_cfg_keywords','new_cfg_description',
            'new_cfg_module','new_cfg_show','in_sitemap','new_cfg_template','new_cfg_id_page','page_view',
            'page_blocks','tab_title[]','tab_id[]','tab_html[]','tab_blocks[]','tab_appearance[]','tab_uid[]'],
        'template'=>['source'],
        'material'=>['title','summary','body','state','publish_time','locale','position','discussion_closed','sets[]',
            'page[enabled]','page[slug]','page[presentation]','page[access]','page[published]','page[sitemap]','page[menu]'],
        default=>throw new InvalidArgumentException(cms_mt('site-editor','unknown_editor'))
    };
}
function sps_editor_draft_data(array $context,$value): array {
    if (!is_array($value)) throw new InvalidArgumentException(cms_mt('site-editor','draft_read_failed'));
    $allowed=sps_editor_draft_fields($context['kind']);$data=[];
    foreach ($value as $key=>$values) {
        $parameter=is_string($key)&&$context['kind']==='material'&&preg_match('/^values\[[a-z][a-z0-9_-]{0,62}\](?:\[\])?$/D',$key);
        $multiple=is_string($key)&&str_ends_with($key,'[]');
        if (!is_string($key) || (!in_array($key,$allowed,true)&&!$parameter)
            || !is_array($values) || !array_is_list($values) || (!$multiple&&count($values)>1)
            || ($multiple&&$context['kind']!=='material'&&count($values)>100))
            throw new InvalidArgumentException(cms_mt('site-editor','draft_field_invalid'));
        foreach ($values as $v) {
            if (!is_string($v) || strlen($v)>4000000 || str_contains($v,"\0") || !preg_match('//u',$v))
                throw new InvalidArgumentException(cms_mt('site-editor','draft_text_invalid'));
            if ($key==='tab_uid[]' && $v!=='' && !preg_match('/^[a-f0-9]{32}$/D',$v))
                throw new InvalidArgumentException(cms_mt('site-editor','tab_id_invalid'));
            if (in_array($key,['page_blocks','tab_blocks[]'],true)) sps_page_blocks_validate($v);
            if ($key==='tab_appearance[]') sps_page_tab_appearance($v);
        }
        $data[$key]=$values;
    }
    if ($context['kind']==='page') {
        $vectors=[];
        foreach($data as $name=>$values) if (str_starts_with($name,'tab_')) $vectors[substr($name,0,-2)]=$values;
        sps_page_tab_vectors($vectors);
        if (isset($data['tab_uid[]'])) {
            $ids=array_filter($data['tab_uid[]'],static fn($id)=>$id!=='');
            if (count($ids)!==count(array_unique($ids))) throw new InvalidArgumentException(cms_mt('site-editor','tab_id_duplicate'));
        }
    }
    if ($context['kind']==='template'&&(array_keys($data)!==['source']||count($data['source'])!==1))
        throw new InvalidArgumentException(cms_mt('site-editor','draft_field_invalid'));
    // Never silently truncate a draft. The browser can export it on quota failure.
    if (strlen(json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))>12000000)
        throw new InvalidArgumentException(cms_mt('site-editor','draft_too_large'));
    return $data;
}
// Only the owner controller calls this live check. A draft can be recovered or
// exported after its base changes, but a stale form cannot replace it.
function sps_editor_material_draft_base(PDO $db,array $context): void {
    if ($context['kind']!=='material') return;
    [$type,$id]=explode(':',$context['id'],2);
    $row=cms_query($db,'SELECT t.revision AS schema_revision,e.revision AS entry_revision,p.revision AS page_revision
        FROM core_content_types t LEFT JOIN core_content_entries e ON e.type_key=t.type_key AND e.entry_id=? AND e.thread_id IS NULL
        LEFT JOIN core_content_pages cp ON cp.entry_id=e.entry_id LEFT JOIN core_pages p ON p.uid=cp.page_uid WHERE t.type_key=?',[$id,$type])->fetch();
    if (!$row||($context['mode']==='edit'&&$row['entry_revision']===null)||
        $context['base']!==((int)$row['schema_revision']).':'.((int)$row['entry_revision']).':'.((int)$row['page_revision']))
        throw new SpsDraftConflictException(cms_mt('site-editor','draft_source_changed'));
}
function sps_editor_draft_key(array $context): string {
    return hash('sha256',json_encode([$context['kind'],$context['mode'],$context['id']],JSON_THROW_ON_ERROR));
}
function sps_editor_draft_lock(bool $exclusive,callable $run) {
    $dir=sps_private_area('editor-drafts');
    $lock=sps_storage_lock($dir.'/write.lock',$exclusive);
    try {return $run($dir);}
    finally {fclose($lock);}
}
function sps_editor_draft_read_at(string $path,array $context): array {
    if (is_link($path)||(file_exists($path)&&!is_file($path))) throw new RuntimeException(cms_mt('site-editor','draft_file_invalid'));
    $raw=sps_record_read_bytes($path,true);
    if ($raw===null) return ['revision'=>'','draft'=>null];
    if (strlen($raw)>12500000) throw new RuntimeException(cms_mt('site-editor','draft_read_failed'));
    $draft=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($draft) || ($draft['schema'] ?? '')!=='sps.editor.draft' || ($draft['version'] ?? 0)!==1
        || !is_int($draft['updated'] ?? null)) throw new RuntimeException(cms_mt('site-editor','draft_damaged'));
    $stored=sps_editor_draft_context($draft['context'] ?? null);
    if (sps_editor_draft_key($stored)!==sps_editor_draft_key($context)) throw new RuntimeException(cms_mt('site-editor','draft_wrong_material'));
    $draft['data']=sps_editor_draft_data($stored,$draft['data'] ?? null);
    return ['revision'=>hash('sha256',$raw),'draft'=>$draft];
}
function sps_editor_draft_read(array $context): array {
    return sps_editor_draft_lock(false,static fn($dir)=>sps_editor_draft_read_at($dir.'/'.sps_editor_draft_key($context).'.json',$context));
}
function sps_editor_draft_require_revision(array $current,$expected): void {
    if (!is_string($expected) || !hash_equals($current['revision'],$expected))
        throw new SpsDraftConflictException(cms_mt('site-editor','draft_other_window'));
}
// Template versions are immutable snapshots in the same logical record store.
function sps_editor_template_history_path(array $context,$revision): string {
    if ($context['kind']!=='template'||!is_string($revision)||!preg_match('/^[a-f0-9]{64}$/D',$revision))
        throw new InvalidArgumentException(cms_mt('site-editor','draft_field_invalid'));
    return sps_data_path('history/template/'.sps_editor_draft_key($context).'/'.$revision.'.dat');
}
function sps_editor_template_history_snapshot(string $path,array $context,array $current): ?array {
    if ($context['kind']!=='template'||$current['draft']===null) return null;
    $raw=sps_record_read_bytes($path);
    if (!hash_equals($current['revision'],hash('sha256',$raw))) throw new SpsDraftConflictException(cms_mt('site-editor','draft_other_window'));
    $archive=sps_editor_template_history_path($context,$current['revision']);
    $before=sps_record_read_bytes($archive,true);
    if ($before!==null&&$before!==$raw) throw new RuntimeException(cms_mt('site-editor','draft_damaged'));
    return [$archive,$raw,$before];
}
function sps_editor_template_history_read(array $context,string $revision): array {
    $path=sps_editor_template_history_path($context,$revision);
    return sps_editor_draft_lock(false,static function() use($path,$context,$revision) {
        $stored=sps_editor_draft_read_at($path,$context);
        if ($stored['draft']===null||!hash_equals($revision,$stored['revision'])) throw new RuntimeException(cms_mt('site-editor','draft_damaged'));
        return $stored['draft'];
    });
}
function sps_editor_template_history(array $context): array {
    $prefix='template/'.sps_editor_draft_key($context).'/';
    if (!cms_db_exists()) return [];
    return sps_editor_draft_lock(false,static function() use($prefix) {
        $out=[];
        foreach(cms_query(cms_db(),"SELECT record_key, json_extract(payload,'$.updated') AS saved, json_extract(payload,'$.context.base') AS base FROM core_records WHERE space='history' AND substr(record_key,1,?)=? ORDER BY saved DESC,record_key DESC",[strlen($prefix),$prefix]) as $row) {
            $revision=substr($row['record_key'],strlen($prefix),-4);
            if (!preg_match('/^[a-f0-9]{64}$/D',$revision)||!is_int($row['saved'])||!is_string($row['base'])||!preg_match('/^[a-f0-9]{64}$/D',$row['base'])) throw new RuntimeException(cms_mt('site-editor','draft_damaged'));
            $out[$revision]=['saved'=>$row['saved'],'base'=>$row['base']];
        }
        return $out;
    });
}
// The private logical namespace contains JSON drafts only. Count UTF-8 bytes
// in SQL without transferring every unrelated draft body to PHP on each save.
function sps_editor_draft_other_bytes(PDO $db,string $dir,array $writes): int {
    $total=0;
    foreach(cms_query($db,"SELECT record_key,format,length(CAST(payload AS BLOB)) AS bytes FROM core_records WHERE space='drafts' ORDER BY record_key") as $row) {
        $key=$row['record_key'];
        if (!is_string($key)||!preg_match('/^[a-f0-9]{64}\.json$/D',$key)||$row['format']!=='json'||!is_int($row['bytes'])||$row['bytes']<0)
            throw new RuntimeException(cms_mt('site-editor','draft_storage_unavailable'));
        $path=$dir.'/'.$key;
        if (isset($writes[$path])) continue;
        cms_store_assert_clean(cms_store_address($path));
        $total+=$row['bytes'];
    }
    return $total;
}
function sps_editor_draft_write_locked(string $dir,array $changes): array {
    $writes=[];$before=[];$results=[];$seen=[];$total=0;
    foreach($changes as [$context,$data,$expected]) {
        $context=sps_editor_draft_context($context);$data=sps_editor_draft_data($context,$data);
        $key=sps_editor_draft_key($context);$path=$dir.'/'.$key.'.json';
        if (isset($seen[$key])) throw new InvalidArgumentException(cms_mt('site-editor','draft_field_invalid'));
        $seen[$key]=true;
        $current=sps_editor_draft_read_at($path,$context);sps_editor_draft_require_revision($current,$expected);
        if ($current['draft']!==null&&$current['draft']['context']['base']!==$context['base'])
            throw new SpsDraftConflictException(cms_mt('site-editor','draft_source_changed'));
        if ($current['draft']!==null&&$current['draft']['data']===$data) {
            $results[$key]=['revision'=>$current['revision'],'updated'=>$current['draft']['updated']];continue;
        }
        $draft=['schema'=>'sps.editor.draft','version'=>1,'context'=>$context,'updated'=>time(),
            'nonce'=>bin2hex(random_bytes(12)),'data'=>$data];
        $raw=json_encode($draft,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $old=sps_record_read_bytes($path,true);
        if (($old===null?'':hash('sha256',$old))!==$current['revision']) throw new SpsDraftConflictException(cms_mt('site-editor','draft_other_window'));
        $writes[$path]=$raw;$before[$path]=$old;$total+=strlen($raw);
        if ($snapshot=sps_editor_template_history_snapshot($path,$context,$current)) {
            [$archive,$previous,$prior]=$snapshot;$writes[$archive]=$previous;$before[$archive]=$prior;
        }
        $results[$key]=['revision'=>hash('sha256',$raw),'updated'=>$draft['updated']];
    }
    if (!$writes) return $results;
    $probe=cms_store_address($dir.'/'.str_repeat('0',64).'.json');
    if (!$probe||$probe['space']!=='drafts') throw new LogicException('Draft storage identity invalid.');
    if ($db=cms_store_db($probe['site'])) $total+=sps_editor_draft_other_bytes($db,$dir,$writes);
    if ($total>128*1024*1024) throw new RuntimeException(cms_mt('site-editor','draft_storage_full'));
    if ($writes) sps_storage_write_batch($writes,$before);
    return $results;
}
function sps_editor_draft_put(array $context,$data,$expected): array {
    return sps_editor_draft_lock(true,static fn($dir)=>sps_editor_draft_write_locked($dir,[[$context,$data,$expected]])[sps_editor_draft_key($context)]);
}
function sps_editor_draft_drop(array $context,$expected,bool $requireBase=false): void {
    sps_editor_draft_lock(true,static function($dir) use($context,$expected,$requireBase) {
        $path=$dir.'/'.sps_editor_draft_key($context).'.json';$current=sps_editor_draft_read_at($path,$context);
        sps_editor_draft_require_revision($current,$expected);
        if ($current['draft']===null) return;
        if ($requireBase && $current['draft']['context']['base']!==$context['base'])
            throw new SpsDraftConflictException(cms_mt('site-editor','draft_delete_conflict'));
        $delete=static function() use($path) {if (!cms_record_unlink($path)) throw new RuntimeException(cms_mt('site-editor','draft_delete_failed'));};
        if ($snapshot=sps_editor_template_history_snapshot($path,$context,$current)) {
            [$archive,$previous,$before]=$snapshot;
            cms_transaction(cms_db(),static function(PDO $db) use($archive,$previous,$before,$delete) {
                if ($before===null) cms_store_write_inside($db,cms_store_address($archive),$previous);
                $delete();
            });
        } else $delete();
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
    return '<script src="/templates/admin/assets/core/site-editor/editor-drafts.js?v=5" defer data-draft-kind="'.$kind.'" data-draft-fields="'.
        htmlspecialchars(json_encode(sps_editor_draft_fields($kind),JSON_THROW_ON_ERROR),ENT_QUOTES,'UTF-8').'"></script>';
}
