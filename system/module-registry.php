<?php
// Deployment-owned registration. A directory or an uploaded file does not register code.
$listEdit=['add_block','editor'];
$listWrite=['addblock','edblock','dell','up_link','down_link'];
$cards=static function($title,$hooks,$views=[],$writes=[]) use($listEdit,$listWrite) {
    return ['title'=>$title,'group'=>'Материалы','hooks'=>array_merge(['admin'],$hooks),
        'views'=>array_merge($listEdit,$views),'writes'=>array_merge($listWrite,$writes)];
};
$registry=[
    'newstape'=>$cards('Новости',['integration_page'],['cfg','info'],['addcfg']),
    'jobs'=>$cards('Наши работы',['integration_page'],['cfg','info'],['addcfg']),
    'scientific'=>$cards('Научные разработки',['integration_page'],['cfg','info'],['addcfg']),
    'events'=>$cards('События',['integration_page'],['cfg','info'],['addcfg']),
    'documents'=>$cards('Документы',['integration_page'],['cfg'],['visibility','addcfg']),
    'experts'=>$cards('Специалисты',['integration_page'],['settings'],['addsettings']),
    'advantages'=>$cards('Компетенции',[],[],['visibility']),
    'gratitude'=>$cards('Отзывы',['integration_page'],['cfg'],['addcfg']),
    'news-digest'=>['title'=>'Подбор новостей','group'=>'Каналы и сервисы','hooks'=>['admin'],'views'=>['cfg','sources','filters','prompts','bot'],'writes'=>['index','addcfg','save_sources','save_filters','save_prompts','save_bot']],
    'contact-inbox'=>['title'=>'Обращения','group'=>'Каналы и сервисы','hooks'=>['admin'],'views'=>['cfg','requisites'],'writes'=>['index','addcfg','save_requisites']],
    'telegram'=>['title'=>'Telegram','group'=>'Каналы и сервисы','hooks'=>['admin'],'views'=>['cfg','assistant'],'writes'=>['index','addcfg','saveassistant']],
    'max'=>['title'=>'MAX','group'=>'Каналы и сервисы','hooks'=>['admin'],'views'=>['cfg'],'writes'=>['index','addcfg']],
    'publication'=>['title'=>'Публикации и ленты','group'=>'Каналы и сервисы','hooks'=>['admin'],'views'=>['cfg','feeds'],'writes'=>['showcase','save_showcase','save_feeds']],
    'indexnow'=>['title'=>'IndexNow','group'=>'Каналы и сервисы','hooks'=>['admin','integration_system'],'views'=>['history'],'writes'=>['add','clear'],'optional'=>true],
    'mod.sitemap'=>['title'=>'Карта сайта','group'=>'Устройство сайта','hooks'=>['admin','integration_page'],'views'=>['cfg'],'writes'=>['addcfg']],
    'snippets'=>['title'=>'Текстовые фрагменты','group'=>'Устройство сайта','hooks'=>['integration_system','admin'],'views'=>['add','edit'],'writes'=>['add2','edit2','dell']],
    'sps-expert'=>['title'=>'Шаблон сайта','group'=>'Устройство сайта','hooks'=>['integration_system','template','admin'],'views'=>['dop'],'writes'=>['settings','adddop']],
    'sps-expert-industrial'=>['title'=>'Промышленный шаблон','group'=>'Устройство сайта','hooks'=>['template'],'internal'=>true],
    'base-minimal'=>['title'=>'Базовый минималистичный шаблон','group'=>'Устройство сайта','hooks'=>['template'],'internal'=>true],
    'base-minimal.contacts'=>['title'=>'Базовая форма обратной связи','group'=>'Устройство сайта','hooks'=>['template'],'internal'=>true],
    'sps-expert.home'=>['title'=>'Макет главной страницы','group'=>'Устройство сайта','hooks'=>['template','integration_page']],
    'sps-expert.contacts'=>['title'=>'Макет контактов','group'=>'Устройство сайта','hooks'=>['template']],
    'site-editor'=>['title'=>'Редактор текста','group'=>'Устройство сайта','hooks'=>['wysiwyg']],
    'file_manager'=>['title'=>'Файловый менеджер','group'=>'Устройство сайта','hooks'=>[]],
];

