<!doctype html><html lang="<?=$escape($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>SkyBridge CMS</title>
<link rel="stylesheet" href="/templates/admin/assets/style.min.css"><link rel="stylesheet" href="/templates/admin/assets/panel.css"></head>
<body class="sps-panel"><main class="login-screen"><section class="login-card site-builder-setup">
<h1>SkyBridge CMS</h1><p role="alert"><?=$escape($heading)?></p>
<ul><?php foreach($report['checks'] as $check): if($check['status']!=='error') continue; [$label,$detail]=$requirements[$check['id']]??[$check['label'],$check['detail']]; ?>
<li><strong><?=$escape($label)?></strong> · <?=$escape($detail)?></li><?php endforeach; foreach($directories as $name): ?><li><?=$escape($permission)?> <code><?=$escape($name)?></code></li><?php endforeach; ?></ul>
<a href="/install/"><?=$escape($retry)?></a></section></main></body></html>
