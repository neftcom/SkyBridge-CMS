<?php
require_once __DIR__.'/core/locale.php';
require_once __DIR__.'/core/module-catalog.php';
// Deployment-owned registration. A directory or an uploaded file does not register code.
$listEdit=['add_block','editor'];
$listWrite=['addblock','edblock','dell','up_link','down_link'];
$cards=static function($title,$hooks,$views=[],$writes=[]) use($listEdit,$listWrite) {
    return ['title'=>$title,'group'=>'Материалы','hooks'=>array_merge(['admin'],$hooks),
        'views'=>array_merge($listEdit,$views),'writes'=>array_merge($listWrite,$writes)];
};
$registry=[
    'newstape'=>$cards('Новости',['integration_page'],['cfg','info'],['addcfg']),
    'jobs'=>$cards('Проекты',['integration_page'],['cfg','info'],['addcfg']),
    'scientific'=>$cards('Исследования',['integration_page'],['cfg','info'],['addcfg']),
    'events'=>$cards('События',['integration_page'],['cfg','info'],['addcfg']),
    'documents'=>$cards('Документы',['integration_page'],['cfg'],['visibility','addcfg']),
    'experts'=>['title'=>'Профили','group'=>'Материалы','hooks'=>['admin'],'views'=>['fields','profile','translation'],'writes'=>['save_collection','save_field','save_profile','delete_profile','save_translation'],'optional'=>true,'block'=>['provider'=>'modules/experts/block.php','view'=>'profiles']],
    'gallery'=>['title'=>'Галерея','group'=>'Материалы','hooks'=>['admin'],'writes'=>['save_album','save_item','delete_item'],'optional'=>true,'block'=>['provider'=>'modules/gallery/block.php','view'=>'gallery']],
    'ai-chat'=>['title'=>'Чат с ИИ','group'=>'Каналы и сервисы','hooks'=>[],'optional'=>true,'block'=>['provider'=>'modules/ai-chat/block.php','view'=>'chat']],
    'forum'=>['title'=>'Форум','group'=>'Каналы и сервисы','hooks'=>['admin'],'writes'=>['moderate'],'optional'=>true,'block'=>['provider'=>'modules/forum/block.php','view'=>'forum']],
    'content-blocks'=>['title'=>'Текстовые блоки','group'=>'Устройство сайта','hooks'=>[],'optional'=>true,'block'=>['provider'=>'modules/content-blocks/block.php','view'=>'text']],
    'advantages'=>$cards('Компетенции',[],[],['visibility']),
    'gratitude'=>$cards('Отзывы',['integration_page'],['cfg'],['addcfg']),
    'news-digest'=>['title'=>'Подбор новостей','group'=>'Каналы и сервисы','hooks'=>['admin'],'views'=>['cfg','sources','filters','prompts','bot'],'writes'=>['index','addcfg','save_sources','save_filters','save_prompts','save_bot']],
    'contact-inbox'=>['title'=>'Обращения','group'=>'Каналы и сервисы','hooks'=>['admin'],'views'=>['cfg','requisites'],'writes'=>['index','addcfg','save_requisites']],
    'telegram'=>['title'=>'Telegram','group'=>'Каналы и сервисы','hooks'=>['admin'],'views'=>['cfg','assistant'],'writes'=>['index','addcfg','saveassistant']],
    'max'=>['title'=>'MAX','group'=>'Каналы и сервисы','hooks'=>['admin'],'views'=>['cfg'],'writes'=>['index','addcfg']],
    'publication'=>['title'=>'Публикации и ленты','group'=>'Каналы и сервисы','hooks'=>['admin'],'views'=>['cfg','feeds'],'writes'=>['showcase','save_showcase','save_feeds']],
    'indexnow'=>['title'=>'IndexNow','group'=>'Каналы и сервисы','hooks'=>['admin','integration_system'],'views'=>['history'],'writes'=>['add','clear'],'optional'=>true],
    'mod.sitemap'=>['title'=>'Карта сайта','group'=>'Устройство сайта','hooks'=>[],'optional'=>true,'block'=>['provider'=>'modules/mod.sitemap/block.php','view'=>'sitemap']],
    'snippets'=>['title'=>'Текстовые фрагменты','group'=>'Устройство сайта','hooks'=>['integration_system','admin'],'views'=>['add','edit'],'writes'=>['add2','edit2','dell']],
    'sps-expert'=>['title'=>'Настройки оформления','group'=>'Устройство сайта','hooks'=>['integration_system','admin'],'views'=>['dop'],'writes'=>['settings','adddop']],
    'base-minimal'=>['title'=>'Базовый минималистичный шаблон','group'=>'Устройство сайта','hooks'=>['template'],'internal'=>true],
    'base-minimal.contacts'=>['title'=>'Базовая форма обратной связи','group'=>'Устройство сайта','hooks'=>['template'],'internal'=>true],
    'site-editor'=>['title'=>'Редактор WYSIWYG','group'=>'Ядро','hooks'=>[],'core'=>true],
    'file_manager'=>['title'=>'Файловый менеджер','group'=>'Устройство сайта','hooks'=>[],'core'=>true],
];

