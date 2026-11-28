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

// All public layouts share the saved branding, not a hard-coded favicon.
function sps_site_favicon_links(object $config): string {
    $urls=[];
    foreach (['linkFavicon1','linkFavicon2'] as $field) {
        $url=sps_chrome_image($config->$field ?? '');
        if ($url!=='') $urls[$url]=true;
    }
    if (!$urls) $urls['/templates/sps-expert/assets/images/favicon.svg']=true;
    $html='';
    foreach (array_keys($urls) as $url) {
        $attrs='';
        if ($url==='/templates/sps-expert/assets/images/favicon.svg') {
            $url.='?v=779dc9f';$attrs=' type="image/svg+xml" sizes="any"';
        } elseif ($url==='/templates/sps-expert/assets/images/sps-favicon-1.png') {
            $url.='?v=16f7663';$attrs=' type="image/png" sizes="64x64"';
        }
        $html.='<link rel="icon" href="'.sps_chrome_text($url).'"'.$attrs.'>';
    }
    return $html;
}
function sps_site_industrial_theme(): bool {
    global $Config;
    require_once DR.'/system/site-templates.php';
    return sps_site_template_current($Config->template ?? null)==='sps-expert-industrial';
}
function sps_site_head_assets() {
    echo '<link rel="stylesheet" href="/templates/sps-expert/compact.css?v=20261128-1">'
        .'<script type="module" src="/templates/sps-expert/reading.js?v=20261126-4"></script>';
    if (sps_site_industrial_theme())
        echo '<link rel="stylesheet" href="/templates/sps-expert-industrial/theme.css?v=20261126-2">';
}

function sps_site_header($page,$Config) {
    $logo=sps_chrome_image($Config->linkLogo ?? '') ?: '/templates/sps-expert/assets/images/sps-logo.webp';
    if (sps_site_industrial_theme()) {
        require DR.'/templates/sps-expert-industrial/header.php';
    } else { ?>
    <a class="sps-skip" href="#sps-page-content">К содержанию</a>
    <header class="sps-masthead" id="sps-masthead">
        <div class="sps-bar">
            <a class="sps-brand" href="/"><img src="<?=sps_chrome_text($logo)?>" alt="<?=sps_chrome_text($Config->header ?? 'СПС-Экспертиза')?> — главная"></a>
            <button type="button" hidden class="sps-menu-button" aria-expanded="false" aria-controls="sps-primary">Меню</button>
            <nav id="sps-primary" aria-label="Основное меню"><ul><?php $page->get_menu('li'); ?>
            <?php if (!Page::exists('search')): ?><li><a href="/search"<?=$page->id==='search'?' class="active" aria-current="page"':''?>>Поиск</a></li><?php endif; ?></ul></nav>
        </div>
    </header>
    <div id="sps-page-content" tabindex="-1"></div>
    <?php } ?>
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
    $links=$trail;
    unset($links['/']);
    $key=array_search($page->module,sps_feed_modules(),true);
    if ($key!==false) {
        $labels=['news'=>'Новости','jobs'=>'Наши работы','scientific'=>'Научная деятельность','events'=>'Анонсы'];
        if ($pub=sps_site_tab_link('publications',$key)) $links[$pub]='Публикации';
        elseif (sps_site_page_public('publications')) $links['/publications']='Публикации';
        if ($page->clear) $links[sps_site_page_path($page->id)]=$labels[$key];
    }
    if ($page->module==='experts' && ($staff=sps_site_tab_link('company','specialists'))) $links[$staff]='Специалисты';
    // Section labels are independent of the longer editable page/SEO titles.
    $sections=[
        'company'=>'Компания',
        'laboratory'=>'Лаборатория неразрушающего контроля',
        'expertise'=>'Негосударственная экспертиза',
        'publications'=>'Публикации',
        'documents'=>'Документы',
        'contacts'=>'Контакты',
        'search'=>'Поиск'
    ];
    $parents=[
        'services'=>'company','reviews'=>'company','experts'=>'company',
        'news'=>'publications','jobs'=>'publications','scientific'=>'publications','events'=>'publications',
        'osobennosti-obosnovaniya-proektnyh-reshenij'=>'publications','fz152'=>'documents'
    ];
    $section=$parents[$page->id] ?? $page->id;
    if ($key!==false && !isset($sections[$page->id])) $section='publications';
    if ($page->module==='experts' && !isset($sections[$page->id])) $section='company';
    $label=$sections[$section] ?? $title;
    $detail=isset($sections[$section]) && ($section!==$page->id || !empty($page->clear) || !empty($trail));
    $custom=!isset($sections[$section]);
    ?><header class="sps-title-band<?=$custom?' sps-title-band-custom':''?>">
    <?php if ($detail): ?><p class="sps-heading"><?=sps_site_h($label)?></p>
    <?php else: ?><h1 class="sps-heading"><?=sps_site_h($label)?></h1><?php endif;?>
    </header>
    <?php if ($links): ?><nav class="sps-title-trail" aria-label="Путь по сайту"><?php foreach ($links as $url=>$linkLabel): ?>
    <a href="<?=sps_site_h($url)?>"><?=sps_site_h($linkLabel)?></a><?php endforeach;?></nav><?php endif;?>
    <?php if ($detail): ?><h1 class="sps-heading sps-title-detail"><?=sps_site_h($title)?></h1><?php endif;
}

