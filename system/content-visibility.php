<?php
// Legacy records without a visibility flag remain public. The document group and
// the competence icon keep their existing columns.
function sps_content_visibility_column(string $module): ?int {
    return match($module) {'advantages'=>3,'documents'=>4,default=>null};
}
function sps_content_row_public(string $module,array $row): bool {
    $column=sps_content_visibility_column($module);
    return $column===null || trim($row[$column] ?? '')!=='hidden';
}
function sps_content_visibility_marker(string $module,array $row,$value=null): string {
    if ($value===null) return sps_content_row_public($module,$row)?'':'hidden';
    if (!in_array($value,['public','hidden'],true) || sps_content_visibility_column($module)===null)
        throw new InvalidArgumentException('Некорректная видимость материала.');
    return $value==='hidden'?'hidden':'';
}
function sps_content_row_set_visibility(string $module,array $row,$value): array {
    $column=sps_content_visibility_column($module);
    if ($column===null || $value===null) throw new InvalidArgumentException('Неизвестная видимость записи.');
    $marker=sps_content_visibility_marker($module,$row,$value);
    $row=array_pad($row,$column+1,'');
    $row[$column]=$marker;
    if ($marker!=='' && count($row)===$column+1) $row[]='';
    return $row;
}
function sps_content_visibility_select(string $module,array $row): string {
    $public=sps_content_row_public($module,$row);
    return '<select name="content_visibility"><option value="public"'.($public?' selected':'').'>Выводить на сайте</option>'
        .'<option value="hidden"'.(!$public?' selected':'').'>Не выводить на сайте</option></select>';
}
function sps_content_visibility_label(string $module,array $row): string {
    return sps_content_row_public($module,$row)?'':' <small>— Скрыто на сайте</small>';
}

function sps_document_group(array $row): string {
    $group=trim($row[3] ?? '');
    if (in_array($group,['company','council','laboratory','expertise'],true)) return $group;
    return match((string)($row[0] ?? '')) {
        '1708862384'=>'council','1719339521','1767037550'=>'laboratory',
        '1708754737','1708754825'=>'expertise',default=>'company'
    };
}
function sps_document_group_public(string $group,callable $pagePublic): bool {
    return match($group) {
        'company'=>$pagePublic('company') || $pagePublic('documents'),
        'council'=>$pagePublic('company'),
        'laboratory','expertise'=>$pagePublic($group),
        default=>false
    };
}
