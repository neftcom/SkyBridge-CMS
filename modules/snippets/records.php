<?php
require_once dirname(__DIR__,2).'/system/storage/paths.php';
require_once dirname(__DIR__,2).'/system/storage-atomic.php';
require_once dirname(__DIR__,2).'/system/core/site-editor/article.php';

function sps_snippet_types(): array {
    return ['text'=>'Текст / ссылка','textarea'=>'Многострочный текст','pic'=>'Изображение','color'=>'Цвет'];
}
function sps_snippet_id_valid($id): bool {
    return is_string($id) && System::validPath($id);
}
function sps_snippet_read(): array {
    $path=sps_module_data('snippets').'/snippets.dat';
    $rows=sps_storage_json_read($path);
    if (!array_is_list($rows)) throw new RuntimeException('Поврежден список фрагментов.');
    $ids=[];
    foreach ($rows as $row) {
        if (!is_array($row) || !sps_snippet_id_valid($row['id'] ?? null) || isset($ids[$row['id']])
            || !is_string($row['name'] ?? null) || !is_string($row['snippet'] ?? null)
            || !is_string($row['type'] ?? null) || !isset(sps_snippet_types()[$row['type']]))
            throw new RuntimeException('Повреждена запись фрагмента.');
        $ids[$row['id']]=true;
    }
    return $rows;
}
function sps_snippet_revision(array $rows): string {
    return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));
}
function sps_snippet_find(array $rows,$id): int {
    if (!sps_snippet_id_valid($id)) throw new InvalidArgumentException('Некорректный идентификатор фрагмента.');
    foreach ($rows as $position=>$row) if ($row['id']===$id) return $position;
    throw new RuntimeException('Фрагмент больше недоступен.');
}
function sps_snippet_value(string $type,$value): string {
    if (!is_string($value) || !preg_match('//u',$value) || str_contains($value,"\0"))
        throw new InvalidArgumentException('Проверьте содержимое фрагмента.');
    if ($type==='textarea') return $value;
    $value=trim($value);
    if (preg_match('/[\x00-\x1f\x7f]/',$value)) throw new InvalidArgumentException('Недопустимые символы.');
    if ($type==='color' && !preg_match('/^#[a-fA-F0-9]{6}$/D',$value)) throw new InvalidArgumentException('Выберите цвет RGB.');
    if ($type==='pic' && $value!=='') {
        $checked=sps_article_video_field($value);
        if ($checked===null || (!str_starts_with($value,'/') && !preg_match('~^https?://~i',$value))
            || str_starts_with($value,'//')) throw new InvalidArgumentException('Выберите адрес изображения.');
        $value=html_entity_decode($checked,ENT_QUOTES|ENT_HTML5,'UTF-8');
        $path=parse_url($value,PHP_URL_PATH);
        if (!is_string($path) || !in_array(strtolower(pathinfo($path,PATHINFO_EXTENSION)),['png','jpg','jpeg','webp','gif','svg'],true))
            throw new InvalidArgumentException('Выберите изображение.');
    }
    if ($type==='text' || $type==='color' || $type==='pic') return $value;
    throw new InvalidArgumentException('Неизвестный тип фрагмента.');
}
function sps_snippet_write(string $action,array $post): ?string {
    $dir=sps_module_data('snippets');
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Хранилище фрагментов недоступно.');
    $lock=sps_storage_lock($dir.'/write.lock',true);
    try {
        $rows=sps_snippet_read();
        $revision=$post['revision'] ?? null;
        if (!is_string($revision) || !hash_equals(sps_snippet_revision($rows),$revision))
            throw new RuntimeException('Список фрагментов изменился. Откройте форму заново.');
        $position=null;$previous=null;
        if ($action!=='add2') {
            $position=sps_snippet_find($rows,$post['old_id'] ?? null);
            $previous=$rows[$position];
        }
        if ($action==='dell') {
            array_splice($rows,$position,1);$id=null;
        } elseif (in_array($action,['add2','edit2'],true)) {
            $id=$post['id'] ?? null;$name=$post['name'] ?? null;
            if (!sps_snippet_id_valid($id) || !is_string($name) || trim($name)==='' || !preg_match('//u',$name)
                || preg_match('/[\x00-\x1f\x7f]/',$name)) throw new InvalidArgumentException('Проверьте название и идентификатор.');
            foreach ($rows as $index=>$row) if ($index!==$position && $row['id']===$id)
                throw new InvalidArgumentException('Этот идентификатор уже используется.');
            // Existing references use the stable identifier; edits do not rename it.
            if ($previous!==null && $previous['id']!==$id) throw new InvalidArgumentException('Идентификатор существующего фрагмента неизменен.');
            $type=$previous['type'] ?? ($post['type'] ?? null);
            if (!is_string($type) || !isset(sps_snippet_types()[$type])) throw new InvalidArgumentException('Выберите тип фрагмента.');
            $raw=$post['snippet'] ?? ($post[['text'=>'snippet_t','textarea'=>'snippet_ta','pic'=>'snippet_i','color'=>'snippet_c'][$type]] ?? null);
            $value=$previous!==null && $raw===$previous['snippet']?$raw:sps_snippet_value($type,$raw);
            $record=['id'=>$id,'name'=>htmlspecialchars(trim($name),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),'type'=>$type,'snippet'=>$value];
            if ($position===null) $rows[]=$record;else $rows[$position]=$record;
        } else throw new InvalidArgumentException('Неизвестное действие.');
        sps_storage_json_write($dir.'/snippets.dat',$rows);
        return $id;
    } finally {fclose($lock);}
}
function sps_snippet_values(array $rows): object {
    $values=new stdClass();
    foreach ($rows as $row) $values->{$row['id']}=$row['snippet'];
    return $values;
}
