<?php
$vp=$vendorPreparation;
$vt=static fn(string $key):string=>cms_h(cms_t($key));
?>
<section id="vendor-preparation" class="admin-section">
    <h2><?=$vt('up_vendor_prepare_title')?></h2>
    <p><?=$vt('up_vendor_prepare_help')?></p>
    <?php if($vp['error']!==''):?><p role="alert"><?=$vt($vp['error'])?></p><?php endif;?>
    <?php if(is_array($vp['notice'])):?><p role="status"><?=$vt($vp['notice']['key'])?>: <?=cms_h($vp['notice']['id'])?></p><?php endif;?>
    <form method="post" enctype="multipart/form-data" action="/vid/update.php?kind=vendor#vendor-preparation">
        <?=sps_admin_csrf_input()?>
        <input type="hidden" name="vendor_action" value="review">
        <label>ZIP <input type="file" name="package" accept=".zip,application/zip" required></label>
        <button type="submit"><?=$vt('up_vendor_review_action')?></button>
    </form>
    <?php if($vp['review']!==null): $vr=$vp['review'];?>
        <h3><?=$vt('up_vendor_reviewed')?></h3>
        <dl>
            <dt>ID</dt><dd><?=cms_h($vr['id'])?></dd>
            <dt><?=$vt('module_version')?></dt><dd><?=cms_h($vr['version'])?></dd>
            <dt><?=$vt('up_vendor_upstream')?></dt><dd><?=cms_h($vr['upstream_version'])?></dd>
            <dt>API</dt><dd><?=cms_h((string)$vr['core_api'])?></dd>
            <dt><?=$vt('up_vendor_license')?></dt><dd><?=cms_h($vr['license'])?></dd>
            <dt><?=$vt('files')?></dt><dd><?=cms_h((string)count($vr['files']))?></dd>
            <dt>SHA-256</dt><dd><code><?=cms_h($vr['sha256'])?></code></dd>
        </dl>
        <?php if($vp['offer']!==null):?>
            <form method="post" enctype="multipart/form-data" action="/vid/update.php?kind=vendor#vendor-preparation">
                <?=sps_admin_csrf_input()?>
                <input type="hidden" name="vendor_action" value="prepare">
                <input type="hidden" name="sha256" value="<?=cms_h($vp['offer']['sha256'])?>">
                <label><?=$vt('up_vendor_reselect')?> <input type="file" name="package" accept=".zip,application/zip" required></label>
                <label><?=$vt('password')?> <input type="password" name="password" autocomplete="current-password" required></label>
                <button type="submit"><?=$vt('up_vendor_prepare_action')?></button>
            </form>
        <?php else:?>
            <p><?=$vt(cms_vendor_preparation_offer($vr)===null?'up_vendor_prepare_unregistered':'up_vendor_prepare_pin')?></p>
        <?php endif;?>
    <?php endif;?>
    <h3><?=$vt('up_vendor_prepared_title')?></h3>
    <?php foreach($vp['prepared']['issues'] as $id):?>
        <p role="alert"><?=cms_h($id)?>: <?=$vt('up_vendor_prepared_error')?></p>
    <?php endforeach;?>
    <?php foreach($vp['prepared']['rows'] as $row):?>
        <p><strong><?=cms_h($row['id'])?></strong> <?=cms_h($row['version'])?> — <?=$vt('up_vendor_prepared')?> <code><?=cms_h($row['sha256'])?></code></p>
        <form method="post" action="/vid/update.php?kind=vendor#vendor-preparation">
            <?=sps_admin_csrf_input()?>
            <input type="hidden" name="vendor_action" value="discard">
            <input type="hidden" name="id" value="<?=cms_h($row['id'])?>">
            <input type="hidden" name="sha256" value="<?=cms_h($row['sha256'])?>">
            <label><?=$vt('password')?> <input type="password" name="password" autocomplete="current-password" required></label>
            <button type="submit"><?=$vt('up_vendor_discard_action')?></button>
        </form>
    <?php endforeach;?>
</section>
