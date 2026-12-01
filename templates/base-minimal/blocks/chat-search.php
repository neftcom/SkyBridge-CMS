<?php
if (!defined('DR')||!isset($ctx,$response,$form)) {http_response_code(404);exit;}
$tr=static fn($k)=>cms_mt('ai-chat',$k);
$search=$response['search'];$chat=$response['chat'];$id=(int)$ctx['block']['id'];
$link=static function(?int $message=null) use($ctx,$chat,$id): string {
    $query=['ch_'.$id=>$chat,'lang'=>cms_locale()];
    if ($message!==null) $query['cm_'.$id]=$message;
    return $ctx['path'].'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986).
        ($message===null?'#block-'.$id:'#chat-'.$id.'-'.$message);
};
?><!doctype html><html lang="<?=cms_h(cms_locale())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=cms_h($tr('search_messages'))?></title><meta name="robots" content="noindex,nofollow"><link rel="stylesheet" href="/templates/<?=cms_h(basename(dirname(__DIR__)))?>/style.css?v=2"></head><body class="base-minimal">
<main class="base-frame base-main"><h1><?=cms_h($tr('search_messages'))?></h1>
<p><a href="<?=cms_h($link())?>"><?=cms_h($tr('search_back'))?></a></p>
<form action="/block-action.php" method="post" class="base-form">
<?php require __DIR__.'/action-fields.php'; ?>
<input type="hidden" name="act" value="chat_search"><input type="hidden" name="chat_id" value="<?=cms_h($chat)?>">
<label><?=cms_h($tr('search_messages'))?><input type="search" name="search_term" value="<?=cms_h($search['term'])?>" required autocomplete="off"></label>
<small><?=cms_h($tr('search_literal'))?></small><button name="search_page" value="1"><?=cms_h(cms_t('search'))?></button>
<?php if($search['total']===0): ?><p role="status"><?=cms_h($tr('search_empty'))?></p><?php else: ?>
<p role="status"><?=cms_h(cms_t('pages'))?>: <?=cms_h($search['number'])?> / <?=cms_h($search['pages'])?> · <?=cms_h($search['total'])?></p>
<?php foreach($search['items'] as $hit): ?><article class="cms-chat-turn" lang="<?=cms_h($hit['locale'])?>">
<small><?=cms_h($hit['kind']==='assistant'?$tr('ai'):($hit['author']??$tr('deleted_account')))?> · <?=cms_h(gmdate('Y-m-d H:i',(int)$hit['created_at']))?> UTC</small>
<p class="cms-preserve"><?=cms_h($hit['body'])?></p><p><a href="<?=cms_h($link((int)$hit['id']))?>"><?=cms_h($tr('search_open'))?></a></p></article><?php endforeach; ?>
<nav class="base-pager" aria-label="<?=cms_h(cms_t('pages'))?>">
<?php if($search['number']>1): ?><button name="search_page" value="<?=cms_h($search['number']-1)?>"><?=cms_h(cms_t('previous'))?></button><?php endif; ?>
<?php if($search['number']<$search['pages']): ?><button name="search_page" value="<?=cms_h($search['number']+1)?>"><?=cms_h(cms_t('next'))?></button><?php endif; ?></nav>
<?php endif; ?></form></main></body></html>