// Shared include-only hooks. Public HTTP endpoints remain module-specific.
foreach (['newstape','jobs','scientific','events'] as $id)
    $registry[$id]['hook_files']=['admin'=>'modules/publication/admin.php','integration_page'=>'modules/publication/integration_page.php'];
foreach (['documents','experts','advantages','gratitude'] as $id)
    $registry[$id]['hook_files']=['admin'=>'system/admin-catalog.php'];
$registry['max']['hook_files']=['admin'=>'modules/telegram/admin.php'];

// A theme is a family of page layouts, not a list of template hooks.
// The legacy IDs remain valid layout/handler identifiers in existing page records.
$registry['sps-expert']['theme']=[
    'label'=>'СПС-Экспертиза',
    'directory'=>'templates/sps-expert',
    'layouts'=>[
        'sps-expert.home'=>'Главная страница',
        'sps-expert.contacts'=>'Контакты'
    ]
];
$registry['sps-expert-industrial']['theme']=[
    'label'=>'СПС-Экспертиза — индустриальный',
    'directory'=>'templates/sps-expert-industrial',
    'layouts'=>$registry['sps-expert']['theme']['layouts'],
    'required_files'=>[
        'templates/sps-expert-industrial/theme.css',
        'templates/sps-expert-industrial/header.php',
        'templates/sps-expert-industrial/home.php',
        'templates/sps-expert-industrial/hero.js',
        'templates/sps-expert/chrome.php',
        'templates/sps-expert/compact.css',
        'templates/sps-expert/page.php'
    ]
];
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
foreach (['sps-expert','sps-expert-industrial'] as $id)
    $registry[$id]['theme']['layout_aliases']=['base-minimal.contacts'=>'sps-expert.contacts'];
$registry['sps-expert.home']['internal']=true;
$registry['sps-expert.contacts']['internal']=true;
// Retain the three legacy template menu capabilities here, not in separate INI files.
foreach (['sps-expert','sps-expert-industrial','sps-expert.home','sps-expert.contacts','base-minimal','base-minimal.contacts'] as $id)
    $registry[$id]['menus']=['left_menu'=>'0','right_menu'=>'0'];
