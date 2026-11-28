<?php $personal=$vm['personal']; ?>
<section class="cms-block">
<h2><?=cms_h(cms_t('permission_files'))?></h2>
<p><?=cms_h(cms_t('storage_usage'))?>: <?=cms_h(number_format($personal['used'],0,'.',' '))?> / <?=cms_h(number_format($personal['quota'],0,'.',' '))?> B</p>
<?php if(!$personal['items']): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
<?php foreach($personal['items'] as $file): ?>
<div class="cms-personal-file"><a href="<?=cms_h($file['href'])?>"><?=cms_h($file['name'])?></a> <small><?=cms_h($file['bytes'])?> B</small>
<form method="post" action="/account.php"><input type="hidden" name="csrf" value="<?=cms_h($vm['csrf'])?>"><input type="hidden" name="act" value="delete_file"><input type="hidden" name="file_id" value="<?=cms_h($file['file_id'])?>"><button><?=cms_h(cms_t('delete'))?></button></form></div>
<?php endforeach; ?>
<?php if($personal['pages']>1): ?><nav class="base-pager"><?php if($personal['number']>1): ?><a href="?p=<?=$personal['number']-1?>"><?=cms_h(cms_t('previous'))?></a><?php endif; ?><?=$personal['number']?> / <?=$personal['pages']?><?php if($personal['number']<$personal['pages']): ?><a href="?p=<?=$personal['number']+1?>"><?=cms_h(cms_t('next'))?></a><?php endif; ?></nav><?php endif; ?>
<?php if($personal['upload']['allowed']): ?>
<form class="base-form" method="post" action="/vid/upload.php" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?=cms_h($vm['csrf'])?>"><input type="hidden" name="scope" value="personal">
<?php $upload=$personal['upload'];$upload['name']='file';require dirname(__DIR__).'/components/file-upload.php'; ?>
<button><?=cms_h(cms_t('upload'))?></button></form>
<?php else: ?><p><?=cms_h(cms_t('upload_disabled'))?></p><?php endif; ?>
</section>
