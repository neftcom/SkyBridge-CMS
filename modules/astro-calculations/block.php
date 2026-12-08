<?php
require_once __DIR__.'/account.php';
return [
    'options'=>static fn()=>[],
    'fields'=>static fn(array $o)=>[
        ['key'=>'candidate_mode','label'=>cms_mt('astro-calculations','candidate_mode'),'type'=>'select','default'=>'off',
            'options'=>['off'=>cms_mt('astro-calculations','candidate_off'),'test'=>cms_mt('astro-calculations','candidate_test')],'required'=>true],
        ['key'=>'profile_mode','label'=>cms_mt('astro-calculations','profile_mode'),'type'=>'select','default'=>'all',
            'options'=>['all'=>cms_mt('astro-calculations','profiles_all')]+array_combine(
                array_keys(mod_astro_calculations__profiles()),array_map(static fn($v)=>cms_mt('astro-calculations','choice_'.$v),array_keys(mod_astro_calculations__profiles()))),'required'=>true],
        ['key'=>'size','label'=>cms_t('j0478'),'type'=>'number','min'=>1,'max'=>50,'default'=>20,'required'=>true]
    ],
    'validate'=>'mod_astro_calculations__account_config',
    'read_models'=>'mod_astro_calculations__account_models',
    'action'=>'mod_astro_calculations__account_action',
    'model'=>static function(array $block,object $page,array $data): ?array {
        if ($data['placement']['failed']) throw new RuntimeException('Chart workspace unavailable.');
        return $data['placement']['model'];
    }
];
