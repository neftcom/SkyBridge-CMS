<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/admin-actions.php';
function action_check(bool $ok): void {if (!$ok) throw new LogicException('Admin action rendering failed.');}
action_check(sps_admin_visibility_icon(true)==='eye'&&sps_admin_visibility_icon(false)==='eye-off');
$link=sps_admin_icon_link('/edit?x="','edit','Edit "item"');
action_check(str_contains($link,'&quot;')&&str_contains($link,'aria-label=')&&str_contains($link,'<svg'));
action_check(str_contains(sps_admin_state_icon(false,'Disabled'),'role="img"'));
action_check(str_contains(sps_admin_action_group($link),'role="group"'));
try {sps_admin_icon_svg('unknown');throw new LogicException('Unknown icon accepted');}catch(InvalidArgumentException $expected){}
echo "PASS: shared administrative action escaping and accessibility.\n";
