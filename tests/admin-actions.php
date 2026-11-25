<?php
require dirname(__DIR__).'/system/admin-session.php';
$_SESSION=['csrf'=>'fixture-token'];
class System {public static function validPath($id) {return is_string($id)&&preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)===1;}}
define('DR',sys_get_temp_dir().'/sps-actions-'.bin2hex(random_bytes(8)));
$fixture=DR.'/data/modules/documents';mkdir($fixture,0700,true);
mkdir(DR.'/data/modules/jobs');mkdir(DR.'/data/modules/advantages');
file_put_contents($fixture.'/txt-42.dat','body');file_put_contents(DR.'/data/modules/jobs/txt-42.dat','body');
register_shutdown_function(static function() use($fixture) {
    unlink($fixture.'/txt-42.dat');unlink(DR.'/data/modules/jobs/txt-42.dat');
    foreach ([$fixture,DR.'/data/modules/jobs',DR.'/data/modules/advantages',DR.'/data/modules',DR.'/data',DR] as $dir) rmdir($dir);
});
$docRows=['42^Document^','43^Other^'];
function action_check(bool $ok,string $message): void {if (!$ok) throw new RuntimeException($message);}
$html=sps_admin_content_actions('documents',0,$docRows,'module.php?module=documents&act=editor&str=0');
action_check(substr_count($html,'class="sps-icon-action"')===5,'Five icons with visibility');
action_check(substr_count($html,'method="post"')===4,'Mutations use POST');
action_check(substr_count($html,'name="csrf" value="fixture-token"')===4,'CSRF on every mutation');
foreach (['dell','visibility','down_link'] as $act) action_check(str_contains($html,sps_admin_row_revision('documents',$fixture,$act,$docRows,0)),'Action-specific revision');
action_check(substr_count($html,' disabled')===1,'Boundary disabled');
action_check(substr_count($html,'onsubmit=')===1,'Delete confirmation');
action_check(str_contains($html,'data-icon="edit"') && str_contains($html,'&amp;act=editor'),'Edit link');
$text=sps_admin_button('test.php',[],'Текст');
action_check(str_contains($text,'<button type="submit">Текст</button>') && !str_contains($text,'data-icon='),'Text button remains usable');
$hidden=sps_admin_content_actions('advantages',1,['41^Other^','42^Inactive^/files/advantages/a.webp^hidden^','43^Other^'],'edit');
action_check(str_contains($hidden,'data-icon="eye"') && str_contains($hidden,'name="content_visibility" value="public"'),'Restore hidden competence');
action_check(str_contains($html,'data-icon="eye-off"') && str_contains($html,'name="content_visibility" value="hidden"'),'Hide active document');
$last=sps_admin_content_actions('jobs',0,['42^Example^','43^Other^'],'module.php?module=jobs&act=editor&str=0');
action_check(str_contains($last,'data-icon="down" title="Вниз" aria-label="Вниз" disabled'),'Last row');
action_check(strpos($html,'data-icon="up"')<strpos($html,'data-icon="down"')
    && strpos($html,'data-icon="down"')<strpos($html,'data-icon="edit"')
    && strpos($html,'data-icon="edit"')<strpos($html,'data-icon="delete"'),'Stable button order');
$link=sps_admin_icon_link('editor.php?page=abc&dub=1','copy','A " B');
action_check(str_contains($link,'&amp;dub=1') && str_contains($link,'A &quot; B'),'Escaped URL and tooltip');
$root=dirname(__DIR__).'/modules/';
$shared=file_get_contents($root.'publication/admin-editor.php');
action_check(substr_count($shared,'sps_admin_content_actions(')===1,'one publication row action renderer');
foreach (['newstape','jobs','scientific','events'] as $module) {
    $body=file_get_contents($root.$module.'/admin.php');
    action_check(str_contains($body,"sps_admin_publication_screen('".$module."'"),$module.' shared editor');
    action_check(!str_contains($body,'sps_admin_content_actions(') && !str_contains($body,'sps_admin_row_button('),$module.' no duplicate row actions');
}
$shared=file_get_contents(dirname(__DIR__).'/system/admin-catalog-editor.php');
action_check(substr_count($shared,'sps_admin_content_actions(')===1,'one catalog row action renderer');
foreach (['documents','experts','advantages','gratitude'] as $module) {
    $body=file_get_contents($root.$module.'/admin.php');
    action_check(str_contains($body,"sps_admin_catalog_screen('".$module."'"),$module.' shared catalog editor');
    action_check(!str_contains($body,'sps_admin_content_actions(') && !str_contains($body,'sps_admin_row_button('),$module.' no duplicate row actions');
}
echo "OK: shared row actions, eight content modules, POST/CSRF, revisions, confirmation and accessible labels.\n";
