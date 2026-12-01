<!doctype html><html lang="<?=$escape($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>SkyBridge CMS</title>
<link rel="stylesheet" href="/templates/admin/assets/style.min.css"><link rel="stylesheet" href="/templates/admin/assets/panel.css"></head>
<body class="sps-panel"><main class="login-screen"><section class="login-card site-builder-setup">
<h1>SkyBridge CMS</h1><p role="alert"><?=$escape($heading)?></p>
<ul lang="ru"><?php foreach($report['checks'] as $check): if($check['status']!=='error') continue; ?>
<li><strong><?=$escape($check['label'])?></strong> · <?=$escape($check['detail'])?></li><?php endforeach; ?></ul>
<a href="/install/"><?=$escape($retry)?></a></section></main></body></html>
