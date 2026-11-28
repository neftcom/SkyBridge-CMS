<?php
if (!defined('DR')) {http_response_code(404);exit;}
header('Content-type: text/html; charset=utf-8');
header("Cache-Control: no-store, no-cache, must-revalidate");
header('X-XSS-Protection: 0');
$activ = basename(SELF, '.php');
require_once __DIR__.'/chrome.php';
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
if ($status === 'admin' && $activ!=='module' && $_SERVER['REQUEST_METHOD'] === 'GET'
    && !in_array($act, ['index','info','cfg','editor','add_block','sorting','pass','search','ai','factor','backups','history','text-files','storage','theme','new_link','editor_link','new_blok','editor_blok','audit','trash'],true)
    && !sps_same_origin()) { http_response_code(403); exit('Запрос отклонен.'); }
?>
<!doctype html><html lang="<?=cms_h(cms_locale())?>"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=sps_panel_h((($activ==='module' && isset(Module::registry()[$MODULE]['title']))?Module::registry()[$MODULE]['title']:cms_t('panel')).' · '.sps_panel_site_name())?></title>
<link rel="icon" href="<?=sps_site_is_generic()?'data:,':'/templates/sps-expert/assets/images/favicon.svg?v=779dc9f'?>"><link rel="stylesheet" href="/templates/admin/assets/style.min.css">
<script>
//Транслитерация кириллицы в URL
function urlRusLat(str) {
    <?php if($Config->idToLowerCase) echo'str = str.toLowerCase();';?>

    var cyr2latChars = new Array(
		['а', 'a'], ['б', 'b'], ['в', 'v'], ['г', 'g'],
		['д', 'd'],  ['е', 'e'], ['ё', 'yo'], ['ж', 'zh'], ['з', 'z'],
		['и', 'i'], ['й', 'j'], ['к', 'k'], ['л', 'l'],
		['м', 'm'],  ['н', 'n'], ['о', 'o'], ['п', 'p'],  ['р', 'r'],
		['с', 's'], ['т', 't'], ['у', 'u'], ['ф', 'f'],
		['х', 'h'],  ['ц', 'c'], ['ч', 'ch'],['ш', 'sh'], ['щ', 'shch'],
		['ъ', ''],  ['ы', 'y'], ['ь', ''],  ['э', 'e'], ['ю', 'yu'], ['я', 'ya'],
			
		['А', 'A'], ['Б', 'B'],  ['В', 'V'], ['Г', 'G'],
		['Д', 'D'], ['Е', 'E'], ['Ё', 'YO'],  ['Ж', 'ZH'], ['З', 'Z'],
		['И', 'I'], ['Й', 'J'],  ['К', 'K'], ['Л', 'L'],
		['М', 'M'], ['Н', 'N'], ['О', 'O'],  ['П', 'P'],  ['Р', 'R'],
		['С', 'S'], ['Т', 'T'],  ['У', 'U'], ['Ф', 'F'],
		['Х', 'H'], ['Ц', 'C'], ['Ч', 'CH'], ['Ш', 'SH'], ['Щ', 'SHCH'],
		['Ъ', ''],  ['Ы', 'Y'],
		['Ь', ''],
		['Э', 'E'],
		['Ю', 'YU'],
		['Я', 'YA'],
			
		['a', 'a'], ['b', 'b'], ['c', 'c'], ['d', 'd'], ['e', 'e'],
		['f', 'f'], ['g', 'g'], ['h', 'h'], ['i', 'i'], ['j', 'j'],
		['k', 'k'], ['l', 'l'], ['m', 'm'], ['n', 'n'], ['o', 'o'],
		['p', 'p'], ['q', 'q'], ['r', 'r'], ['s', 's'], ['t', 't'],
		['u', 'u'], ['v', 'v'], ['w', 'w'], ['x', 'x'], ['y', 'y'],
		['z', 'z'],
			
		['A', 'A'], ['B', 'B'], ['C', 'C'], ['D', 'D'],['E', 'E'],
		['F', 'F'],['G', 'G'],['H', 'H'],['I', 'I'],['J', 'J'],['K', 'K'],
		['L', 'L'], ['M', 'M'], ['N', 'N'], ['O', 'O'],['P', 'P'],
		['Q', 'Q'],['R', 'R'],['S', 'S'],['T', 'T'],['U', 'U'],['V', 'V'],
		['W', 'W'], ['X', 'X'], ['Y', 'Y'], ['Z', 'Z'],
			
		[' ', '<?php echo $Config->spaceCharacter==='-'?'-':'_';?>'],['0', '0'],['1', '1'],['2', '2'],['3', '3'],
		['4', '4'],['5', '5'],['6', '6'],['7', '7'],['8', '8'],['9', '9'],
		['-', '-']
    );

	var newStr = new String();
	
    for (var i = 0; i < str.length; i++) {
        var ch = str.charAt(i);
        var newCh = '';
        for (var j = 0; j < cyr2latChars.length; j++) {
            if (ch == cyr2latChars[j][0]) {
                newCh = cyr2latChars[j][1];
            }
        }
        // Если найдено совпадение, то добавляется соответствие, если нет - пустая строка
        newStr += newCh;
    }
    return newStr;
}
</script>
<?php
if ($status==='admin') {
    echo $ADMIN_HEAD_HTML;
    require_once DR.'/system/admin-presets.php';
    echo '<script type="application/json" id="sps-preset-catalog">'.sps_admin_preset_json().'</script>';
    echo '<script type="module" src="/templates/admin/assets/preset-fields.js?v=5"></script>';
}
?>
<link rel="stylesheet" href="/templates/admin/assets/panel.css?v=21">
</head><body class="sps-panel" id="body">
<?php
if ($status!=='admin') {
    if ($activ!=='index' && http_response_code()<400) http_response_code(403);
    sps_panel_login($loginNotice ?? '');echo '</body></html>';exit;
}
$panelActive=sps_panel_active($activ,$MODULE ?? null,$_GET['kind'] ?? null,$act);
?>
<a class="skip-nav" href="#main"><?=cms_h(cms_t('content'))?></a>
<header class="panel-top">
<a class="panel-brand" href="/" target="_blank" rel="noopener"><?php if (!sps_site_is_generic()): ?><img src="/templates/sps-expert/assets/images/favicon.svg?v=779dc9f" width="26" height="26" alt=""><?php endif; ?><?=cms_h(cms_t('site_link'))?> ↗</a>
<div class="panel-actions"><?=cms_language_switch()?>
<form id="admin-logout" action="out.php" method="post"><?=sps_admin_csrf_input()?><button type="submit"><?=cms_h(cms_t('logout'))?></button></form></div>
</header>
<div class="panel-frame"><nav class="panel-nav" aria-label="Панель управления">
<?php foreach (sps_panel_links() as $key=>[$title,$href,$icon]): ?>
<a href="<?=sps_panel_h($href)?>" <?=$panelActive===$key?'aria-current="page"':''?>><img src="/templates/admin/assets/menu/<?=sps_panel_h($icon)?>.svg" width="18" height="18" alt=""><?=sps_panel_h($title)?></a>
<?php endforeach;?></nav><main class="panel-main" id="main" tabindex="-1">
<?=sps_panel_context_html(sps_panel_context($activ,$act,$MODULE ?? null,$_GET['kind'] ?? null))?>
