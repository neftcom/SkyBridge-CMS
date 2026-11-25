<?php
if (!defined('DR')) {http_response_code(404);exit;}

function sps_chrome_text($value) {
    return htmlspecialchars(html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function sps_chrome_image($value) {
    $path=trim(html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($path==='' || preg_match('~[\x00-\x1f\\\\]~u', $path)) return '';
    if (in_array($path,['/favicon.svg','/sps-favicon-1.png'],true)) $path='/templates/sps-expert/assets/images'. $path;
    if (str_starts_with($path,'/modules/sps-expert/images/'))
        $path='/templates/sps-expert/assets/images/'.substr($path,strlen('/modules/sps-expert/images/'));
    if (str_starts_with($path,'/') && !str_starts_with($path,'//')) return $path;
    if (preg_match('~^https?://~i',$path) && filter_var($path,FILTER_VALIDATE_URL)) return $path;
    if (preg_match('~^(?:files|modules)/~',$path)) return '/'.$path;
    return '';
}

function sps_site_head_assets() {
    echo '<link rel="stylesheet" href="/templates/sps-expert/compact.css">';
}

function sps_site_header($page,$Config) {
    $logo=sps_chrome_image($Config->linkLogo ?? '') ?: '/templates/sps-expert/assets/images/sps-logo.webp';
    ?>
    <a class="sps-skip" href="#sps-page-content">К содержанию</a>
    <header class="sps-masthead" id="sps-masthead">
        <div class="sps-bar">
            <a class="sps-brand" href="/"><img src="<?=sps_chrome_text($logo)?>" alt="<?=sps_chrome_text($Config->header ?? 'СПС-Экспертиза')?> — главная"></a>
            <button type="button" hidden class="sps-menu-button" aria-expanded="false" aria-controls="sps-primary">Меню</button>
            <nav id="sps-primary" aria-label="Основное меню"><ul><?php $page->get_menu('li'); ?></ul></nav>
        </div>
    </header>
    <div id="sps-page-content" tabindex="-1"></div>
    <script>
    (() => {
        const head = document.getElementById('sps-masthead');
        const button = head.querySelector('button');
        const menu = document.getElementById('sps-primary');
        head.dataset.menuReady = '';
        button.hidden = false;
        function setOpen(open) {
            head.toggleAttribute('data-open', open);
            button.setAttribute('aria-expanded', String(open));
        }
        button.addEventListener('click', () => setOpen(!head.hasAttribute('data-open')));
        head.addEventListener('keydown', event => {
            if (event.key === 'Escape' && head.hasAttribute('data-open')) {
                setOpen(false);
                button.focus();
            }
        });
        document.addEventListener('click', event => {
            if (!head.contains(event.target)) setOpen(false);
        });
    })();
    </script>
    <?php
}

function sps_site_title_band($page,$title,$trail=[]) {
    $links=['/'=>'Главная']+$trail;
    $key=array_search($page->module,sps_feed_modules(),true);
    if ($key!==false) {
        $labels=['news'=>'Новости','jobs'=>'Наши работы','scientific'=>'Научная деятельность','events'=>'Анонсы'];
        if ($pub=sps_site_tab_link('publications',$key)) $links[$pub]='Публикации';
        elseif (sps_site_page_public('publications')) $links['/publications']='Публикации';
        if ($page->clear) $links[sps_site_page_path($page->id)]=$labels[$key];
    }
    if ($page->module==='experts' && ($staff=sps_site_tab_link('company','specialists'))) $links[$staff]='Специалисты';
    ?><header class="sps-title-band"><nav aria-label="Путь по сайту"><?php foreach ($links as $url=>$label): ?>
    <a href="<?=sps_site_h($url)?>"><?=sps_site_h($label)?></a><?php endforeach;?></nav>
    <h1 class="sps-heading"><?=sps_site_h($title)?></h1></header><?php
}

function sps_site_footer($page) {
    ?>
    <footer class="sps-page-footer">
        <div class="sps-bar">
            <span><?=sps_chrome_text($page->header)?></span>
            <nav aria-label="Ссылки в подвале">
                <?php if (Page::menuPageVisible('documents')): ?><a href="/documents">Документы</a><?php endif;?>
                <?php if (Page::menuPageVisible('laboratory')): ?><a href="/laboratory">ЛНК</a><?php endif;?>
                <?php $feeds=[];$labels=['news'=>'Новости','jobs'=>'Наши работы','scientific'=>'Научная деятельность','events'=>'Анонсы'];
                foreach (sps_feed_modules() as $key=>$module) if ($feedPage=sps_feed_section($module)) $feeds[$key]=$feedPage;
                $ntd=sps_site_tab_link('publications','scientific');
                if (!$ntd && isset($feeds['scientific'])) $ntd=sps_site_page_path($feeds['scientific']->id);
                if ($ntd): ?><a href="<?=sps_site_h($ntd)?>">НТД</a><?php endif;?>
                <?php if ($feeds): ?><details class="sps-rss">
                    <summary>RSS</summary>
                    <ul><?php foreach ($feeds as $key=>$feedPage): ?><li><a href="/<?=$key?>-rss.xml"><?=sps_site_h($labels[$key])?></a></li><?php endforeach;?></ul>
                </details><?php endif;?>
            </nav>
        </div>
    </footer>
    <?php
}
