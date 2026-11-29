<?php
require_once dirname(__DIR__).'/core/locale.php';
// Stable content jobs use a saved language, never a browser cookie. The editor
// preserves the source language by default. Interactive chat follows its user.
function cms_ai_language(string $task,$explicit=null): string {
    if ($explicit!==null) {
        if ($explicit==='auto' && in_array($task,['article','assistant','summary'],true)) return 'auto';
        return in_array($task,['assistant','chat','moderation'],true)?cms_ui_language($explicit):cms_language($explicit);
    }
    return match($task) {
        'article','summary'=>'auto',
        'digest','digest-draft'=>cms_language_settings()['digest'],
        'assistant','chat','moderation'=>cms_ui_locale(),
        'translation'=>cms_locale(),
        default=>throw new InvalidArgumentException('Unknown AI language task.')
    };
}
function cms_ai_language_instruction(string $task,$explicit=null): string {
    $lang=cms_ai_language($task,$explicit);
    $instruction=$lang==='auto'
        ? (in_array($task,['article','summary'],true)?'Use the language of the source material for newly generated editorial text.':'Answer in the language of the user’s question.')
        : 'Use '.(CMS_AI_LANGUAGES[$lang]??$lang).' ('.$lang.') for newly generated natural-language text.';
    return "OUTPUT LANGUAGE: ".$instruction
        ." Keep source quotations and evidence verbatim in their original language. Do not translate URLs, identifiers, JSON keys, enum values, numeric fields or code. Do not alter source documents or relax the task's mandatory output schema and safety rules.";
}