// The material modules expose the same registered block contract.
foreach (['newstape','jobs','scientific','events','documents','advantages','gratitude'] as $id) {
    $registry[$id]['block']=['provider'=>'modules/'.$id.'/block.php','view'=>'materials'];
    array_push($registry[$id]['views'],'catalogs','classification','metadata');
    array_push($registry[$id]['writes'],'save_catalog','delete_catalog','save_category','delete_category','save_material_field','delete_material_field','save_metadata');
}

// Shared include-only hooks. Public HTTP endpoints remain module-specific.
foreach (['newstape','jobs','scientific','events'] as $id)
    $registry[$id]['hook_files']=['admin'=>'modules/publication/admin.php','integration_page'=>'modules/publication/integration_page.php'];
foreach (['documents','advantages','gratitude'] as $id)
    $registry[$id]['hook_files']=['admin'=>'system/admin-catalog.php'];
$registry['max']['hook_files']=['admin'=>'modules/telegram/admin.php'];

// Only the neutral theme is distributed by this branch.
$registry['base-minimal']['theme']=[
    'label'=>'Базовый — минимализм',
    'directory'=>'templates/base-minimal',
    'minimal'=>true,
    'layouts'=>['base-minimal.contacts'=>'Страница с формой обратной связи'],
    'layout_aliases'=>['sps-expert.contacts'=>'base-minimal.contacts'],
    'required_files'=>[
        'templates/base-minimal/style.css','templates/base-minimal/chrome.php',
        'templates/base-minimal/page.php','templates/base-minimal/search.php',
        'templates/base-minimal/publication.php','templates/base-minimal/contact.php',
        'modules/base-minimal.contacts/template.php','modules/contact-inbox/send.php','system/site-origin.php'
    ]
];
foreach (['base-minimal','base-minimal.contacts'] as $id)
    $registry[$id]['menus']=['left_menu'=>'0','right_menu'=>'0'];
