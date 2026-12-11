<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/method.php';
require_once __DIR__.'/private.php';
require_once dirname(__DIR__,2).'/system/core/account-birth-chart-workspace.php';

require_once dirname(__DIR__,2).'/system/ai/reading-report.php';

function mod_astro_jyotish__sections(array $reading): array {
    $lookup=static fn(string $entry,string $locale):array=>cms_core_api_call('block.astrology.interpretation_guide',compact('entry','locale'),null,1);
    return cms_reading_sections($reading,[
        'house-lord'=>['lagna_lord','lagna_lord_house'],
        'birth-dasha'=>['moon_nakshatra','birth_period_ruler'],
        'positional-strength'=>['sthana_leaders','sthana_virupas','partial_strength'],
        'raw-sarva'=>['sarva'],
    ],$lookup,cms_locale());
}

function mod_astro_jyotish__definition(): array {
    return ['id'=>'astro-jyotish','ai_task'=>'explain-jyotish',
        'send'=>static fn(array $messages,string $stamp,callable $guard):string=>cms_ai_model('astro-jyotish','explain-jyotish',$messages,$stamp,$guard),
        'sections'=>'mod_astro_jyotish__sections','chart'=>'mod_astro_jyotish__chart','changes'=>'mod_astro_jyotish__changes','reading'=>'mod_astro_jyotish__reading','messages'=>'mod_astro_jyotish__messages'];
}

function mod_astro_jyotish__workspace(array $block,object $page): array {
    return cms_birth_chart_workspace($block,$page,mod_astro_jyotish__definition());
}

function mod_astro_jyotish__submitted(array $model): array {
    return cms_birth_chart_submitted($model,mod_astro_jyotish__definition());
}
