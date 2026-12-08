<?php
// Owner-only Veda theme fragment; never included by the neutral theme.
if (!defined('DR')||($status??'')!=='admin') {http_response_code(403);return;}
require_once dirname(__DIR__).'/site/workspaces.php';
?>
<section class="content">
<h2><?=veda_workspace_text('title')?></h2>
<?php veda_workspace_nav();veda_workspace_owner_links(); ?>
</section>
