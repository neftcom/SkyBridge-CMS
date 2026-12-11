<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/workspace.php';
return [
    'options'=>static fn(): array=>[],
    'fields'=>static fn(array $options): array=>[],
    'validate'=>static fn(array $config): array=>['title'=>cms_plain_text($config['title']??'',4096,true)],
    'model'=>'mod_astro_jyotish__workspace'
];
