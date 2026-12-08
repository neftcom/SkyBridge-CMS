<?php
// Test physical local slots and signed references, not the number of aliases.
// A fallback is not a successful translation in any of the six shipped locales.
function cms_test_locale_module_contract(string $module,string $lang): bool {
    $dir=cms_module_locale_dir($module);
    if($dir===null) return false;
    $index=cms_locale_index($dir);
    $rows=cms_locale_rows($dir,$lang);
    $shared=cms_locale_rows(CMS_LOCALE_DIR,$lang);
    if(count($rows)!==$index['count']) return false;
    foreach($index['ids'] as $key=>$slot) {
        if(str_starts_with($key,'reserved_')) {
            if($slot<1||($rows[$slot-1]??null)!=='') return false;
            continue;
        }
        $value=$slot<0?($shared[-$slot-1]??''):($rows[$slot-1]??'');
        if($value===''||cms_mt($module,$key,'__untranslated__',$lang)!==$value) return false;
    }
    return true;
}
