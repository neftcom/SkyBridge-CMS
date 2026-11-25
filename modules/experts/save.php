<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
// The dispatcher holds the experts write lock for both create and edit.
function sps_expert_slug($s) {
  $s = strtolower(trim((string)$s));
  $upper = preg_split('//u', 'АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ', -1, PREG_SPLIT_NO_EMPTY);
  $lower = preg_split('//u', 'абвгдеёжзийклмнопрстуфхцчшщъыьэюя', -1, PREG_SPLIT_NO_EMPTY);
  $s = strtr($s, array_combine($upper, $lower));
  $s = strtr($s, array(' '=>'-','а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'j','з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'h','ц'=>'c','ч'=>'ch','ш'=>'sh','щ'=>'shch','ы'=>'y','э'=>'e','ю'=>'yu','я'=>'ya','ъ'=>'','ь'=>''));
  return trim(preg_replace('/[^a-z0-9]+/','-',$s),'-'); // возвращаем результат
}

function sps_expert_save($create) {
    $dir=sps_data_root().'/modules/experts';
    $clean=static function($key) {
        $value=$_POST[$key] ?? '';
        if (!is_string($value)) throw new InvalidArgumentException('Некорректное поле карточки.');
        return str_replace('^','&#94;',htmlspecialchars(trim(specfilter($value)),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
    };
    $name=$clean('name_experts');
    if ($name==='') throw new InvalidArgumentException('Укажите имя специалиста.');
    $id=$create?sps_expert_slug($name):($_POST['id'] ?? '');
    if (!System::validPath($id)) throw new InvalidArgumentException('Не удалось определить адрес карточки.');
    $listPath=$dir.'/list.dat';$cfgPath=$dir.'/cfg-'.$id.'.dat';$bioPath=$dir.'/prev-'.$id.'.dat';
    $lines=file($listPath,FILE_IGNORE_NEW_LINES);
    $position=array_search($id,array_map(static fn($line)=>explode('^',$line,2)[0],$lines),true);
    if ($create && ($position!==false || file_exists($cfgPath) || file_exists($bioPath))) throw new RuntimeException('Специалист с таким адресом уже есть.');
    if (!$create && ($position===false || !is_file($cfgPath) || !is_file($bioPath))) throw new RuntimeException('Карточка больше недоступна.');
    $row=$create?[]:explode('^',rtrim($lines[$position]));
    if (!$create && isset($_POST['expert_documents_form']) &&
        (!is_string($_POST['profile_revision'] ?? null) || !hash_equals(sps_expert_revision($id,$row),$_POST['profile_revision'])))
        throw new RuntimeException('Карточка уже изменена. Откройте ее заново.');
    $previous=$create?[]:(sps_fields($cfgPath,['cfg_file'])['cfg_file'] ?? []);
    $portrait=$clean('link_img');
    if ($portrait==='/modules/experts/avatar.png') $portrait='';
    if ($portrait!=='' && $portrait!==($previous[3] ?? '')) {
        $portrait=sps_public_media_file(html_entity_decode($portrait,ENT_QUOTES,'UTF-8'),['jpg','jpeg','png','webp','gif'],true);
        if ($portrait==='') throw new InvalidArgumentException('Выберите фотографию в файлах сайта.');
    }
    $fields=[1=>$name,$clean('speciality'),$portrait,$clean('qualification'),$clean('area_activity'),
        isset($_POST['certificate_number'])?$clean('certificate_number'):($previous[6] ?? ''),
        isset($_POST['validity'])?$clean('validity'):($previous[7] ?? ''),
        ($_POST['show_data'] ?? '')==='y'?'1':'0',$clean('job_title'),($_POST['show_content'] ?? '')==='x'?'1':'0'];
    $docs=sps_expert_document_column($row);
    $links=sps_expert_publications_value($id);
    $line=implode('^',[$id,$name,$fields[2],$portrait,time(),$fields[10],$links,$docs,'']);
    if ($create) $lines[]=$line; else $lines[$position]=$line;
    $bio=$_POST['prev_content'] ?? '';
    if (!is_string($bio)) throw new InvalidArgumentException('Проверьте описание специалиста.');
    $cfg="<?php\n";
    foreach ($fields as $n=>$value) $cfg.='$cfg_file['.$n.'] = '.var_export($value,true).";\n";
    $beforeCfg=$create?null:file_get_contents($cfgPath);$beforeBio=$create?null:file_get_contents($bioPath);
    if ($bio!==$beforeBio) {require_once dirname(__DIR__,2).'/system/editor-html.php';sps_editor_html_validate($bio);}
    sps_storage_atomic($cfgPath,$cfg);
    try {
        sps_storage_atomic($bioPath,$bio);
        try { sps_storage_atomic($listPath,implode("\n",$lines)."\n"); }
        catch (Throwable $error) {
            if ($create) unlink($bioPath); else sps_storage_atomic($bioPath,$beforeBio);
            throw $error;
        }
    } catch (Throwable $error) {
        if ($create) unlink($cfgPath); else sps_storage_atomic($cfgPath,$beforeCfg);
        throw $error;
    }
    header('Location: module.php?module=experts&act=editor&id='.rawurlencode($id),true,303);
    exit;
}