function sps_site_footer($page) {
    require_once DR.'/modules/telegram/client.php';
    require_once DR.'/modules/contact-inbox/public.php';
    try {$urls=sps_publication_footer_links();} catch (Throwable $e) {$urls=[];error_log('SPS: footer feed settings unavailable');}
    foreach (['max','telegram'] as $service) {
        try {
            $file=sps_module_data($service).'/settings.dat';
            $cfg=sps_storage_json_read($file);
            $url=sps_contact_public_url($service,$cfg['public_url'] ?? '');
            if ($url!=='') $urls[$service]=$url;
        } catch (Throwable $e) { /* malformed channel settings must not break the public site */ }
    }
    $icons=[
        'rss'=>['RSS','<circle cx="5" cy="19" r="1.6" fill="currentColor" stroke="none"/><path d="M4 11a9 9 0 0 1 9 9M4 4a16 16 0 0 1 16 16"/>'],
        'json'=>['JSON','<path d="M9 4H7a2 2 0 0 0-2 2v3c0 2-1 3-3 3 2 0 3 1 3 3v3a2 2 0 0 0 2 2h2M15 4h2a2 2 0 0 1 2 2v3c0 2 1 3 3 3-2 0-3 1-3 3v3a2 2 0 0 1-2 2h-2"/>'],
        'max'=>['MAX','<path d="M20 11a8 8 0 0 1-8 8H5l2-4a8 8 0 1 1 13-4Z"/><path d="M8 13V8l4 4 4-4v5"/>'],
        'telegram'=>['Telegram','<path d="m3 10 18-7-4 18-6-5-3 3-1-7 10-6-12 5Z" fill="currentColor" stroke="none"/>']
    ];
    ?>
    <footer class="sps-page-footer"><div class="sps-bar">
        <span>© <?=date('Y')?> <?=sps_chrome_text($page->header ?: 'СПС-Экспертиза')?></span>
        <nav class="sps-footer-icons" aria-label="Ленты и каналы">
        <?php foreach ($icons as $key=>[$label,$drawing]): $url=$urls[$key] ?? ''; if (in_array($key,['rss','json'],true) && $url==='') continue; ?>
            <?php if ($url!==''): ?><a href="<?=sps_site_h($url)?>" aria-label="<?=$label?>" title="<?=$label?>"<?php if (in_array($key,['max','telegram'],true)): ?> target="_blank" rel="noopener noreferrer"<?php endif; ?>>
            <?php else: ?><span class="sps-channel-unavailable" title="<?=$label?> — не подключен" aria-label="<?=$label?> — не подключен"><?php endif; ?>
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?=$drawing?></svg>
            <?php if ($url!==''): ?></a><?php else: ?></span><?php endif; ?>
        <?php endforeach; ?>
        </nav>
    </div></footer>
    <?php
}