$descriptions=[
    'newstape'=>'Редактирование новостей, обложек, вложений и лент.',
    'jobs'=>'Каталог выполненных работ, тематики и фотографии объектов.',
    'scientific'=>'Научные публикации, тематические иллюстрации и архив.',
    'events'=>'Анонсы мероприятий, публикации и ленты.',
    'documents'=>'Документы сайта, категории и управление доступностью.',
    'experts'=>'Карточки специалистов и подтверждающие документы.',
    'advantages'=>'Компетенции компании и их вывод на сайте.',
    'gratitude'=>'Отзывы и благодарственные письма.',
    'news-digest'=>'Источники, тематический отбор ИИ, черновики и согласование.',
    'contact-inbox'=>'Обращения, каналы доставки и реквизиты.',
    'telegram'=>'Подключение канала Telegram и публикация материалов.',
    'max'=>'Подключение канала MAX и публикация материалов.',
    'publication'=>'Состав и оформление витрины, стандартные и собственные RSS/JSON-ленты, ссылки в подвале.',
    'indexnow'=>'Уведомления поисковых систем об обновлениях сайта.',
    'mod.sitemap'=>'Построение карты сайта по доступным страницам и материалам.',
    'snippets'=>'Управляемые текстовые и графические фрагменты.',
    'sps-expert'=>'Единый шаблон сайта, фирменное оформление и параметры вывода.',
    'sps-expert-industrial'=>'Индустриальный вариант оформления с отдельной главной и общими материалами сайта.',
    'base-minimal'=>'Нейтральное оформление без фирменных изображений, с текстовым названием и адаптивной навигацией.',
    'base-minimal.contacts'=>'Нейтральная страница с общей формой обратной связи.',
    'sps-expert.home'=>'Специализированный макет главной страницы единого шаблона.',
    'sps-expert.contacts'=>'Специализированный макет контактов и формы обращений.',
    'site-editor'=>'Редактор страниц и статей, предпросмотр, черновики и ИИ.',
    'file_manager'=>'Файлы сайта, загрузка, выбор изображений и управление хранилищем.'
];
foreach ($descriptions as $id=>$description) $registry[$id]['description']=$description;
// Administrative ownership is independent of the module's physical directory.
$workspaces=[
    'newstape'=>['publications','news','Новости'],
    'news-digest'=>['publications','news','Подбор новостей'],
    'jobs'=>['publications','jobs','Наши работы'],
    'scientific'=>['publications','scientific','Научная деятельность'],
    'events'=>['publications','events','Анонсы'],
    'publication'=>['publications','showcase','Витрина'],
    'telegram'=>['publications','channels','Telegram'],
    'max'=>['publications','channels','MAX'],
    'documents'=>['materials','documents','Документы'],
    'experts'=>['materials','experts','Специалисты'],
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
    'experts'=>['settings'=>'Настройки'],
    'gratitude'=>['cfg'=>'Настройки'],
    'news-digest'=>['cfg'=>'Настройки','sources'=>'Источники','filters'=>'Фильтры','prompts'=>'Промты ИИ','bot'=>'Telegram'],
    'publication'=>['cfg'=>'Витрина','feeds'=>'Ленты'],
    'contact-inbox'=>['cfg'=>'Каналы доставки'],
    'telegram'=>['cfg'=>'Подключение канала','assistant'=>'ИИ-помощник'],
    'max'=>['cfg'=>'Подключение канала'],
    'mod.sitemap'=>['index'=>'Состояние','cfg'=>'Настройки'],
    'sps-expert'=>['theme'=>'Выбор оформления','index'=>'Общие настройки','dop'=>'Дополнительные'],
    'file_manager'=>['storage'=>'Хранилище','upload'=>'Загрузка','text-files'=>'Служебные файлы','backups'=>'Резервные копии'],
    'site-editor'=>['ai'=>'Подключения ИИ','prompts'=>'Промты ИИ'],
    'indexnow'=>['index'=>'Управление','history'=>'История'],
];
foreach ($technical as $id=>$views) $registry[$id]['technical']=$views;
// Direct HTTP handlers and their allowed methods. Include-only hooks have no HTTP route.
$registry['file_manager']['http']=['index.php'=>['admin','GET','POST'],'upload.php'=>['admin','POST']];
$registry['newstape']['http']=['search.php'=>['admin','GET'],'upload-media.php'=>['admin','POST']];
$registry['telegram']['http']=['assistant-hook.php'=>['public','POST']];
$registry['news-digest']['http']=['run.php'=>['admin','POST'],'telegram-hook.php'=>['public','POST']];
$registry['site-editor']['http']=['format.php'=>['admin','POST'],'draft.php'=>['admin','POST'],'upload.php'=>['admin','POST']];
$registry['publication']['http']=['serve.php'=>['public','GET','HEAD']];
$registry['contact-inbox']['http']=['send.php'=>['public','POST']];
$registry['sps-expert.home']['http']=['send.php'=>['public','POST']];
$registry['sps-expert.contacts']['http']=['send.php'=>['public','POST']];
// A technical tab may use an existing protected controller. Its canonical URL
// and owner are declared here, instead of duplicating settings screens.
$registry['file_manager']['technical_routes']=[
    'storage'=>'setting.php?act=storage','upload'=>'setting.php?act=storage&view=upload',
    'text-files'=>'setting.php?act=text-files','backups'=>'setting.php?act=backups'];
