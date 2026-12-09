<?php
// SPDX-License-Identifier: MIT
// Trusted caller supplies translated and escaped module labels.
if(!is_callable($t??null))throw new InvalidArgumentException('place_search_labels');
?>
<div class="veda-place-search" data-place-search
    data-unavailable="<?=$t('place_unavailable')?>" data-no-match="<?=$t('place_no_match')?>"
    data-selected="<?=$t('place_selected')?>">
    <label><?=$t('place_search')?><input type="search" maxlength="128" autocomplete="off" disabled></label>
    <div data-place-results></div>
    <output role="status" aria-live="polite"></output>
    <small><?=$t('place_help')?></small>
</div>