$descriptions=[
    'newstape'=>'Редактирование новостей, обложек, вложений и лент.',
    'jobs'=>'Каталог выполненных работ, тематики и фотографии объектов.',
    'scientific'=>'Научные публикации, тематические иллюстрации и архив.',
    'events'=>'Анонсы мероприятий, публикации и ленты.',
    'documents'=>'Документы сайта, категории и управление доступностью.',
    'experts'=>'Универсальные каталоги с настраиваемыми полями.',
    'advantages'=>'Компетенции компании и их вывод на сайте.',
    'gratitude'=>'Отзывы и благодарственные письма.',
    'news-digest'=>'Источники, тематический отбор ИИ, черновики и согласование.',
    'contact-inbox'=>'Обращения, каналы доставки и реквизиты.',
    'telegram'=>'Подключение канала Telegram и публикация материалов.',
    'max'=>'Подключение канала MAX и публикация материалов.',
    'publication'=>'Состав и оформление витрины, стандартные и собственные RSS/JSON-ленты, ссылки в подвале.',
    'indexnow'=>'Уведомления поисковых систем об обновлениях сайта.',
    'mod.sitemap'=>'Вывод публичной карты сайта, формируемой ядром, на выбранной странице.',
    'snippets'=>'Управляемые текстовые и графические фрагменты.',
    'sps-expert'=>'Общие настройки оформления и параметры вывода.',
    'base-minimal'=>'Нейтральное оформление без фирменных изображений, с текстовым названием и адаптивной навигацией.',
    'base-minimal.contacts'=>'Нейтральная страница с общей формой обратной связи.',
    'site-editor'=>'Редактор страниц и статей, предпросмотр, черновики и ИИ.',
    'file_manager'=>'Файлы сайта, загрузка, выбор изображений и управление хранилищем.'
];
foreach ($descriptions as $id=>$description) $registry[$id]['description']=$description;
// Administrative ownership is independent of the module's physical directory.
$workspaces=[
    'newstape'=>['publications','news','Новости'],
    'news-digest'=>['publications','news','Подбор новостей'],
    'jobs'=>['publications','jobs','Проекты'],
    'scientific'=>['publications','scientific','Исследования'],
    'events'=>['publications','events','Анонсы'],
    'publication'=>['publications','showcase','Витрина'],
    'telegram'=>['publications','channels','Telegram'],
    'max'=>['publications','channels','MAX'],
    'documents'=>['materials','documents','Документы'],
    'experts'=>['materials','experts','Профили'],
    'advantages'=>['materials','advantages','Компетенции'],
    'gratitude'=>['materials','gratitude','Отзывы'],
    'snippets'=>['materials','snippets','Текстовые фрагменты'],
    'contact-inbox'=>['contacts','inbox','Обращения'],
];
foreach ($workspaces as $id=>$area) $registry[$id]['workspace']=$area;
$technical=[
    'newstape'=>['cfg'=>'Настройки','info'=>'RSS и JSON'],
    'jobs'=>['cfg'=>'Настройки','info'=>'RSS и JSON'],
    'scientific'=>['cfg'=>'Настройки','info'=>'RSS и JSON'],
    'events'=>['cfg'=>'Настройки','info'=>'RSS и JSON'],
    'documents'=>['cfg'=>'Настройки каталогов'],
    'experts'=>['fields'=>'Поля'],
    'gratitude'=>['cfg'=>'Настройки'],
    'news-digest'=>['cfg'=>'Настройки','sources'=>'Источники','filters'=>'Фильтры','prompts'=>'Промты ИИ','bot'=>'Telegram'],
    'publication'=>['cfg'=>'Витрина','feeds'=>'Ленты'],
    'contact-inbox'=>['cfg'=>'Каналы доставки'],
    'telegram'=>['cfg'=>'Подключение канала','assistant'=>'ИИ-помощник'],
    'max'=>['cfg'=>'Подключение канала'],
    'sps-expert'=>['theme'=>'Выбор оформления','index'=>'Общие настройки','dop'=>'Дополнительные'],
    'file_manager'=>['storage'=>'Хранилище','upload'=>'Загрузка','text-files'=>'Служебные файлы','backups'=>'Резервные копии'],
    'site-editor'=>['ai'=>'Подключения ИИ','prompts'=>'Промты ИИ'],
    'indexnow'=>['index'=>'Управление','history'=>'История'],
];
foreach ($technical as $id=>$views) $registry[$id]['technical']=$views;
// Direct HTTP handlers and their allowed methods. Include-only hooks have no HTTP route.
$registry['file_manager']['http']=['index.php'=>['admin','GET','POST']];
$registry['newstape']['http']=['search.php'=>['admin','GET']];
$registry['telegram']['http']=['assistant-hook.php'=>['public','POST']];
$registry['news-digest']['http']=['run.php'=>['admin','POST'],'telegram-hook.php'=>['public','POST']];
$registry['site-editor']['http']=['format.php'=>['admin','POST'],'draft.php'=>['admin','POST']];
$registry['publication']['http']=['serve.php'=>['public','GET','HEAD']];
$registry['contact-inbox']['http']=['send.php'=>['public','POST']];
// A technical tab may use an existing protected controller. Its canonical URL
// and owner are declared here, instead of duplicating settings screens.
$registry['file_manager']['technical_routes']=[
    'storage'=>'setting.php?act=storage','upload'=>'setting.php?act=storage&view=upload',
    'text-files'=>'setting.php?act=text-files','backups'=>'setting.php?act=backups'];
