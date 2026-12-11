<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/method.php';
require_once __DIR__.'/private.php';
require_once dirname(__DIR__,2).'/system/core/account-birth-chart-workspace.php';

function mod_astro_jyotish__definition(): array {
    return ['id'=>'astro-jyotish','ai_task'=>'explain-jyotish',
        'chart'=>'mod_astro_jyotish__chart','changes'=>'mod_astro_jyotish__changes','reading'=>'mod_astro_jyotish__reading','messages'=>'mod_astro_jyotish__messages'];
}

function mod_astro_jyotish__workspace(array $block,object $page): array {
    return cms_birth_chart_workspace($block,$page,mod_astro_jyotish__definition());
}

function mod_astro_jyotish__submitted(array $model): array {
    return cms_birth_chart_submitted($model,mod_astro_jyotish__definition());
}
