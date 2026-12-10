<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/storage/media-trash.php';
require_once DR.'/system/core/query-page.php';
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
        $folder=dirname($relative);$url='files.php?folder='.rawurlencode($folder==='.'?'':$folder);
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
    $h='cms_h';$tr=static fn(string $id)=>cms_mt('file_manager',$id);
    $result=sps_trash_entries();$errors=count($result['errors']);
    $number=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    $page=cms_array_page($result['entries'],$number,100);
    echo '<h2>'.$h(cms_t('trash')).' ('.$h($page['total']).')</h2><p>'.$h($tr('trash_help')).'</p>';
    if ($errors) {echo '<p role="alert">'.$h(sprintf($tr('trash_errors'),$errors)).'</p>';return;}
    if (!$page['items']) {echo '<p>'.$h($tr('trash_empty')).'</p>';return;}
    $url='files.php?act=trash';
    ?>
<form method="post" action="files.php"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="trash_restore"><input type="hidden" name="trash_page" value="<?=$h($page['number'])?>">
<div class="table-scroll"><table class="tables media-table"><thead><tr>
<th><?= $h($tr('select_items')) ?></th><th><?= $h($tr('material_path')) ?></th>
<th><?= $h($tr('section_type')) ?></th><th><?= $h($tr('removed_at')) ?></th></tr></thead><tbody>
<?php foreach($page['items'] as $entry): ?>
<tr><td><input type="checkbox" name="trash_selection[]" value="<?=$h(cms_media_trash_token($entry))?>" aria-label="<?=$h($tr('restore_item').' — '.$entry['relative'])?>"></td>
<td><?=$h($entry['relative'])?></td>
<td><?=$h($entry['type']==='directory'?$tr('folder'):cms_t('material_type_file'))?></td>
<td><?=$h(gmdate('Y-m-d H:i:s',$entry['removed']))?> UTC</td></tr>
<?php endforeach; ?>
</tbody></table></div>
<label><input type="checkbox" name="confirm" value="1" required> <?=$h($tr('trash_restore_confirm'))?></label>
<button type="submit"><?=$h($tr('trash_restore_selected'))?></button></form>
<?php if($page['number']>1): ?><a href="<?=$h($url.'&page='.($page['number']-1))?>"><?=$h(cms_t('previous'))?></a> · <?php endif; ?>
<span><?=$h($page['number'].' / '.$page['pages'])?></span>
<?php if($page['number']<$page['pages']): ?> · <a href="<?=$h($url.'&page='.($page['number']+1))?>"><?=$h(cms_t('next'))?></a><?php endif;
}