$registry['file_manager']['work_url']='files.php';
$registry['gallery']['work_url']='module.php?module=gallery';
$registry['forum']['work_url']='module.php?module=forum';
$registry['ai-chat']['work_url']='core.php?view=blocks';
$registry['content-blocks']['work_url']='core.php?view=blocks';
$registry['mod.sitemap']['work_url']='core.php?view=blocks';
$registry['site-editor']['technical_routes']=['ai'=>'setting.php?act=ai','prompts'=>'setting.php?act=ai&view=prompts'];
$registry['sps-expert']['technical_routes']=['theme'=>'setting.php?act=theme'];

// Explicit integration relationships; a related optional service is not a
// hard prerequisite for a public page. No implicit cascading activation.
$relations=[
    'newstape'=>['publication'=>'Общий редактор публикаций и ленты','site-editor'=>'Редактор текста и черновики','news-digest'=>'Редакционная очередь','telegram'=>'Рассылка','max'=>'Рассылка'],
    'jobs'=>['publication'=>'Витрина и архив','site-editor'=>'Редактор текста'],
    'scientific'=>['publication'=>'Витрина и архив','site-editor'=>'Редактор текста','experts'=>'Связанные научные работы'],
    'events'=>['publication'=>'Архив и ленты','news-digest'=>'Подбор анонсов'],
    'documents'=>['file_manager'=>'Хранилище документов','sps-expert'=>'Вывод каталогов'],
    'experts'=>['file_manager'=>'Файлы и изображения'],
    'gallery'=>['file_manager'=>'Общее файловое хранилище'],
    'advantages'=>['sps-expert'=>'Каталог услуг','file_manager'=>'Иллюстрации'],
    'gratitude'=>['sps-expert'=>'Блок отзывов','file_manager'=>'Сканы'],
    'news-digest'=>['newstape'=>'Согласование и публикация','events'=>'Анонсы','site-editor'=>'Модель ИИ','telegram'=>'Отдельный бот сбора'],
    'contact-inbox'=>['telegram'=>'Канал доставки','max'=>'Канал доставки'],
    'telegram'=>['newstape'=>'Публикации','contact-inbox'=>'Обращения','site-editor'=>'ИИ-помощник'],
    'max'=>['newstape'=>'Публикации','contact-inbox'=>'Обращения','telegram'=>'Общий код подключения'],
    'publication'=>['newstape'=>'Новости','jobs'=>'Работы','scientific'=>'Научные публикации','events'=>'Анонсы'],
    'snippets'=>['sps-expert'=>'Блоки шаблона'],
    'sps-expert'=>['publication'=>'Витрина','documents'=>'Документы','experts'=>'Специалисты','gratitude'=>'Отзывы','advantages'=>'Компетенции','contact-inbox'=>'Контакты'],
    'site-editor'=>['file_manager'=>'Выбор вложений'],
    'file_manager'=>['documents'=>'Файлы документов','publication'=>'Вложения публикаций','site-editor'=>'Файлы редактора']
];
$health=[
    'ai-chat'=>['modules/ai-chat/model.php','modules/ai-chat/schema.sql','modules/ai-chat/block.php','templates/base-minimal/blocks/chat.php','system/ai/client.php','system/ai/profiles.php'],
    'gallery'=>['modules/gallery/model.php','modules/gallery/schema.sql','modules/gallery/block.php','templates/admin/gallery.php','templates/base-minimal/blocks/gallery.php'],
    'forum'=>['modules/forum/model.php','modules/forum/schema.sql','modules/forum/block.php','templates/admin/forum.php','templates/base-minimal/blocks/forum.php'],
    'experts'=>['modules/experts/model.php','modules/experts/schema.sql','modules/experts/block.php','templates/admin/profiles.php','templates/base-minimal/blocks/profiles.php'],
    'content-blocks'=>['modules/content-blocks/block.php','templates/base-minimal/blocks/text.php'],
    'publication'=>['modules/publication/catalog.php','modules/publication/feeds.php','modules/publication/output-settings.php','modules/publication/output-admin.php','modules/publication/views.php','modules/publication/public-pages.php'],
    'news-digest'=>['modules/news-digest/model.php','modules/news-digest/search-policy.php','modules/news-digest/dedup.php','modules/news-digest/settings-panel.php','modules/news-digest/admin.js','modules/news-digest/actions.php','modules/news-digest/drafts.php'],
    'telegram'=>['system/bot-credentials.php','system/bot-network.php','modules/telegram/client.php','modules/telegram/assistant.php','modules/telegram/assistant-state.php','modules/telegram/assistant-connection.php'],
    'max'=>['system/bot-credentials.php','system/bot-network.php','modules/max/client.php'],
    'contact-inbox'=>['modules/contact-inbox/delivery.php','modules/contact-inbox/public.php'],
    'site-editor'=>['modules/site-editor/settings.php','system/ai/client.php','templates/admin/assets/wysiwyg/editor.js','system/ai/profiles.php','modules/site-editor/prompts-panel.php','system/ai/prompts.php'],
    'file_manager'=>['system/core/files.php','system/core/file-policy.php','system/core/media-references.php','vid/upload.php','modules/file_manager/admin-panel.php','modules/file_manager/maintenance.php','system/media-admin.php','system/media-list-view.php','system/media-resume.php','system/content-backup.php','system/backup-retention.php','vid/files.php','vid/include/storage.php','vid/include/backups.php'],
    'sps-expert'=>['templates/base-minimal/chrome.php','templates/base-minimal/style.css','modules/sps-expert/sections.php','modules/sps-expert/page-tabs.php','vid/include/settings-theme.php'],
    'mod.sitemap'=>['system/core/sitemap.php','modules/mod.sitemap/block.php','templates/base-minimal/blocks/sitemap.php']
];
$extensions=[
    'ai-chat'=>['pdo_sqlite','curl'],
    'gallery'=>['pdo_sqlite','fileinfo'],'forum'=>['pdo_sqlite'],
    'news-digest'=>['curl','dom','mbstring','simplexml'],
    'telegram'=>['curl','mbstring'],'max'=>['curl'],'contact-inbox'=>[],
    'experts'=>['pdo_sqlite'],'site-editor'=>['curl','dom','mbstring'],'file_manager'=>['fileinfo','gd','zip'],
    'publication'=>['dom','mbstring'],'indexnow'=>[]
];
foreach ($registry as $id=>&$definition) {
    $definition['relations']=$relations[$id] ?? [];
    $definition['health_files']=$health[$id] ?? [];
    if (($definition['block']['view']??null)==='materials') $definition['health_files'][]='modules/publication/block-model.php';
    $definition['extensions']=$extensions[$id] ?? [];
    if (empty($cmsRegistryRaw)) {
        $definition['title']=cms_mt($id,'title',$definition['title']);
        $definition['description']=cms_mt($id,'description',$definition['description'] ?? '');
        foreach ($definition['technical'] ?? [] as $key=>$label) $definition['technical'][$key]=cms_mt($id,'technical.'.$key,$label);
    }
}
unset($definition);
$packages=cms_module_discovery()['packages'];
foreach($registry as $id=>&$definition) {
    $package=$packages[$id]??null;
    $definition['schema_version']=$package['schema_version']??null;
    $definition['storage']=$package['storage']??null;
    $definition['requires']=$package['requires']??[];
    $definition['capabilities']=$package['capabilities']??[];
    $definition['uses']=$package['uses']??[];
    if (($package['capabilities']['media']['source']??null)==='catalog') {
        $definition['health_files'][]='modules/'.$id.'/media.php';
        if (($definition['block']['view']??null)==='materials') $definition['health_files'][]='modules/publication/media-contract.php';
    }
}
unset($definition);
// A locally deployed, valid manifest can register a new optional module
// without changing the engine or the built-in registry.
foreach($packages as $id=>$package) {
    if (isset($registry[$id])) continue;
    try {
        $definition=cms_module_extension_definition($package);
        if (empty($cmsRegistryRaw)) {
            $definition['title']=cms_mt($id,'title',$definition['title']);
            $definition['description']=cms_mt($id,'description',$definition['description']);
        }
        $definition['capabilities']=$package['capabilities'];
        $definition['uses']=$package['uses'];
        if (($package['capabilities']['media']['source']??null)==='catalog') $definition['health_files'][]='modules/'.$id.'/media.php';
        $registry[$id]=$definition;
    } catch(Throwable $e) {error_log('CMS: invalid extension manifest '.$id);}
}
return $registry;
