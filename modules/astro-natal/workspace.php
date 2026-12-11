<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/method.php';
require_once __DIR__.'/private.php';
require_once dirname(__DIR__,2).'/system/core/account-birth-chart-workspace.php';

require_once dirname(__DIR__,2).'/system/ai/reading-report.php';

function mod_astro_natal__sections(array $reading): array {
    $lookup=static fn(string $entry,string $locale):array=>cms_core_api_call('block.astrology.interpretation_guide',compact('entry','locale'),null,1);
    $sections=cms_reading_sections($reading,[
        'elements-modes'=>['elements','element_count','modalities','modality_count','body_count'],
        'house-groups'=>['house_types','house_counts'],
    ],$lookup,cms_locale());
    $sections[]=['reference'=>['edition'=>'SkyBridge 1','id'=>'natal-hemispheres',
        'title'=>cms_mt('astro-natal','hemisphere_distribution'),'text'=>cms_mt('astro-natal','hemisphere_guide')],
        'facts'=>['hemisphere_counts'=>$reading['hemisphere_counts']]];
    return $sections;
}

function mod_astro_natal__definition(): array {
    return ['id'=>'astro-natal','ai_task'=>'explain-natal',
        'archive_link'=>static function(PDO $db):?string {
            $p=cms_account_module_placement($db,$GLOBALS['User'],$GLOBALS['Config'],'astro-calculations','workspace','interact');
            return $p?cms_ui_path(sps_site_page_path($p['page']->id)).'#block-'.$p['id']:null;
        },
        'send'=>static fn(array $messages,string $stamp,callable $guard):string=>cms_ai_model('astro-natal','explain-natal',$messages,$stamp,$guard),
        'sections'=>'mod_astro_natal__sections','chart'=>'mod_astro_natal__chart','changes'=>'mod_astro_natal__changes','reading'=>'mod_astro_natal__reading','messages'=>'mod_astro_natal__messages'];
}

function mod_astro_natal__workspace(array $block,object $page): array {
    return cms_birth_chart_workspace($block,$page,mod_astro_natal__definition());
}

function mod_astro_natal__submitted(array $model): array {
    return cms_birth_chart_submitted($model,mod_astro_natal__definition());
}
