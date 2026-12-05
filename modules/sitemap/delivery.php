<?php
require_once __DIR__.'/worker.php';
return static fn()=>mod_sitemap__work(cms_db());
