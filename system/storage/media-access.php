<?php
require_once __DIR__.'/paths.php';

// No CMS bootstrap is required for a public attachment authorization decision.
function sps_media_ref_path($url): string {
    if (!is_string($url)) return '';
    $url=trim(html_entity_decode($url,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if (str_starts_with($url,'files/')) $url='/'.$url;
    if (!str_starts_with($url,'/files/')) return '';
    $path=rawurldecode($url);
    return preg_match('~^/files/(?!\.)(?!.*(?:/\.|//|[\x00-\x1f\x7f\\\\:%?#<>"]))[^/].*$~D',$path)?substr($path,7):'';
}
function sps_media_page_public(string $site,string $id): bool {
    $file=sps_data_path('pages/cfg_'.$id.'.dat',$site);
    if (!is_file($file)) return false;
    $row=explode('<||>',file_get_contents($file));
    return ($row[4] ?? '')==='1' && trim($row[9] ?? '')!=='hidden';
}
function sps_media_rows(string $site,string $module): array {
    $path=sps_data_path('modules/'.$module.'/list.dat',$site);
    return is_file($path)?(file($path,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) ?: []):[];
}
// A file explicitly stored in the private vault never gets a public URL.
function sps_media_access(string $site,string $relative): array {
    $bound=str_starts_with($relative,'experts/');
    $public=false;$hidden=false;
    // Check exact expert references, including hidden credentials outside the experts directory.
    $expertDefaults=sps_storage_json_read(sps_data_path('modules/experts/defaults.json',$site),['id_page'=>'experts']);
    $expertSettings=sps_storage_json_read(sps_data_path('modules/experts/config.json',$site));
    $expertId=$expertSettings['id_page'] ?? $expertDefaults['id_page'] ?? 'experts';
    $expertPage=is_string($expertId) && preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$expertId) && sps_media_page_public($site,$expertId);
    foreach (sps_media_rows($site,'experts') as $line) {
        $row=explode('^',$line);
        if (sps_media_ref_path($row[3] ?? '')===$relative) {
            $bound=true;if ($expertPage) $public=true;else $hidden=true;
        }
        if (trim($row[7] ?? '')==='') continue;
        $docs=json_decode(rawurldecode($row[7]),true,32,JSON_THROW_ON_ERROR);
        if (!is_array($docs)) throw new RuntimeException('Некорректные данные документов специалиста.');
        foreach ($docs as $doc) if (sps_media_ref_path($doc['file'] ?? '')===$relative) {
            $bound=true;
            if ($expertPage && ($doc['visible'] ?? false)===true) $public=true;else $hidden=true;
        }
    }
    // Corporate documents belong to the corresponding public section; shared public references are allowed.
    foreach (sps_media_rows($site,'documents') as $line) {
        $row=explode('^',$line);
        if (sps_media_ref_path($row[2] ?? '')!==$relative) continue;
        $bound=true;
        $group=trim($row[3] ?? '');
        if (!in_array($group,['company','council','laboratory','expertise'],true)) $group=match($row[0]) {
            '1708862384'=>'council','1719339521','1767037550'=>'laboratory','1708754737','1708754825'=>'expertise',default=>'company'
        };
        $visible=match($group) {
            'company'=>sps_media_page_public($site,'company') || sps_media_page_public($site,'documents'),
            'council'=>sps_media_page_public($site,'company'),
            default=>sps_media_page_public($site,$group)
        };
        if ($visible) $public=true;else $hidden=true;
    }
    // An explicitly chosen public requisites attachment is another public reference.
    $picks=sps_storage_json_read(sps_data_path('modules/sps-expert/showcase.dat',$site));
    if (sps_media_ref_path($picks['requisites_file'] ?? '')===$relative) {
        $bound=true;if (sps_media_page_public($site,'contacts')) $public=true;else $hidden=true;
    }
    return ['allowed'=>!$bound || $public,'controlled'=>$bound || $hidden];
}
