<?php
// The current page supplies the only eligible rows. Resolve providers by
// deployed module identity, not by an operation argument or callback name.
function cms_module_render_plan(array $inputs,array $rows,callable $resolve): array {
    $out=array_fill(0,count($inputs),['model'=>null,'failed'=>0]);$groups=[];
    foreach($inputs as $i=>$input) {
        $row=$rows[$input['block_id']]??null;
        if ($row===null||empty($row['enabled'])||(int)$row['revision']!==$input['revision']||str_starts_with($row['module_id'],'@')) continue;
        $groups[$row['module_id']][$i]=$row;
    }
    foreach($groups as $module=>$targets) {
        try {
            $read=$resolve($module);
            if ($read===null) continue;
            $values=$read(array_values($targets));
            if (!is_array($values)||!array_is_list($values)||count($values)!==count($targets)) throw new LogicException('Invalid module render batch.');
            foreach($values as $value) if (!is_array($value)||!array_key_exists('model',$value)||
                ($value['model']!==null&&!is_array($value['model']))||!in_array($value['failed']??null,[0,1],true)||
                ($value['failed']===1&&$value['model']!==null)) throw new LogicException('Invalid module render result.');
            foreach(array_keys($targets) as $j=>$i) $out[$i]=['model'=>$values[$j]['model'],'failed'=>$values[$j]['failed']];
        } catch(Throwable $e) {
            error_log('CMS: module render unavailable: '.$module.' '.get_class($e));
            foreach($targets as $i=>$row) $out[$i]=['model'=>null,'failed'=>1];
        }
    }
    return $out;
}
