<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/storage/media-trash.php';
function sps_file_audit_view(): void {
    require_once DR.'/system/content-backup.php';
    $gate=sps_backup_lock(true);
    try {$report=sps_usage_report(DR);}
    finally {fclose($gate);}
    echo '<h2>'.cms_h(cms_mt('file_manager','audit_title')).'</h2><p>'.cms_h(sprintf(cms_mt('file_manager','audit_summary'),$report['files'],convert_size($report['bytes']),$report['referenced'],count($report['candidates']),count($report['duplicates']),count($report['missing']))).'</p>';
    echo '<p>'.cms_h(cms_mt('file_manager','audit_help')).'</p>';
    if ($report['errors']) {
        echo '<p role="alert">'.cms_h(cms_mt('file_manager','audit_incomplete')).'</p><ul>';
        foreach($report['errors'] as $error) echo '<li>'.cms_h($error).'</li>';
        echo '</ul>';
    }
    echo '<details open><summary>'.cms_h(cms_mt('file_manager','unreferenced')).' ('.count($report['candidates']).')</summary><ul>';
    foreach($report['candidates'] as $relative) {
        $folder=dirname($relative);$url='files.php?dir='.rawurlencode('../data/media'.($folder==='.'?'':'/'.$folder));
        echo '<li><a href="'.cms_h($url).'">'.cms_h($relative).'</a></li>';
    }
    echo '</ul></details><details><summary>'.cms_h(cms_mt('file_manager','missing_refs')).'</summary>';
    echo '<p>'.cms_h(cms_mt('file_manager','audit_source_help')).'</p><dl>';
    foreach($report['missing'] as $relative=>$sources) {
        echo '<dt>'.cms_h($relative).'</dt>';
        foreach($sources as $source) echo '<dd>'.cms_h($source).'</dd>';
    }
    echo '</dl></details><details><summary>'.cms_h(cms_mt('file_manager','hash_duplicates')).'</summary>';
    foreach($report['duplicates'] as $duplicate) {
        echo '<p>'.cms_h(convert_size($duplicate['bytes'])).' · '.cms_h(sprintf(cms_mt('file_manager','identical_count'),count($duplicate['files']))).'</p><ul>';
        foreach($duplicate['files'] as $relative) echo '<li>'.cms_h($relative).'</li>';
        echo '</ul>';
    }
    echo '</details><details><summary>'.cms_h(cms_mt('file_manager','used_sources')).'</summary><dl>';
    foreach($report['references'] as $relative=>$sources) if ($sources) {
        echo '<dt>'.cms_h($relative).'</dt>';
        foreach($sources as $source) echo '<dd>'.cms_h($source).'</dd>';
    }
    echo '</dl></details>';
}
function sps_file_trash_view(): void {
    $result=sps_trash_entries();$entries=[];$errors=count($result['errors']);
    foreach($result['entries'] as $entry) $entries[]=[
        'title'=>$entry['relative'],'type'=>$entry['type']==='directory'?cms_mt('file_manager','folder'):cms_t('material_type_file'),'removed'=>$entry['removed'],
        'params'=>['act'=>'trash_restore','trash_id'=>$entry['id']]
    ];
    usort($entries,static fn($a,$b)=>($b['removed']<=>$a['removed']) ?: strcmp($a['title'],$b['title']));
    echo '<h2>'.cms_h(cms_t('trash')).'</h2><p>'.cms_h(cms_mt('file_manager','trash_help')).'</p>';
    if ($errors) echo '<p role="alert">'.cms_h(sprintf(cms_mt('file_manager','trash_errors'),$errors)).'</p>';
    if (!$entries) {echo '<p>'.cms_h(cms_mt('file_manager','trash_empty')).'</p>';return;}
    echo '<table class="tables"><thead><tr><th>'.cms_h(cms_mt('file_manager','material_path')).'</th><th>'.cms_h(cms_mt('file_manager','section_type')).'</th><th>'.cms_h(cms_mt('file_manager','removed_at')).'</th><th>'.cms_h(cms_t('component_action')).'</th></tr></thead><tbody>';
    foreach($entries as $entry) echo '<tr><td>'.cms_h($entry['title']).'</td><td>'.cms_h($entry['type'])
        .'</td><td>'.cms_h(date('d.m.Y H:i',$entry['removed'])).'</td><td>'
        .sps_admin_button('files.php',$entry['params'],cms_mt('file_manager','restore_item'),true).'</td></tr>';
    echo '</tbody></table>';
}
