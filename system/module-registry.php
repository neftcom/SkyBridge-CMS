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
    'documents'=>$cards('Документы',['integration_page']),
    'experts'=>$cards('Специалисты',['integration_page'],['settings'],['addsettings']),
    'advantages'=>$cards('Компетенции',[]),
    'gratitude'=>$cards('Отзывы',['integration_page'],['cfg'],['addcfg','feature']),
    'news-digest'=>['title'=>'Подбор новостей','group'=>'Каналы и сервисы','hooks'=>['admin'],'writes'=>['index']],
    'contact-inbox'=>['title'=>'Обращения','group'=>'Каналы и сервисы','hooks'=>['admin'],'writes'=>['index']],
    'telegram'=>['title'=>'Telegram','group'=>'Каналы и сервисы','hooks'=>['admin'],'writes'=>['index']],
    'max'=>['title'=>'MAX','group'=>'Каналы и сервисы','hooks'=>['admin'],'writes'=>['index']],
    'publication'=>['title'=>'Публикации и ленты','group'=>'Каналы и сервисы','hooks'=>['admin'],'writes'=>['showcase']],
    'indexnow'=>['title'=>'IndexNow','group'=>'Каналы и сервисы','hooks'=>['admin','integration_system'],'writes'=>['add','clear'],'optional'=>true],
    'mod.sitemap'=>['title'=>'Карта сайта','group'=>'Устройство сайта','hooks'=>['admin','integration_page'],'views'=>['cfg','sorting'],'writes'=>['addcfg','addsorting']],
    'snippets'=>['title'=>'Текстовые фрагменты','group'=>'Устройство сайта','hooks'=>['integration_system','admin'],'views'=>['add','edit'],'writes'=>['add2','edit2','dell']],
    'sps-expert'=>['title'=>'Шаблон сайта','group'=>'Устройство сайта','hooks'=>['integration_system','template','admin'],'views'=>['dop'],'writes'=>['settings','adddop']],
    'sps-expert.home'=>['title'=>'Главная страница','group'=>'Устройство сайта','hooks'=>['template','integration_page']],
    'sps-expert.contacts'=>['title'=>'Контакты','group'=>'Устройство сайта','hooks'=>['template']],
    'site-editor'=>['title'=>'Редактор текста','group'=>'Устройство сайта','hooks'=>['wysiwyg']],
    'file_manager'=>['title'=>'Файловый менеджер','group'=>'Устройство сайта','hooks'=>[]],
];

// Direct HTTP handlers and their allowed methods. Include-only hooks have no HTTP route.
$registry['file_manager']['http']=['index.php'=>['admin','GET','POST'],'upload.php'=>['admin','POST']];
$registry['newstape']['http']=['search.php'=>['admin','GET'],'upload-media.php'=>['admin','POST']];
$registry['news-digest']['http']=['run.php'=>['admin','POST'],'telegram-hook.php'=>['public','POST']];
$registry['site-editor']['http']=['format.php'=>['admin','POST']];
$registry['publication']['http']=['serve.php'=>['public','GET','HEAD']];
$registry['sps-expert.home']['http']=['send.php'=>['public','POST']];
$registry['sps-expert.contacts']['http']=['send.php'=>['public','POST']];
return $registry;
