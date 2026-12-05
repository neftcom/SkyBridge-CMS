<?php
// require returns a value without modifying the caller's local variables.
return (static function(bool $cmsRegistryRaw): array {
require_once __DIR__.'/core/locale.php';
require_once __DIR__.'/core/module-catalog.php';
require_once __DIR__.'/core/theme-contract.php';
require_once __DIR__.'/runtime-check.php';
// Deployment-owned registration. A directory or an uploaded file does not register code.
$registry=[
    'avatars'=>['purpose'=>'component','group'=>'Устройство сайта','hooks'=>['admin'],'optional'=>true,'writes'=>['index']],
    'ai-chat'=>['purpose'=>'standalone','group'=>'Каналы и сервисы','hooks'=>[],'optional'=>true],
    'content-blocks'=>['group'=>'Устройство сайта','hooks'=>[],'core'=>true,'internal'=>true],
    'news-digest'=>['purpose'=>'input','group'=>'Материалы','optional'=>true,'default_enabled'=>true,'hooks'=>['admin'],'views'=>['cfg','sources','filters','prompts','bot'],'writes'=>['index','addcfg','save_sources','save_filters','save_prompts','save_bot']],
    'contact-inbox'=>['purpose'=>'input','group'=>'Каналы и сервисы','optional'=>true,'default_enabled'=>true,'hooks'=>['admin'],'views'=>['cfg','public-contacts'],'writes'=>['index','addcfg','public-contacts']],
    'telegram'=>['purpose'=>'output','group'=>'Каналы и сервисы','optional'=>true,'default_enabled'=>true,'hooks'=>['admin'],'views'=>['cfg','assistant'],'writes'=>['index','addcfg','saveassistant']],
    'max'=>['purpose'=>'output','group'=>'Каналы и сервисы','optional'=>true,'default_enabled'=>true,'hooks'=>['admin'],'views'=>['cfg'],'writes'=>['index','addcfg']],
    'indexnow'=>['purpose'=>'output','group'=>'Устройство сайта','hooks'=>['admin','integration_system'],'views'=>['history'],'writes'=>['add','clear','review_events'],'optional'=>true],
    'base-minimal'=>['group'=>'Устройство сайта','hooks'=>['template'],'internal'=>true],
    'site-editor'=>['purpose'=>'component','group'=>'Ядро','hooks'=>[],'core'=>true,'internal'=>true],
    'file_manager'=>['group'=>'Ядро','hooks'=>[],'core'=>true,'internal'=>true],
    'diagnostics'=>['group'=>'Ядро','hooks'=>[],'core'=>true,'internal'=>true],
];


// The presentation catalog owns built-in block identities; a package owns its provider.
foreach(cms_presentation_catalog()['module_blocks'] as $id=>[$view]) {
    if (!isset($registry[$id])) throw new RuntimeException('Unknown presentation module.');
    $registry[$id]['block']=['provider'=>cms_package_relative($id).'/block.php','view'=>$view];
}

// Only the neutral theme is distributed by this branch.
$registry['base-minimal']['theme']=[
    'label'=>'Базовый — минимализм',
    'directory'=>'templates/base-minimal',
    'minimal'=>true,
    'layouts'=>[],
    'required_files'=>[
        ...cms_theme_required_files(),
        'system/site-origin.php'
    ]
];
$registry['base-minimal']['menus']=['left_menu'=>'0','right_menu'=>'0'];
// Administrative ownership is independent of the module's physical directory.
$workspaces=[
    'news-digest'=>['publications','imports','Импорт материалов'],
    'telegram'=>['publications','channels','Telegram'],
    'max'=>['publications','channels','MAX'],
    'contact-inbox'=>['contacts','inbox','Обращения'],
];
foreach ($workspaces as $id=>$area) $registry[$id]['workspace']=$area;
$technical=[
    'avatars'=>['index'],
    'news-digest'=>['cfg','sources','filters','prompts','bot'],
    'contact-inbox'=>['cfg'],'telegram'=>['cfg','assistant'],'max'=>['cfg'],
    'file_manager'=>['storage','upload','text-files','backups'],
    'site-editor'=>['ai','permissions','prompts'],'indexnow'=>['index','history'],
];
foreach ($technical as $id=>$views) $registry[$id]['technical']=array_combine($views,$views);
// Direct HTTP handlers and their allowed methods. Include-only hooks have no HTTP route.
$registry['telegram']['http']=['assistant-hook.php'=>['public','POST']];
$registry['news-digest']['http']=['run.php'=>['admin','POST'],'telegram-hook.php'=>['public','POST']];
// A technical tab may use an existing protected controller. Its canonical URL
// and owner are declared here, instead of duplicating settings screens.
$registry['file_manager']['technical_routes']=[
    'storage'=>'core.php?view=file_settings','upload'=>'core.php?view=file_upload',
    'text-files'=>'core.php?view=text_files','backups'=>'core.php?view=backup_files'];
$registry['file_manager']['work_url']='files.php';
$registry['ai-chat']['work_url']='core.php?view=blocks';
$registry['content-blocks']['work_url']='core.php?view=blocks';
$registry['site-editor']['technical_routes']=['ai'=>'core.php?view=ai_connections','permissions'=>'core.php?view=ai_permissions','prompts'=>'core.php?view=ai_prompts'];

// Explicit integration relationships; a related optional service is not a
// hard prerequisite for a public page. No implicit cascading activation.
$relations=[
    'news-digest'=>['site-editor'=>'Модель ИИ'],
    'contact-inbox'=>['telegram'=>'Канал доставки','max'=>'Канал доставки'],
    'telegram'=>['contact-inbox'=>'Обращения','site-editor'=>'ИИ-помощник'],
    'max'=>['contact-inbox'=>'Обращения'],
    'site-editor'=>['file_manager'=>'Выбор вложений'],
    'file_manager'=>['site-editor'=>'Файлы редактора']
];
$health=[
    'avatars'=>['modules/avatars/model.php','modules/avatars/catalog.php','system/core/account-avatar.php'],
    'ai-chat'=>['modules/ai-chat/model.php','modules/ai-chat/actions.php','modules/ai-chat/format.php','modules/ai-chat/schema.sql','modules/ai-chat/guest.php','modules/ai-chat/block.php','templates/base-minimal/blocks/chat.php','system/ai/client.php','system/ai/profiles.php','system/ai/providers.php','system/ai/connection.php'],
    'content-blocks'=>['system/core/content-blocks/block.php','templates/base-minimal/blocks/text.php'],
    'news-digest'=>['system/telegram-webhook.php','system/messaging/telegram.php','modules/news-digest/model.php','modules/news-digest/search-policy.php','modules/news-digest/dedup.php','modules/news-digest/settings-panel.php','modules/news-digest/admin.js','modules/news-digest/actions.php','modules/news-digest/drafts.php'],
    'telegram'=>['system/telegram-webhook.php','system/bot-credentials.php','system/bot-network.php','system/messaging/telegram.php','modules/telegram/assistant.php','modules/telegram/assistant-state.php','modules/telegram/assistant-connection.php','system/messaging/service.php','system/messaging/publication.php','system/messaging/admin-publication.php'],
    'max'=>['system/bot-credentials.php','system/bot-network.php','system/messaging/max.php','system/messaging/service.php','system/messaging/publication.php','system/messaging/admin-publication.php'],
    'contact-inbox'=>['modules/contact-inbox/delivery.php','modules/contact-inbox/public.php','system/messaging/service.php','system/messaging/max.php','system/messaging/telegram.php'],
    'site-editor'=>['system/core/site-editor/theme-draft-tools.php','system/core/site-editor/translate-label.php','templates/admin/assets/locale-translate.js','templates/base-minimal/components/wysiwyg.php','templates/base-minimal/components/photo-dialog.php','system/core/site-editor/theme-editor.php','system/core/site-editor/settings.php','vid/editor-format.php','vid/editor-draft.php','system/ai/client.php','templates/admin/assets/wysiwyg/editor.js','system/ai/profiles.php','system/ai/providers.php','system/ai/connection.php','system/core/site-editor/prompts-panel.php','system/ai/prompts.php'],
    'file_manager'=>['templates/base-minimal/components/media-picker.php','templates/base-minimal/components/file-upload.php','templates/base-minimal/components/field-control.php','system/core/files.php','system/core/file-policy.php','system/core/media-references.php','vid/upload.php','vid/file-picker.php','system/core/file_manager/admin-panel.php','system/core/file_manager/maintenance.php','system/media-admin.php','system/media-list-view.php','system/media-resume.php','system/content-backup.php','system/backup-retention.php','vid/files.php','system/core/file_manager/storage-settings.php','system/core/file_manager/text-files.php','system/core/file_manager/backup-settings.php'],
    'indexnow'=>['modules/indexnow/client.php']
];
$features=[
    'ai-chat'=>['transport'],
    'news-digest'=>['transport','editor','unicode'],
    'telegram'=>['transport','unicode'],'max'=>['transport'],'contact-inbox'=>[],
    'indexnow'=>['transport']
];
$coreExtensions=['avatars'=>['pdo_sqlite'],'ai-chat'=>['pdo_sqlite'],'news-digest'=>['iconv']];
$packages=cms_module_discovery()['packages'];
foreach ($registry as $id=>&$definition) {
    $definition['builtin']=true;
    $definition['relations']=$relations[$id] ?? [];
    $definition['health_files']=$health[$id] ?? [];
    $definition['extensions']=[...($coreExtensions[$id]??[]),...sps_runtime_feature_extensions($features[$id]??[])];
    $definition['title']=$id;$definition['description']='';
    if (empty($cmsRegistryRaw)) {
        $definition['title']=cms_mt($id,'title',$id);
        $definition['description']=cms_mt($id,'description',$id);
        foreach ($definition['technical'] ?? [] as $key=>$label) $definition['technical'][$key]=cms_mt($id,'technical.'.$key,$key);
    }
    $package=$packages[$id]??null;
    $definition['function_actions']=$package['function_actions']??[];
    $definition['function_settings']=$package['function_settings']??[];
    $definition['schema_version']=$package['schema_version']??null;
    $definition['storage']=$package['storage']??null;
    $definition['requires']=$package['requires']??[];
    $definition['capabilities']=$package['capabilities']??[];
    $definition['uses']=$package['uses']??[];
    if (is_array($package)) {
        foreach(cms_module_required_members($package) as $member) $definition['health_files'][]=cms_package_relative($id).'/'.$member;
        array_push($definition['health_files'],...cms_module_template_files($package));
    }
    if (($package['capabilities']['media']['source']??null)==='catalog') {
        $definition['health_files'][]='modules/'.$id.'/media.php';
    }
}
unset($definition);
// A locally deployed, valid manifest can register a new optional module
// without changing the engine or the built-in registry.
foreach($packages as $id=>$package) {
    if (isset($registry[$id])) continue;
    try {
        $definition=cms_module_extension_definition($package);
        // Distribution default, not a hard dependency. An installed package
        // may still be disabled explicitly; absent packages are not registered.
        if (in_array($id,['sitemap','feeds'],true)) $definition['default_enabled']=true;
        $definition['function_actions']=$package['function_actions']??[];
        $definition['function_settings']=$package['function_settings']??[];
        if (empty($cmsRegistryRaw)) {
            $definition['title']=cms_mt($id,'title',$definition['title']);
            $definition['description']=cms_mt($id,'description',$definition['description']);
            foreach ($definition['technical']??[] as $key=>$label) $definition['technical'][$key]=cms_mt($id,'technical.'.$key,$label);
        }
        $definition['capabilities']=$package['capabilities'];
        $definition['uses']=$package['uses'];
        // Generic extension definition already owns its required package members.
        if (($package['capabilities']['media']['source']??null)==='catalog') $definition['health_files'][]='modules/'.$id.'/media.php';
        $registry[$id]=$definition;
    } catch(Throwable $e) {error_log('CMS: invalid extension manifest '.$id);}
}
return $registry;
})(!empty($cmsRegistryRaw));
