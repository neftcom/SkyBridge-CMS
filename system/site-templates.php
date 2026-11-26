<?php
// Registry-owned theme choices. No filesystem discovery, user paths or
// layout-specific modules are admitted as global templates.
function sps_site_template_catalog(): array {
    $out=[];
    foreach (Module::registry() as $id=>$def) {
        $theme=$def['theme'] ?? null;
        if (!is_array($theme) || !Module::isTemlate($id)) continue;
        if (defined('DR')) foreach ($theme['required_files'] ?? [] as $relative) {
            $path=DR.'/'.$relative;
            if (!is_file($path) || realpath($path)!==$path) continue 2;
        }
        $out[$id]=$theme;
    }
    return $out;
}
function sps_site_template_valid($id): bool {
    return is_string($id) && isset(sps_site_template_catalog()[$id]);
}
function sps_site_template_current($stored): string {
    $catalog=sps_site_template_catalog();
    if (is_string($stored)) {
        if (isset($catalog[$stored])) return $stored;
        foreach ($catalog as $id=>$theme)
            if (isset($theme['layouts'][$stored])) return $id;
    }
    // Compatibility for old missing/default template identifiers.
    return array_key_first($catalog) ?? '';
}
function sps_site_layout_options(string $theme): array {
    $catalog=sps_site_template_catalog();
    if (!isset($catalog[$theme])) return [];
    $out=['def/template'=>'Обычная страница (по умолчанию)'];
    foreach ($catalog[$theme]['layouts'] as $id=>$label)
        if (Module::isTemlate($id)) $out[$id]=$label;
    return $out;
}
function sps_site_layout_valid($layout,string $theme): bool {
    return is_string($layout) && ($layout===$theme || isset(sps_site_layout_options($theme)[$layout]))
        && sps_site_template_valid($theme);
}
function sps_site_layout_handler($stored,$layout): string {
    $theme=sps_site_template_current($stored);
    if ($theme==='') return '';
    // Global theme IDs in legacy page records do not pin a page to that theme.
    return is_string($layout) && $layout!=='def/template' && isset(sps_site_layout_options($theme)[$layout])?$layout:$theme;
}

function sps_site_layout_editor_value($layout,string $theme): string {
    return is_string($layout) && isset(sps_site_layout_options($theme)[$layout])?$layout:'def/template';
}
