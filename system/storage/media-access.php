<?php
require_once __DIR__.'/paths.php';
require_once dirname(__DIR__).'/competencies.php';

// No CMS bootstrap is required for a public attachment authorization decision.
function sps_media_ref_path($url): string {
    if (!is_string($url)) return '';
    $url=trim(html_entity_decode($url,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    // The visual editor also emits absolute same-site URLs. Do not trust HTTP_HOST.
    if (preg_match('~^https?://~i',$url)) {
        $parts=parse_url($url);
        $origin=parse_url(getenv('SPS_SITE_URL') ?: 'https://sps-expert.com');
        if (!$parts || !$origin || isset($parts['user'],$parts['pass']) ||
            isset($parts['user']) || isset($parts['pass']) ||
            strcasecmp($parts['host'] ?? '',$origin['host'] ?? '')!==0 ||
            ($parts['port'] ?? (($parts['scheme'] ?? '')==='https'?443:80))!==($origin['port'] ?? (($origin['scheme'] ?? '')==='https'?443:80))) return '';
        $url=$parts['path'] ?? '';
    }
    if (str_starts_with($url,'files/')) $url='/'.$url;
    if (!str_starts_with($url,'/files/')) return '';
    $path=rawurldecode($url);
    return preg_match('~^/files/(?!\.)(?!.*(?:/\.|//|[\x00-\x1f\x7f\\\\:%?#<>"]))[^/].*$~D',$path)?substr($path,7):'';
}
function sps_media_page_public(string $site,string $id): bool {
    $file=sps_data_path('pages/cfg_'.$id.'.dat',$site);
    if (!is_file($file) || !is_file(sps_data_path('pages/page_'.$id.'.dat',$site))) return false;
    $row=explode('<||>',file_get_contents($file));
    return ($row[4] ?? '')==='1' && trim($row[9] ?? '')!=='hidden';
}
function sps_media_rows(string $site,string $module): array {
    $path=sps_data_path('modules/'.$module.'/list.dat',$site);
    return is_file($path)?(file($path,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) ?: []):[];
}
function sps_media_public_modules(string $site): array {
    $out=[];
    foreach (sps_storage_json_read(sps_data_path('pages/list.dat',$site)) as $id) {
        if (!is_string($id) || !preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id) || !sps_media_page_public($site,$id)) continue;
        $row=explode('<||>',file_get_contents(sps_data_path('pages/cfg_'.$id.'.dat',$site)));
        $out[$row[5] ?? '']=true;
    }
    return $out;
}
function sps_media_matches(string $relative,array $refs): bool {
    foreach ($refs as $ref) if (sps_media_ref_path($ref)===$relative) return true;
    return false;
}
function sps_media_body_refs(string $file,string $relative,?string $site=null): bool {
    if (!is_file($file) || is_link($file) || filesize($file)>8000000) return false;
    $raw=file_get_contents($file);
    $article=json_decode($raw,true);
    if (is_array($article) && ($article['schema'] ?? '')==='sps.article') {
        $raw=($article['page_view'] ?? '')==='tabs'?
            implode("\n",array_column($article['page_tabs'] ?? [],'html')):($article['source_html'] ?? '');
    }
    if ($site!==null) $raw=sps_competence_public_html($raw,in_array(basename($file),['page_company.dat','page_services.dat'],true),$site);
    preg_match_all('~\b(?:href|src|poster)\s*=\s*(["\x27])([^"\x27]*)\1~i',$raw,$m);
    return sps_media_matches($relative,$m[2]);
}
// Section-owned media is private until a live public reference exists.
// Generic legacy media remains public unless explicitly bound to a restricted record.

function sps_media_access(string $site,string $relative): array {
    $folder=explode('/',$relative,2)[0];
    $bound=in_array($folder,['experts','news','jobs','scientific','events','documents','article','patent','gratitude','advantages','editor'],true);
    $modules=sps_media_public_modules($site);
    $public=false;$hidden=false;
    // Check exact expert references, including hidden credentials outside the experts directory.
    $expertPage=isset($modules['experts']);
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
        if (!sps_content_row_public('documents',$row)) {$hidden=true;continue;}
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
    foreach (['newstape'=>[3,5,6], 'jobs'=>[3], 'scientific'=>[3,5], 'advantages'=>[2], 'gratitude'=>[2,3]] as $module=>$columns) {
        $visible=match($module) {
            'advantages'=>sps_media_page_public($site,'index'),
            'gratitude'=>sps_media_page_public($site,'index') || isset($modules['gratitude']),
            default=>isset($modules[$module])
        };
        foreach (sps_media_rows($site,$module) as $line) {
            $row=explode('^',$line);$refs=[];
            foreach ($columns as $column) $refs[]=$row[$column] ?? '';
            if ($module==='newstape' && trim($row[12] ?? '')!=='') {
                $extra=json_decode(rawurldecode($row[12]),true,32,JSON_THROW_ON_ERROR);
                if (is_array($extra)) $refs=array_merge($refs,$extra);
            }
            if (!sps_media_matches($relative,$refs)) continue;
            $bound=true;if ($visible && sps_content_row_public($module,$row)) $public=true;else $hidden=true;
        }
    }
    require_once dirname(__DIR__).'/record-fields.php';
    foreach (sps_media_rows($site,'events') as $line) {
        $id=trim(explode('^',$line,2)[0]);
        if (!preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)) continue;
        $event=sps_fields(sps_data_path('modules/events/cfg_'.$id.'.dat',$site),['link_img','link_file']);
        if (sps_media_matches($relative,array_values($event))) {
            $bound=true;if (isset($modules['events'])) $public=true;else $hidden=true;
        }
    }
    // Snippet links are rendered only by these specific public sections.
    $snippets=sps_storage_json_read(sps_data_path('modules/snippets/snippets.dat',$site));
    foreach ($snippets as $snippet) {
        if (!is_array($snippet) || sps_media_ref_path($snippet['snippet'] ?? '')!==$relative) continue;
        $id=$snippet['id'] ?? '';
        if (!in_array($id,['presentation','referencing'],true)) continue;
        $bound=true;
        if ($id==='presentation'?sps_media_page_public($site,'company'):isset($modules['jobs'])) $public=true;else $hidden=true;
    }
    // An explicitly chosen public requisites attachment is another public reference.
    $picks=sps_storage_json_read(sps_data_path('modules/sps-expert/showcase.dat',$site));
    if (sps_media_ref_path($picks['requisites_file'] ?? '')===$relative) {
        $bound=true;if (sps_media_page_public($site,'contacts')) $public=true;else $hidden=true;
    }
    // Old editorial HTML can contain inline pictures and document links not present in
    // an index. Consider public bodies only; a hidden credential never becomes public
    // merely because it is mentioned in its own closed metadata.
    if ($bound && !$public && !$hidden) {
        foreach (sps_storage_json_read(sps_data_path('pages/list.dat',$site)) as $id) {
            if (!is_string($id) || !preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id) || !sps_media_page_public($site,$id)) continue;
            if (sps_media_body_refs(sps_data_path('pages/page_'.$id.'.dat',$site),$relative,$site)) {$public=true;break;}
        }
        if (!$public) foreach (['newstape'=>'txt-','jobs'=>'txt-','scientific'=>'txt-','events'=>'content_'] as $module=>$prefix) {
            if (!isset($modules[$module])) continue;
            foreach (sps_media_rows($site,$module) as $line) {
                $id=explode('^',$line,2)[0];
                if (!preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)) continue;
                if (sps_media_body_refs(sps_data_path('modules/'.$module.'/'.$prefix.$id.'.dat',$site),$relative)) {$public=true;break 2;}
            }
        }
    }
    return ['allowed'=>!$bound || $public,'controlled'=>$bound || $hidden];
}
