<?php
require_once __DIR__.'/content-visibility.php';
require_once __DIR__.'/storage/paths.php';
require_once __DIR__.'/content-index.php';

// The catalog ID, not the position or editable title, is the link between views.
function sps_competence_anchors(): array {
    return ['1708685541'=>'service-1','1708685878'=>'service-2','1708686030'=>'service-3',
        '1708686079'=>'service-4','1708686124'=>'service-5','1708686158'=>'service-6'];
}
function sps_competence_anchor(string $id): string {
    return sps_competence_anchors()[$id] ?? 'competence-'.$id;
}
function sps_competence_id_valid($id): bool {
    return sps_content_id_valid($id);
}
function sps_competence_catalog(?string $site=null): array {
    $path=sps_data_path('modules/advantages/list.dat',$site);
    return sps_content_index_fields($path,false,true);
}
function sps_competence_active(array $rows,$id): bool {
    return isset($rows[$id]) && sps_content_row_public('advantages',$rows[$id]);
}
// Compatibility with legacy company/services pages, including restored older revisions.
// Exact beginnings of existing service list items, never a global keyword blacklist.
function sps_competence_legacy_binding(string $html): ?string {
    $plain=trim(preg_replace('/[\s\p{Z}]+/u',' ',html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?? '');
    $prefixes=[
        '1708685541'=>['Научно-техническое сопровождение'],
        '1708685878'=>['Инженерное проектирование'],
        '1708686030'=>['Геомеханическое моделирование','Моделирование и расчеты','Теоретические и экспериментальные исследования в области геомеханики',
            'Проектирование и расчеты крепи','Рекомендации по проходке, креплению','Анализ усточивости бортов','Анализ устойчивости бортов','Анализ и прогноз процессов сдвижения'],
        '1708686079'=>['Экспертиза промышленной безопасности','Проведение экспертизы промышленной безопасности'],
        '1708686124'=>['Геофизические изыскания','Изыскания и обследования'],
        '1708686158'=>['Аудит и консалтинг']
    ];
    foreach ($prefixes as $id=>$labels) foreach ($labels as $prefix)
        if (preg_match('~^'.preg_quote($prefix,'~').'(?:$|[\s,.;:])~iu',$plain)) return (string)$id;
    return null;
}
// Only explicitly bound leaf list items are transformed. Other author HTML remains
// byte-for-byte intact; malformed/nested bindings fail closed instead of leaking.
function sps_competence_filter(string $html,array $rows,bool $legacy=false,?array &$bound=null): string {
    $bound=[];
    if (!$legacy && stripos($html,'data-competence')===false) return $html;
    $pattern=<<<'REGEX'
~<li\b((?:"[^"]*"|'[^']*'|[^<>"'])*+)>(.*?)</li\s*>~isu
REGEX;
    // Start only at leaf items: a parent with nested li must not consume its child.
    $pattern= str_replace('(.*?)','((?:(?!<\/?li\b).)*+)',$pattern);
    $result=preg_replace_callback($pattern,static function($m) use($rows,$legacy,&$bound) {
        $attrs=$m[1];$binding=null;$anchor=null;$offset=null;$length=0;
        $attributePattern=<<<'REGEX'
~\s+([a-zA-Z_:][a-zA-Z0-9_.:-]*)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'=<>`]+)))?~
REGEX;
        preg_match_all($attributePattern,$attrs,$attributes,PREG_SET_ORDER|PREG_UNMATCHED_AS_NULL|PREG_OFFSET_CAPTURE);
        foreach ($attributes as $a) {
            $name=strtolower($a[1][0]);$value=$a[2][0] ?? $a[3][0] ?? $a[4][0] ?? '';
            if ($name==='data-competence') {
                if ($offset!==null || !sps_competence_id_valid($value)) throw new RuntimeException('Некорректная связь компетенции.');
                $binding=$value;$offset=$a[0][1];$length=strlen($a[0][0]);
            } elseif ($name==='id') $anchor=$value;
        }
        if ($binding===null && $legacy) {
            $key=$anchor!==null?array_search($anchor,sps_competence_anchors(),true):false;
            $binding=$key===false?sps_competence_legacy_binding($m[2]):(string)$key;
        }
        if ($binding===null) return $m[0];
        $bound[$binding]=true;
        if (!sps_competence_active($rows,$binding)) return '';
        if ($offset===null) return $m[0];
        return '<li'.substr_replace($attrs,'',$offset,$length).'>'.$m[2].'</li>';
    },$html);
    if ($result===null || preg_match('~<[^>]*\bdata-competence\s*=~i',$result))
        throw new RuntimeException('Не удалось безопасно обработать связи компетенций.');
    if ($result!==$html) $result=preg_replace('~<details class="sps-fold"(?: id="(?:service-[1-6]|competence-[a-zA-Z0-9._-]+)")?>\s*<summary>[^<]*</summary>\s*<ul>\s*</ul>\s*</details>~isu','',$result) ?? $result;
    return $result;
}
function sps_competence_public_html(string $html,bool $legacy=false,?string $site=null): string {
    if (!$legacy && stripos($html,'data-competence')===false) return $html;
    require_once __DIR__.'/core/catalogs.php';
    require_once __DIR__.'/core/media-references.php';
    $root=$site??(defined('DR')?DR:dirname(__DIR__));
    $db=$site===null?(cms_db_exists()?cms_db():null):cms_media_read_existing($root);
    $rows=[];
    if ($db && cms_media_module_ready($db,'advantages',cms_module_raw_registry(),cms_media_module_state($db))) {
        foreach(sps_competence_catalog($root) as $id=>$row)
            if (cms_catalog_public_placement($db,'advantages',(string)$id)) $rows[$id]=$row;
    }
    return sps_competence_filter($html,$rows,false);
}
// Reusable page block adds only active records not already represented by authored text.
function sps_competence_missing_html(string $source,array $rows,bool $legacy=false,?string &$filtered=null,bool $disclosures=false): string {
    // Consumers showing both the authored content and the extra catalog
    // items can use this filtered result instead of processing HTML twice.
    $filtered=sps_competence_filter($source,$rows,$legacy,$bound);
    $items='';
    foreach ($rows as $id=>$row) {
        if (isset($bound[$id]) || !sps_competence_active($rows,$id)) continue;
        $title=trim(html_entity_decode(strip_tags($row[1] ?? ''),ENT_QUOTES|ENT_HTML5,'UTF-8'));
        if ($title==='') continue;
        $anchor=htmlspecialchars(sps_competence_anchor((string)$id),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $label=htmlspecialchars($title,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $items.=$disclosures?'<details class="sps-fold" id="'.$anchor.'"><summary>'.$label.'</summary><p>Подробное описание пока не опубликовано.</p></details>':'<li id="'.$anchor.'">'.$label.'</li>';
    }
    return $disclosures?$items:($items!==''?'<ul class="sps-competencies">'.$items.'</ul>':'');
}

// Both the company tab and the legacy services URL use one authored list.
function sps_competence_services_html(string $source,array $rows,bool $includeMissing=true): string {
    if (!$includeMissing) return sps_competence_filter($source,$rows,true);
    $extra=sps_competence_missing_html($source,$rows,true,$filtered,true);
    return $filtered.$extra;
}

// Corporate document descriptions are displayed only when distinct from the
// title. Use exactly the same filtered HTML for display and media authorization.
function sps_document_description_html(string $body,string $title,?string $site=null): string {
    $body=trim(sps_competence_public_html($body,false,$site));
    $text=static fn($html)=>trim(html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8'));
    return $body!=='' && $text($body)!==$text($title)?$body:'';
}