$registry['file_manager']['work_url']='files.php';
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
    'experts'=>['documents'=>'Документы и подтверждения','scientific'=>'Публикации','file_manager'=>'Файлы'],
    'advantages'=>['sps-expert'=>'Каталог компетенций и главная страница','file_manager'=>'Иллюстрации'],
    'gratitude'=>['sps-expert'=>'Блок отзывов','file_manager'=>'Сканы'],
    'news-digest'=>['newstape'=>'Согласование и публикация','events'=>'Анонсы','site-editor'=>'Модель ИИ','telegram'=>'Отдельный бот сбора'],
    'contact-inbox'=>['telegram'=>'Канал доставки','max'=>'Канал доставки'],
    'telegram'=>['newstape'=>'Публикации','contact-inbox'=>'Обращения','site-editor'=>'ИИ-помощник'],
    'max'=>['newstape'=>'Публикации','contact-inbox'=>'Обращения','telegram'=>'Общий код подключения'],
    'publication'=>['newstape'=>'Новости','jobs'=>'Работы','scientific'=>'Научные публикации','events'=>'Анонсы'],
    'mod.sitemap'=>['publication'=>'Общий каталог публичных адресов'],
    'indexnow'=>['mod.sitemap'=>'Выбор адресов из карты'],
    'snippets'=>['sps-expert'=>'Блоки шаблона'],
    'sps-expert'=>['publication'=>'Витрина','documents'=>'Документы','experts'=>'Специалисты','gratitude'=>'Отзывы','advantages'=>'Компетенции','contact-inbox'=>'Контакты'],
    'site-editor'=>['file_manager'=>'Выбор вложений'],
    'file_manager'=>['documents'=>'Файлы документов','publication'=>'Вложения публикаций','site-editor'=>'Файлы редактора']
];
$health=[
    'publication'=>['modules/publication/catalog.php','modules/publication/feeds.php','modules/publication/output-settings.php','modules/publication/output-admin.php','modules/publication/views.php','modules/publication/public-pages.php'],
    'news-digest'=>['modules/news-digest/model.php','modules/news-digest/search-policy.php','modules/news-digest/dedup.php','modules/news-digest/settings-panel.php','modules/news-digest/admin.js','modules/news-digest/actions.php','modules/news-digest/drafts.php'],
    'telegram'=>['system/bot-credentials.php','system/bot-network.php','modules/telegram/client.php','modules/telegram/assistant.php','modules/telegram/assistant-state.php','modules/telegram/assistant-connection.php'],
    'max'=>['system/bot-credentials.php','system/bot-network.php','modules/max/client.php'],
    'contact-inbox'=>['modules/contact-inbox/delivery.php','modules/contact-inbox/public.php'],
    'site-editor'=>['modules/site-editor/settings.php','modules/site-editor/model-client.php','modules/site-editor/editor.js','modules/site-editor/profiles.php','modules/site-editor/prompts-panel.php','system/ai/prompts.php'],
    'file_manager'=>['modules/file_manager/admin-panel.php','modules/file_manager/maintenance.php','system/media-admin.php','system/media-list-view.php','system/media-resume.php','system/content-backup.php','system/backup-retention.php','vid/files.php','vid/include/storage.php','vid/include/backups.php'],
    'sps-expert'=>['templates/sps-expert/chrome.php','templates/sps-expert/compact.css','modules/sps-expert/sections.php','modules/sps-expert/page-tabs.php','vid/include/settings-theme.php'],
    'mod.sitemap'=>['modules/publication/catalog.php']
];
$extensions=[
    'news-digest'=>['curl','dom','mbstring','simplexml'],
    'telegram'=>['curl','mbstring'],'max'=>['curl'],'contact-inbox'=>[],
    'site-editor'=>['curl','dom','mbstring'],'file_manager'=>['fileinfo','gd','zip'],
    'publication'=>['dom','mbstring'],'indexnow'=>[]
];
foreach ($registry as $id=>&$definition) {
    $definition['relations']=$relations[$id] ?? [];
    $definition['health_files']=$health[$id] ?? [];
    $definition['extensions']=$extensions[$id] ?? [];
}
unset($definition);
return $registry;
